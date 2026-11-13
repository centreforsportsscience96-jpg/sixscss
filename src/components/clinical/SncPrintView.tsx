import React from 'react';
import { Printer, X } from 'lucide-react';
import { ExtendedRegistration, SncReportPayload } from '../../types';

interface SncPrintViewProps {
  open: boolean;
  onClose: () => void;
  athlete: ExtendedRegistration;
  report: SncReportPayload;
}

function calcAge(dob?: string): string {
  if (!dob) return '';
  const dt = new Date(dob);
  if (Number.isNaN(dt.getTime())) return '';
  const age = Math.floor((Date.now() - dt.getTime()) / (365.25 * 24 * 60 * 60 * 1000));
  return age >= 0 ? `${age} yrs` : '';
}

function pairText(r?: string, l?: string): string {
  const rr = String(r || '').trim();
  const ll = String(l || '').trim();
  if (!rr && !ll) return '';
  return `R: ${rr || '—'}  |  L: ${ll || '—'}`;
}

export const SncPrintView: React.FC<SncPrintViewProps> = ({
  open,
  onClose,
  athlete,
  report
}) => {
  if (!open) return null;

  const renderPairTable = (
    title: string,
    items: { label: string; value?: unknown }[]
  ) => {
    const filtered = items.filter((i) => String(i.value ?? '').trim() !== '');
    if (filtered.length === 0) return null;
    const rows: [{ label: string; value?: unknown }, { label: string; value?: unknown } | null][] = [];
    for (let i = 0; i < filtered.length; i += 2) {
      rows.push([filtered[i], filtered[i + 1] || null]);
    }
    return (
      <div className="space-y-1.5 break-inside-avoid">
        <h3 className="text-xs font-black uppercase tracking-wider bg-[#0a192f] text-white px-3 py-1.5 rounded">
          {title}
        </h3>
        <table className="w-full border border-slate-300 text-xs">
          <tbody>
            {rows.map(([left, right], idx) => (
              <tr key={idx}>
                <th className="bg-slate-50 px-2.5 py-1.5 border border-slate-300 text-left w-36">
                  {left.label}
                </th>
                <td className="px-2.5 py-1.5 border border-slate-300 w-1/3">
                  {String(left.value)}
                </td>
                {right ? (
                  <>
                    <th className="bg-slate-50 px-2.5 py-1.5 border border-slate-300 text-left w-36">
                      {right.label}
                    </th>
                    <td className="px-2.5 py-1.5 border border-slate-300">
                      {String(right.value)}
                    </td>
                  </>
                ) : (
                  <td colSpan={2} className="border border-slate-300 bg-slate-50/40" />
                )}
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    );
  };

  const basicItems = [
    { label: 'Name', value: athlete.full_name },
    { label: 'Athlete ID', value: athlete.id },
    { label: 'DOB', value: athlete.dob },
    { label: 'Computed Age', value: calcAge(athlete.dob) },
    { label: 'Gender', value: athlete.gender },
    { label: 'Phone', value: athlete.phone },
    { label: 'Email', value: athlete.email },
    { label: 'Sport', value: athlete.sport_type },
    { label: 'Training Age', value: report.training_age ?? athlete.training_age_years },
    { label: 'Competition Level', value: report.competition_level },
    { label: 'Dominant Side', value: report.dominant_side },
    { label: 'Report Date', value: report.session_date },
    { label: 'Injury History', value: report.injury_history }
  ];

  const sessionItems = [
    { label: 'Training Type', value: report.training_type },
    { label: 'Duration (mins)', value: report.duration_mins ? `${report.duration_mins} min` : '' },
    { label: 'Session RPE', value: report.session_rpe ? `${report.session_rpe}/10` : '' },
    { label: 'Intensity', value: report.intensity },
    { label: 'Session Load (AU)', value: report.session_load || '' }
  ];

  const matchListText =
    (report.match_dates || []).filter(Boolean).join(', ') || report.matches_played || '';
  const skillText = report.skill_training
    ? [
        report.skill_training.type ? `Type: ${report.skill_training.type}` : '',
        report.skill_training.duration_hours !== ''
          ? `${report.skill_training.duration_hours} hrs`
          : '',
        report.skill_training.rpe_planned !== ''
          ? `Planned RPE: ${report.skill_training.rpe_planned}`
          : '',
        report.skill_training.rpe_perceived !== ''
          ? `PRPE: ${report.skill_training.rpe_perceived}`
          : ''
      ]
        .filter(Boolean)
        .join(' · ')
    : '';
  const scText = report.sc_training
    ? [
        report.sc_training.type ? `Type: ${report.sc_training.type}` : '',
        report.sc_training.duration_hours !== ''
          ? `${report.sc_training.duration_hours} hrs`
          : '',
        report.sc_training.rpe_planned !== ''
          ? `Planned RPE: ${report.sc_training.rpe_planned}`
          : '',
        report.sc_training.rpe_perceived !== ''
          ? `PRPE: ${report.sc_training.rpe_perceived}`
          : ''
      ]
        .filter(Boolean)
        .join(' · ')
    : '';

  const trainingItems = [
    { label: 'Season Phase', value: report.season_phase },
    { label: 'Match Dates', value: matchListText },
    { label: 'Skill Training', value: skillText },
    { label: 'S&C Training', value: scText },
    {
      label: 'Total Duration (Hours)',
      value:
        report.total_duration_hours && report.total_duration_hours > 0
          ? report.total_duration_hours.toFixed(2)
          : ''
    }
  ];

  const wellnessItems = [
    { label: 'Sleep Duration', value: report.wellness?.sleep_duration ? `${report.wellness.sleep_duration} hrs` : '' },
    { label: 'Sleep Quality', value: report.wellness?.sleep_quality ? `${report.wellness.sleep_quality}/10` : '' },
    { label: 'Stress (Fatigue)', value: report.wellness?.stress ? `${report.wellness.stress}/10` : '' },
    { label: 'Soreness', value: report.wellness?.soreness ? `${report.wellness.soreness}/10` : '' }
  ];

  const acwrShow =
    report.acwr_metrics &&
    (report.acwr_metrics.acute > 0 ||
      report.acwr_metrics.chronic > 0 ||
      report.acwr_metrics.ratio > 0);

  const acwrItems = acwrShow
    ? [
        { label: 'Daily Workload (AU)', value: report.acwr_metrics!.daily_au.toFixed(2) },
        { label: 'Acute Workload', value: report.acwr_metrics!.acute.toFixed(2) },
        { label: 'Chronic Workload', value: report.acwr_metrics!.chronic.toFixed(2) },
        { label: 'ACWR Ratio', value: report.acwr_metrics!.ratio.toFixed(2) }
      ]
    : [];

  const sf = report.screening_full;
  const screeningItems = sf
    ? [
        { label: 'Scapular Dyskinesia', value: sf.scapular },
        { label: 'Upper Limb Flexibility', value: pairText(sf.ub_flex_r, sf.ub_flex_l) },
        { label: 'Shoulder Internal Rotation', value: pairText(sf.sh_ir_r, sf.sh_ir_l) },
        { label: 'Shoulder External Rotation', value: pairText(sf.sh_er_r, sf.sh_er_l) },
        { label: 'Thoracic Rotation', value: sf.thor_rot },
        { label: 'Sit & Reach Test', value: sf.sit_reach },
        { label: 'Single Leg Squat', value: pairText(sf.sls_r, sf.sls_l) },
        { label: 'Weight Bearing Lunge', value: pairText(sf.wblt_r, sf.wblt_l) },
        { label: 'Hamstrings Flexibility', value: pairText(sf.ham_r, sf.ham_l) },
        { label: 'Quadriceps Flexibility', value: pairText(sf.quad_r, sf.quad_l) },
        { label: 'Hip External Rotation', value: pairText(sf.hip_er_r, sf.hip_er_l) },
        { label: 'Hip Internal Rotation', value: pairText(sf.hip_ir_r, sf.hip_ir_l) },
        { label: 'Hip Extension', value: pairText(sf.hip_ext_r, sf.hip_ext_l) },
        { label: 'Active SLR', value: pairText(sf.slr_r, sf.slr_l) },
        { label: 'Prone Plank', value: sf.prone_plank },
        { label: 'Side Plank', value: pairText(sf.side_plank_r, sf.side_plank_l) },
        { label: 'Stork Standing Balance', value: pairText(sf.stork_r, sf.stork_l) },
        { label: 'Deep Squat', value: sf.deep_squat },
        { label: 'Pushup', value: sf.pushup },
        { label: 'FMS Score', value: sf.fms_score },
        { label: 'Screening Summary', value: sf.summary }
      ]
    : [];

  const nonEmptyExercises = (report.exercises || []).filter((e) => e.exercise.trim() !== '');
  const notesItems = [
    { label: 'Coach Notes', value: report.coach_notes },
    { label: 'Other Assessment Details', value: report.other_assessment_details }
  ].filter((i) => String(i.value ?? '').trim() !== '');

  return (
    <div className="fixed inset-0 z-50 bg-slate-900/75 backdrop-blur-sm overflow-y-auto p-4 print:p-0 print:bg-white print:static">
      <div className="max-w-[210mm] mx-auto bg-white rounded-2xl print:rounded-none shadow-2xl print:shadow-none border border-slate-200 print:border-0 p-6 sm:p-10 print:p-4 space-y-5">
        {/* Toolbar */}
        <div className="flex items-center justify-between pb-3 border-b border-slate-200 no-print">
          <span className="text-xs font-black uppercase tracking-wider text-sky-700">
            Official A4 Strength &amp; Conditioning Report
          </span>
          <div className="flex items-center gap-2">
            <button
              type="button"
              onClick={() => window.print()}
              className="px-4 py-2 rounded-xl bg-[#005af5] hover:bg-blue-700 text-white text-xs font-black flex items-center gap-1.5"
            >
              <Printer className="w-4 h-4" /> Print Report
            </button>
            <button
              type="button"
              onClick={onClose}
              className="p-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700"
            >
              <X className="w-4 h-4" />
            </button>
          </div>
        </div>

        {/* Print Branding Header matching snc_report_view.php */}
        <div className="flex flex-wrap items-start justify-between gap-4 border-b-2 border-[#0a192f] pb-4">
          <div>
            <p className="text-[11px] font-black uppercase tracking-widest text-sky-700">
              Centre for Sports Science
            </p>
            <h1 className="text-xl font-black text-slate-900 uppercase tracking-wide mt-0.5">
              Strength &amp; Conditioning Report
            </h1>
            <p className="text-xs text-slate-500">
              Report #{report.id || 'Draft'} · {athlete.full_name}
            </p>
          </div>
          <div className="text-right text-xs space-y-0.5">
            <p>
              <span className="font-bold text-slate-500">Athlete:</span>{' '}
              <span className="font-black text-slate-900">{athlete.full_name}</span>
            </p>
            <p>
              <span className="font-bold text-slate-500">Specialist:</span>{' '}
              <span className="font-bold text-slate-800">
                {report.signature_name || report.specialist_name || 'S&C Coach'}
              </span>
            </p>
            <p>
              <span className="font-bold text-slate-500">Report Date:</span>{' '}
              <span className="font-bold text-slate-800">{report.session_date}</span>
            </p>
          </div>
        </div>

        {renderPairTable('1. Basic Information', basicItems)}
        {renderPairTable('2. Session Summary', sessionItems)}
        {renderPairTable('3. Training Details', trainingItems)}
        {renderPairTable('4. Wellness Score', wellnessItems)}
        {renderPairTable('5. ACWR Monitoring', acwrItems)}
        {renderPairTable('6. Injury Risk Screening', screeningItems)}

        {/* 7. Exercise Log */}
        {nonEmptyExercises.length > 0 && (
          <div className="space-y-1.5 break-inside-avoid">
            <h3 className="text-xs font-black uppercase tracking-wider bg-[#0a192f] text-white px-3 py-1.5 rounded">
              7. Exercise Log
            </h3>
            <table className="w-full border border-slate-300 text-xs">
              <thead className="bg-slate-100">
                <tr>
                  <th className="px-2.5 py-1.5 border border-slate-300 text-left">Exercise</th>
                  <th className="px-2 py-1.5 border border-slate-300 text-center">Sets</th>
                  <th className="px-2 py-1.5 border border-slate-300 text-center">Reps</th>
                  <th className="px-2 py-1.5 border border-slate-300 text-center">Load</th>
                  <th className="px-2 py-1.5 border border-slate-300 text-center">Rest</th>
                  <th className="px-2 py-1.5 border border-slate-300 text-center">Time</th>
                  <th className="px-2 py-1.5 border border-slate-300 text-center">Distance</th>
                </tr>
              </thead>
              <tbody>
                {nonEmptyExercises.map((ex, idx) => (
                  <tr key={idx}>
                    <td className="px-2.5 py-1.5 border border-slate-300 font-semibold">
                      {ex.exercise}
                    </td>
                    <td className="px-2 py-1.5 border border-slate-300 text-center">{ex.sets || '—'}</td>
                    <td className="px-2 py-1.5 border border-slate-300 text-center">{ex.reps || '—'}</td>
                    <td className="px-2 py-1.5 border border-slate-300 text-center">{ex.load_kg || '—'}</td>
                    <td className="px-2 py-1.5 border border-slate-300 text-center">{ex.rest || '—'}</td>
                    <td className="px-2 py-1.5 border border-slate-300 text-center">{ex.time_str || '—'}</td>
                    <td className="px-2 py-1.5 border border-slate-300 text-center">{ex.distance_str || '—'}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}

        {/* 8. Notes */}
        {notesItems.length > 0 && (
          <div className="space-y-1.5 break-inside-avoid">
            <h3 className="text-xs font-black uppercase tracking-wider bg-[#0a192f] text-white px-3 py-1.5 rounded">
              8. Notes
            </h3>
            <table className="w-full border border-slate-300 text-xs">
              <tbody>
                {notesItems.map((n) => (
                  <tr key={n.label}>
                    <th className="bg-slate-50 px-3 py-1.5 border border-slate-300 text-left w-48 align-top">
                      {n.label}
                    </th>
                    <td className="px-3 py-1.5 border border-slate-300 whitespace-pre-wrap">
                      {String(n.value)}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}

        {/* Signature & Footer */}
        <div className="pt-8 mt-6 border-t border-slate-300 flex items-end justify-between text-xs">
          <p className="text-[11px] text-slate-500">
            Report date {report.session_date} · Sports Science Engine — Strength &amp; Conditioning
          </p>
          <div className="text-right">
            <p className="font-black text-slate-900">
              {report.signature_name || report.specialist_name || 'S&C Coach'}
            </p>
            <p className="text-[11px] text-slate-500">Strength &amp; Conditioning Specialist</p>
          </div>
        </div>
      </div>
    </div>
  );
};

