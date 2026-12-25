import React, { useEffect, useMemo, useState } from 'react';
import {
  Activity,
  Award,
  CheckCircle2,
  ClipboardCheck,
  Download,
  FileSpreadsheet,
  Flag,
  Layers,
  Plus,
  Save,
  Sparkles,
  Trash2,
  X
} from 'lucide-react';
import {
  BiomechBenchmarkRecord,
  BiomechCaseRecord,
  BiomechReportRecord,
  BiomechSessionMetricRow,
  ReportEditRequestRecord
} from '../../types';
import {
  categorizeFpi6Score,
  readLocalRecords,
  STORAGE_KEYS,
  writeLocalRecords
} from '../../lib/departmentHelpers';
import { evaluateReportEditAccess, loadReportEditRequests } from '../../lib/reportEditAccess';
import { findOwnReportForSession, isReportAuthor } from '../../lib/reportOwnership';
import { isSupabaseConfigured, supabase } from '../../lib/supabase';
import { ReportHistorySidebar } from './ReportHistorySidebar';
import { RECORD_SIDE_PANEL } from './RecordTopBar';
import { ReportEditAccessBar } from './ReportEditAccessBar';
import { ClinicalModuleProps } from './types';

const BIOMECH_CATEGORIES = [
  'History & Demographics',
  'Anthropometry',
  'Posture',
  'Mobility & Flexibility',
  'Balance',
  'Power',
  'Strength',
  'Speed',
  'Agility',
  'Endurance',
  'Movement Analysis'
] as const;

const BIOMECH_CATALOG_PRESETS: { category: string; test_name: string; parameter_name: string; unit: string }[] = [
  { category: 'Posture', test_name: 'Foot Posture Index (FPI-6)', parameter_name: 'FPI-6 Total Score', unit: 'pts' },
  { category: 'Power', test_name: 'Countermovement Jump (CMJ)', parameter_name: 'Jump Height (Impulse)', unit: 'cm' },
  { category: 'Power', test_name: 'Drop Jump RSI', parameter_name: 'Reactive Strength Index', unit: 'm/s' },
  { category: 'Strength', test_name: 'IMTP Isometric Peak Force', parameter_name: 'Relative Peak Force', unit: 'N/kg' },
  { category: 'Balance', test_name: 'Y-Balance Composite', parameter_name: 'Anterior Reach Asymmetry', unit: 'cm' },
  { category: 'Mobility & Flexibility', test_name: 'Weight-Bearing Lunge', parameter_name: 'Ankle Dorsiflexion', unit: 'deg' },
  { category: 'Speed', test_name: '20m Flying Sprint', parameter_name: 'Split Time', unit: 'sec' },
  { category: 'Movement Analysis', test_name: '2D/3D Running Gait', parameter_name: 'Ground Contact Time', unit: 'ms' }
];

const DEFAULT_BENCHMARKS: BiomechBenchmarkRecord[] = [
  {
    id: 1,
    test_name: 'Countermovement Jump (CMJ)',
    category: 'Power',
    min_age: 14,
    max_age: 35,
    gender: 'Male',
    direction: 'higher_better',
    excellent_min: 48,
    excellent_label: '>= 48 cm',
    good_min: 42,
    good_max: 47.9,
    good_label: '42 - 47.9 cm',
    average_min: 35,
    average_max: 41.9,
    average_label: '35 - 41.9 cm',
    poor_label: '< 35 cm',
    unit: 'cm',
    reference_source: 'CSS Normative Database 2026',
    is_active: true
  },
  {
    id: 2,
    test_name: '20m Flying Sprint',
    category: 'Speed',
    min_age: 14,
    max_age: 35,
    gender: 'All',
    direction: 'lower_better',
    excellent_max: 2.85,
    excellent_label: '<= 2.85 s',
    good_min: 2.86,
    good_max: 3.1,
    good_label: '2.86 - 3.10 s',
    average_min: 3.11,
    average_max: 3.4,
    average_label: '3.11 - 3.40 s',
    poor_label: '> 3.40 s',
    unit: 'sec',
    reference_source: 'CSS Sprint Standards',
    is_active: true
  }
];

function gradeAgainstBenchmark(testName: string, finalValStr: string, benchmarks: BiomechBenchmarkRecord[]): string {
  const num = parseFloat(finalValStr);
  if (Number.isNaN(num)) return 'Pending';
  const bm = benchmarks.find((b) => b.is_active && b.test_name.toLowerCase() === testName.toLowerCase());
  if (!bm) return 'Recorded';
  if (bm.direction === 'higher_better') {
    if (bm.excellent_min !== undefined && num >= bm.excellent_min) return 'Excellent';
    if (bm.good_min !== undefined && num >= bm.good_min) return 'Good';
    if (bm.average_min !== undefined && num >= bm.average_min) return 'Average';
    return 'Poor';
  }
  if (bm.excellent_max !== undefined && num <= bm.excellent_max) return 'Excellent';
  if (bm.good_max !== undefined && num <= bm.good_max) return 'Good';
  if (bm.average_max !== undefined && num <= bm.average_max) return 'Average';
  return 'Poor';
}

const EMPTY_ANALYSIS = {
  normalized_data: '',
  central_tendencies: '',
  z_scores: '',
  correlation_analysis: '',
  benchmark_comparisons: '',
  individual_team_metrics: '',
  final_recommendations: ''
};

const EMPTY_REPORT: BiomechReportRecord = {
  case_id: 0,
  athlete_summary: '',
  athlete_visualization_links: '',
  coach_technique_interpretation: '',
  coach_notes_text: '',
  tech_detailed_interpretation: '',
  tech_actionable_training_plan: ''
};

/** The two tests every case starts with, waiting for real measurements. */
const starterMetrics = (caseId: number): BiomechSessionMetricRow[] => [
  {
    id: Date.now() + 1,
    case_id: caseId,
    category: 'Posture',
    test_name: 'Foot Posture Index (FPI-6)',
    parameter_name: 'FPI-6 Total Score',
    unit: 'pts',
    trials: ['', '', '', '', '', ''],
    final_value: '',
    benchmark_rating: 'Pending'
  },
  {
    id: Date.now() + 2,
    case_id: caseId,
    category: 'Power',
    test_name: 'Countermovement Jump (CMJ)',
    parameter_name: 'Jump Height (Impulse)',
    unit: 'cm',
    trials: ['', '', '', '', '', ''],
    final_value: '',
    benchmark_rating: 'Pending'
  }
];

export const BiomechClinicalModule: React.FC<ClinicalModuleProps> = ({
  athlete,
  specialistId,
  specialistName,
  departmentId,
  sessionAllocationId,
  isReadOnly: propReadOnly = false,
  onSessionCompleted,
  onNotify
}) => {
  const [stage, setStage] = useState<'Testing' | 'Analysis' | 'Reporting'>('Testing');
  const [cases, setCases] = useState<BiomechCaseRecord[]>([]);
  const [activeCaseId, setActiveCaseId] = useState<number>(0);
  const [selectedCategory, setSelectedCategory] = useState<string>('Power');
  const [metrics, setMetrics] = useState<BiomechSessionMetricRow[]>([]);
  const [benchmarks, setBenchmarks] = useState<BiomechBenchmarkRecord[]>([]);
  const [analysisFields, setAnalysisFields] = useState(EMPTY_ANALYSIS);
  const [reportDraft, setReportDraft] = useState<BiomechReportRecord>(EMPTY_REPORT);
  const [reportAudienceTab, setReportAudienceTab] = useState<'athlete' | 'coach' | 'tech'>('athlete');
  const [showBenchmarkModal, setShowBenchmarkModal] = useState(false);
  const [showPreVisitModal, setShowPreVisitModal] = useState(false);
  const [simInput, setSimInput] = useState<{ [id: number]: string }>({});
  const [editRequests, setEditRequests] = useState<ReportEditRequestRecord[]>([]);

  /** Show one case with its own trials, analysis and report. */
  const openCase = (caseId: number) => {
    const caseMetrics = readLocalRecords<BiomechSessionMetricRow>(STORAGE_KEYS.BIOMECH_METRICS, []).filter(
      (m) => m.case_id === caseId
    );
    const analysis = readLocalRecords<any>(STORAGE_KEYS.BIOMECH_ANALYSIS, []).find((a) => a.case_id === caseId);
    const report = readLocalRecords<BiomechReportRecord>(STORAGE_KEYS.BIOMECH_REPORTS, []).find(
      (r) => r.case_id === caseId
    );
    setActiveCaseId(caseId);
    setMetrics(caseMetrics.length > 0 ? caseMetrics : starterMetrics(caseId));
    setAnalysisFields(analysis?.fields || EMPTY_ANALYSIS);
    setReportDraft(report || EMPTY_REPORT);
  };

  useEffect(() => {
    let mounted = true;
    const loadAll = async () => {
      let localCases = readLocalRecords<BiomechCaseRecord>(STORAGE_KEYS.BIOMECH_CASES, []).filter(
        (c) => Number(c.athlete_id) === athlete.id
      );
      const savedBenchmarks = readLocalRecords<BiomechBenchmarkRecord>(STORAGE_KEYS.BIOMECH_BENCHMARKS, DEFAULT_BENCHMARKS);

      if (isSupabaseConfigured) {
        try {
          const { data } = await supabase
            .from('biomech_cases')
            .select('*')
            .eq('athlete_id', athlete.id)
            .order('created_at', { ascending: false });
          if (Array.isArray(data) && data.length > 0) {
            // Rows written by the record sync carry the app record (with its own id) in record_payload.
            const remote: BiomechCaseRecord[] = data.map((c: any) =>
              c.record_payload
                ? { ...c.record_payload, status: c.record_payload.status || c.status || 'Testing' }
                : { ...c, status: c.status || 'Testing' }
            );
            // Keep a case created here moments ago that has not been uploaded yet.
            const remoteIds = new Set(remote.map((c) => Number(c.id)));
            localCases = [...localCases.filter((c) => !remoteIds.has(Number(c.id))), ...remote];
          }
        } catch {
          // Fallback to local
        }
      }

      if (!mounted) return;
      // From an appointment: its own case, else this specialist's unfinished one, else a new case.
      // Another specialist's case is only ever opened to read.
      let current = sessionAllocationId
        ? findOwnReportForSession(localCases, sessionAllocationId, specialistId) ||
          localCases.find((c) => isReportAuthor(c, specialistId) && c.status !== 'Completed')
        : localCases[0];
      if (!current) {
        const fresh: BiomechCaseRecord = {
          id: Date.now(),
          athlete_id: athlete.id,
          athlete_name: athlete.full_name,
          specialist_id: specialistId,
          department_id: departmentId,
          appointment_id: sessionAllocationId || null,
          test_type: 'Comprehensive Force & Gait Battery',
          test_date: new Date().toISOString().slice(0, 10),
          status: 'Testing',
          created_at: new Date().toISOString()
        };
        current = fresh;
        localCases = [fresh, ...localCases];
        writeLocalRecords(STORAGE_KEYS.BIOMECH_CASES, [fresh, ...readLocalRecords<BiomechCaseRecord>(STORAGE_KEYS.BIOMECH_CASES, [])]);
      }

      const reqs = await loadReportEditRequests();
      if (!mounted) return;
      setCases(localCases);
      openCase(current.id);
      setBenchmarks(savedBenchmarks);
      setEditRequests(reqs);
    };
    loadAll();
    return () => {
      mounted = false;
    };
  }, [athlete.id, athlete.full_name, specialistId, departmentId, sessionAllocationId]);

  const activeCase = useMemo(
    () => cases.find((c) => c.id === activeCaseId) || cases[0],
    [cases, activeCaseId]
  );

  const canWriteCase = !propReadOnly && isReportAuthor(activeCase, specialistId);
  const rawEditAccess = evaluateReportEditAccess(
    reportDraft.id,
    canWriteCase,
    Boolean(reportDraft.specialist_free_edit_used),
    editRequests,
    'biomech_case'
  );
  const editAccess = {
    ...rawEditAccess,
    canEdit: canWriteCase && rawEditAccess.canEdit
  };

  // Live FPI-6 Bridge Classification (matches biomech_analysis.php lines 54-93)
  const fpi6Bridge = useMemo(() => {
    const fpiRow = metrics.find((m) => m.test_name.includes('FPI-6'));
    if (!fpiRow || fpiRow.final_value === '' || Number.isNaN(Number(fpiRow.final_value))) return null;
    const score = Number(fpiRow.final_value);
    return { score, category: categorizeFpi6Score(score) };
  }, [metrics]);

  const handleAddCatalogTest = (preset: typeof BIOMECH_CATALOG_PRESETS[number]) => {
    const newRow: BiomechSessionMetricRow = {
      id: Date.now(),
      case_id: activeCaseId,
      category: preset.category,
      test_name: preset.test_name,
      parameter_name: preset.parameter_name,
      unit: preset.unit,
      trials: ['', '', '', '', '', ''],
      final_value: '',
      benchmark_rating: 'Pending'
    };
    setMetrics((prev) => [...prev, newRow]);
  };

  const updateTrialValue = (rowId: number, trialIdx: number, val: string) => {
    setMetrics((prev) =>
      prev.map((m) => {
        if (m.id !== rowId) return m;
        const trials = [...m.trials];
        trials[trialIdx] = val;
        const numericVals = trials.map((t) => parseFloat(t)).filter((n) => !Number.isNaN(n));
        const best = numericVals.length > 0 ? String(Math.max(...numericVals)) : '';
        return {
          ...m,
          trials,
          final_value: best,
          benchmark_rating: gradeAgainstBenchmark(m.test_name, best, benchmarks)
        };
      })
    );
  };

  const refuseOthersCase = (): boolean => {
    if (canWriteCase) return false;
    onNotify?.('This case belongs to another specialist. You can read it, but not change it.', 'warning');
    return true;
  };

  const persistTestingAndAdvance = (nextStage: 'Testing' | 'Analysis') => {
    if (refuseOthersCase()) return;
    const allMetrics = readLocalRecords<BiomechSessionMetricRow>(STORAGE_KEYS.BIOMECH_METRICS, []).filter(
      (m) => m.case_id !== activeCaseId
    );
    writeLocalRecords(STORAGE_KEYS.BIOMECH_METRICS, [...allMetrics, ...metrics]);
    if (nextStage === 'Analysis') {
      setStage('Analysis');
      onNotify?.('Biomechanics testing trials saved. Moved to Analysis & Interpretation.', 'info');
    } else {
      onNotify?.('Biomechanics testing matrix saved.', 'success');
    }
  };

  const persistAnalysisAndAdvance = (nextStage: 'Analysis' | 'Reporting') => {
    if (refuseOthersCase()) return;
    const all = readLocalRecords<any>(STORAGE_KEYS.BIOMECH_ANALYSIS, []);
    // Keep the stored record's sync key, so saving again updates it instead of adding a second copy.
    const existing = all.find((a) => a.case_id === activeCaseId);
    writeLocalRecords(STORAGE_KEYS.BIOMECH_ANALYSIS, [
      ...all.filter((a) => a.case_id !== activeCaseId),
      { ...existing, case_id: activeCaseId, fields: analysisFields }
    ]);
    if (nextStage === 'Reporting') {
      setStage('Reporting');
      onNotify?.('Analysis & Interpretation saved. Moved to 3-Audience Reporting.', 'info');
    } else {
      onNotify?.('Analysis saved.', 'success');
    }
  };

  const finalizeBiomechReport = async () => {
    if (!editAccess.canEdit) {
      onNotify?.('Biomechanics report is locked. Request IT edit access.', 'warning');
      return;
    }
    const isUpdating = Boolean(reportDraft.id);
    const saved: BiomechReportRecord = {
      ...reportDraft,
      id: reportDraft.id || Date.now(),
      case_id: activeCaseId,
      report_values: metrics,
      specialist_free_edit_used: isUpdating ? true : false,
      created_at: reportDraft.created_at || new Date().toISOString()
    };

    const allReps = readLocalRecords<BiomechReportRecord>(STORAGE_KEYS.BIOMECH_REPORTS, []).filter(
      (r) => r.case_id !== activeCaseId
    );
    writeLocalRecords(STORAGE_KEYS.BIOMECH_REPORTS, [saved, ...allReps]);

    const updatedCases = cases.map((c) => (c.id === activeCaseId ? { ...c, status: 'Completed' as const } : c));
    setCases(updatedCases);
    writeLocalRecords(
      STORAGE_KEYS.BIOMECH_CASES,
      readLocalRecords<BiomechCaseRecord>(STORAGE_KEYS.BIOMECH_CASES, []).map((c) =>
        c.id === activeCaseId ? { ...c, status: 'Completed' } : c
      )
    );

    if (isSupabaseConfigured) {
      try {
        await supabase
          .from('biomech_cases')
          .update({
            status: 'Completed',
            summary_analysis: saved.athlete_summary,
            recommendations: saved.tech_actionable_training_plan,
            metrics: { metrics, analysisFields, report: saved }
          })
          .eq('client_key', String(activeCaseId));
        if (sessionAllocationId) {
          await supabase.from('session_allocations').update({ status: 'completed' }).eq('id', sessionAllocationId);
        }
      } catch {
        // Local storage already persisted
      }
    }

    setReportDraft(saved);
    onSessionCompleted?.();
    onNotify?.('Biomechanics 3-Audience Clinical Report finalized & follow-up flags refreshed.', 'success');
  };

  const handleExportCsv = () => {
    const header = 'Category,Test,Parameter,Unit,T1,T2,T3,T4,T5,T6,Final,Rating\n';
    const rows = metrics
      .map((m) =>
        [m.category, m.test_name, m.parameter_name, m.unit, ...m.trials, m.final_value, m.benchmark_rating]
          .map((v) => `"${String(v || '').replace(/"/g, '""')}"`)
          .join(',')
      )
      .join('\n');
    const blob = new Blob([header + rows], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `biomech_case_${activeCaseId}.csv`;
    a.click();
    URL.revokeObjectURL(url);
  };

  return (
    <div className="space-y-4">
      {/* Header + 3-Stage Pipeline Stepper */}
      <div className="bg-white/95 border border-slate-200 rounded-2xl p-4 shadow-sm space-y-3">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div>
            <p className="text-[10px] font-black uppercase tracking-widest text-cyan-700">
              Biomechanics Diagnostic Pipeline · Case #{activeCaseId} ({activeCase?.status || 'Testing'})
            </p>
            <h3 className="text-base font-black text-slate-900">
              {athlete.full_name} · <span className="text-xs font-semibold text-slate-500">{metrics.length} Active Trials/Metrics</span>
            </h3>
          </div>
          <div className="flex flex-wrap items-center gap-2">
            <button type="button" onClick={() => setShowPreVisitModal(true)} className="px-3 py-1.5 rounded-xl bg-indigo-50 text-indigo-700 border border-indigo-200 text-xs font-bold">
              Runner &amp; Demographic Forms
            </button>
            <button type="button" onClick={() => setShowBenchmarkModal(true)} className="px-3 py-1.5 rounded-xl bg-amber-50 text-amber-800 border border-amber-200 text-xs font-bold flex items-center gap-1.5">
              <Award className="w-3.5 h-3.5" /> Benchmark Library
            </button>
            <button type="button" onClick={handleExportCsv} className="px-3 py-1.5 rounded-xl bg-emerald-50 text-emerald-700 border border-emerald-200 text-xs font-bold flex items-center gap-1.5">
              <Download className="w-3.5 h-3.5" /> Export Excel/CSV
            </button>
          </div>
        </div>

        <div className="grid grid-cols-3 gap-2">
          {(['Testing', 'Analysis', 'Reporting'] as const).map((s, idx) => (
            <button
              key={s}
              type="button"
              onClick={() => setStage(s)}
              className={`p-2.5 rounded-xl border text-left transition ${
                stage === s
                  ? 'bg-cyan-700 text-white border-cyan-700 shadow-sm'
                  : 'bg-slate-50 text-slate-600 border-slate-200 hover:border-cyan-300'
              }`}
            >
              <span className="text-[10px] font-black uppercase opacity-80 block">Stage {idx + 1}</span>
              <span className="text-xs font-bold">{s === 'Analysis' ? 'Analysis & Interpretation' : s}</span>
            </button>
          ))}
        </div>
      </div>

      <ReportEditAccessBar
        access={editAccess}
        contextType="biomech_case"
        contextId={reportDraft.id}
        requesterStaffId={specialistId}
        requesterName={specialistName}
        onRequestSubmitted={() => loadReportEditRequests().then(setEditRequests)}
      />

      <div className="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
        <div className={`lg:col-span-3 ${RECORD_SIDE_PANEL}`}>
          <ReportHistorySidebar
            sameDeptTitle="Case History"
            sameDeptEntries={cases.map((c) => ({
              id: c.id,
              title: c.test_type,
              subtitle: `Status: ${c.status}`,
              date: c.test_date,
              specialistName: isReportAuthor(c, specialistId) ? specialistName : 'Another specialist'
            }))}
            selectedSameDeptId={activeCaseId}
            onSelectSameDept={openCase}
          />
        </div>

        <div className="lg:col-span-9 space-y-4">
          {stage === 'Testing' && (
            <div className="bg-white/95 border border-slate-200 rounded-2xl p-5 space-y-4 shadow-sm">
              {/* 11-Category Selector */}
              <div className="flex flex-wrap gap-1.5">
                {BIOMECH_CATEGORIES.map((cat) => (
                  <button
                    key={cat}
                    type="button"
                    onClick={() => setSelectedCategory(cat)}
                    className={`px-2.5 py-1 rounded-lg text-[11px] font-bold border transition ${
                      selectedCategory === cat
                        ? 'bg-cyan-700 text-white border-cyan-700'
                        : 'bg-slate-50 text-slate-600 border-slate-200 hover:border-cyan-300'
                    }`}
                  >
                    {cat}
                  </button>
                ))}
              </div>

              {/* Quick Add from Test Catalog */}
              <div className="flex flex-wrap items-center gap-2 p-3 rounded-xl bg-slate-50 border border-slate-200/80 text-xs">
                <span className="text-[10px] font-black uppercase text-slate-500">Add Test to Matrix:</span>
                {BIOMECH_CATALOG_PRESETS.filter(
                  (p) => p.category === selectedCategory || selectedCategory === 'History & Demographics'
                ).map((preset) => (
                  <button
                    key={preset.test_name}
                    type="button"
                    onClick={() => handleAddCatalogTest(preset)}
                    className="px-2.5 py-1 rounded-lg bg-white border border-cyan-200 text-cyan-800 hover:bg-cyan-50 font-bold text-[11px] flex items-center gap-1"
                  >
                    <Plus className="w-3 h-3" /> {preset.test_name}
                  </button>
                ))}
              </div>

              {/* Multi-Trial Matrix (Trials 1-6 + Final + Rating) */}
              <div className="overflow-x-auto border border-slate-200 rounded-xl">
                <table className="w-full text-xs">
                  <thead className="bg-slate-50 text-[10px] font-black uppercase text-slate-500">
                    <tr>
                      <th className="p-2 text-left">Test / Parameter</th>
                      {[1, 2, 3, 4, 5, 6].map((t) => (
                        <th key={t} className="p-2">T{t}</th>
                      ))}
                      <th className="p-2">Final</th>
                      <th className="p-2">Grade</th>
                      <th className="p-2"></th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {metrics.map((row) => (
                      <tr key={row.id}>
                        <td className="p-2">
                          <p className="font-bold text-slate-800">{row.test_name}</p>
                          <p className="text-[10px] text-slate-400">{row.parameter_name} ({row.unit})</p>
                        </td>
                        {row.trials.map((val, idx) => (
                          <td key={idx} className="p-1">
                            <input
                              type="text"
                              value={val}
                              onChange={(e) => updateTrialValue(row.id, idx, e.target.value)}
                              className="w-12 px-1 py-1 rounded border border-slate-200 text-center"
                            />
                          </td>
                        ))}
                        <td className="p-2 font-black text-cyan-800 text-center">{row.final_value || '—'}</td>
                        <td className="p-2 text-center">
                          <span className="px-2 py-0.5 rounded-full text-[10px] font-black bg-cyan-50 text-cyan-800 border border-cyan-200">
                            {row.benchmark_rating || 'Pending'}
                          </span>
                        </td>
                        <td className="p-2 text-center">
                          <button type="button" onClick={() => setMetrics(metrics.filter((m) => m.id !== row.id))} className="text-slate-400 hover:text-rose-500">
                            <Trash2 className="w-3.5 h-3.5" />
                          </button>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>

              <div className="flex justify-end gap-3">
                <button type="button" onClick={() => persistTestingAndAdvance('Testing')} className="px-4 py-2 rounded-xl border border-cyan-600 text-cyan-700 text-xs font-black">
                  Save Trials
                </button>
                <button type="button" onClick={() => persistTestingAndAdvance('Analysis')} className="px-5 py-2 rounded-xl bg-cyan-700 hover:bg-cyan-800 text-white text-xs font-black">
                  Finish Testing → Analysis
                </button>
              </div>
            </div>
          )}

          {stage === 'Analysis' && (
            <div className="bg-white/95 border border-slate-200 rounded-2xl p-5 space-y-4 shadow-sm">
              {fpi6Bridge && (
                <div className="p-4 rounded-xl bg-cyan-50 border border-cyan-200 flex items-center justify-between">
                  <div>
                    <span className="text-[10px] font-black uppercase text-cyan-600 block">FPI-6 Clinical Classification Bridge</span>
                    <span className="text-base font-black text-slate-900">{fpi6Bridge.category}</span>
                  </div>
                  <div className="text-right">
                    <span className="text-[10px] font-black uppercase text-slate-400 block">Total Score</span>
                    <span className="text-xl font-black text-cyan-700">{fpi6Bridge.score}</span>
                  </div>
                </div>
              )}

              <div className="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                {[
                  ['normalized_data', 'Normalized Data'],
                  ['central_tendencies', 'Central Tendencies (Mean / Median)'],
                  ['z_scores', 'Z-Scores (Normative Deviations)'],
                  ['correlation_analysis', 'Correlation Analysis'],
                  ['benchmark_comparisons', 'Benchmark Comparisons'],
                  ['individual_team_metrics', 'Individual / Team Metrics']
                ].map(([key, label]) => (
                  <div key={key}>
                    <label className="block text-[10px] font-black uppercase text-slate-400 mb-1">{label}</label>
                    <textarea
                      rows={3}
                      value={(analysisFields as any)[key]}
                      onChange={(e) => setAnalysisFields({ ...analysisFields, [key]: e.target.value })}
                      className="w-full px-3 py-2 rounded-xl border border-slate-200"
                    />
                  </div>
                ))}
                <div className="md:col-span-2">
                  <label className="block text-[10px] font-black uppercase text-slate-400 mb-1">Final Recommendations &amp; Intervention Strategy</label>
                  <textarea
                    rows={3}
                    value={analysisFields.final_recommendations}
                    onChange={(e) => setAnalysisFields({ ...analysisFields, final_recommendations: e.target.value })}
                    className="w-full px-3 py-2 rounded-xl border border-slate-200"
                  />
                </div>
              </div>

              <div className="flex justify-end gap-3">
                <button type="button" onClick={() => persistAnalysisAndAdvance('Analysis')} className="px-4 py-2 rounded-xl border border-cyan-600 text-cyan-700 text-xs font-black">
                  Save Analysis
                </button>
                <button type="button" onClick={() => persistAnalysisAndAdvance('Reporting')} className="px-5 py-2 rounded-xl bg-cyan-700 hover:bg-cyan-800 text-white text-xs font-black">
                  Proceed to 3-Audience Reporting →
                </button>
              </div>
            </div>
          )}

          {stage === 'Reporting' && (
            <div className="bg-white/95 border border-slate-200 rounded-2xl p-5 space-y-4 shadow-sm">
              <div className="flex flex-wrap gap-2 border-b border-slate-100 pb-3">
                {[
                  { id: 'athlete', label: '1. Athlete & Parent Insight' },
                  { id: 'coach', label: '2. Coaching Directives' },
                  { id: 'tech', label: '3. Technical Staff Scientific Plan' }
                ].map((tab) => (
                  <button
                    key={tab.id}
                    type="button"
                    onClick={() => setReportAudienceTab(tab.id as any)}
                    className={`px-4 py-2 rounded-xl text-xs font-black transition ${
                      reportAudienceTab === tab.id ? 'bg-blue-600 text-white shadow-sm' : 'bg-slate-100 text-slate-600'
                    }`}
                  >
                    {tab.label}
                  </button>
                ))}
              </div>

              {reportAudienceTab === 'athlete' && (
                <div className="space-y-3 text-xs">
                  <div>
                    <label className="block text-[10px] font-black uppercase text-slate-400 mb-1">Athlete &amp; Parent Diagnostic Summary</label>
                    <textarea rows={4} disabled={!editAccess.canEdit} value={reportDraft.athlete_summary} onChange={(e) => setReportDraft({ ...reportDraft, athlete_summary: e.target.value })} className="w-full px-3 py-2 rounded-xl border border-slate-200" />
                  </div>
                  <div>
                    <label className="block text-[10px] font-black uppercase text-slate-400 mb-1">Visual Reference Links (one per line)</label>
                    <textarea rows={2} disabled={!editAccess.canEdit} value={reportDraft.athlete_visualization_links} onChange={(e) => setReportDraft({ ...reportDraft, athlete_visualization_links: e.target.value })} className="w-full px-3 py-2 rounded-xl border border-slate-200" />
                  </div>
                </div>
              )}

              {reportAudienceTab === 'coach' && (
                <div className="space-y-3 text-xs">
                  <div>
                    <label className="block text-[10px] font-black uppercase text-slate-400 mb-1">Technique Interpretation</label>
                    <textarea rows={4} disabled={!editAccess.canEdit} value={reportDraft.coach_technique_interpretation} onChange={(e) => setReportDraft({ ...reportDraft, coach_technique_interpretation: e.target.value })} className="w-full px-3 py-2 rounded-xl border border-slate-200" />
                  </div>
                  <div>
                    <label className="block text-[10px] font-black uppercase text-slate-400 mb-1">Direct Coaching Directives</label>
                    <textarea rows={3} disabled={!editAccess.canEdit} value={reportDraft.coach_notes_text} onChange={(e) => setReportDraft({ ...reportDraft, coach_notes_text: e.target.value })} className="w-full px-3 py-2 rounded-xl border border-slate-200" />
                  </div>
                </div>
              )}

              {reportAudienceTab === 'tech' && (
                <div className="space-y-3 text-xs">
                  <div>
                    <label className="block text-[10px] font-black uppercase text-slate-400 mb-1">High-Resolution Technical Interpretation</label>
                    <textarea rows={4} disabled={!editAccess.canEdit} value={reportDraft.tech_detailed_interpretation} onChange={(e) => setReportDraft({ ...reportDraft, tech_detailed_interpretation: e.target.value })} className="w-full px-3 py-2 rounded-xl border border-slate-200" />
                  </div>
                  <div>
                    <label className="block text-[10px] font-black uppercase text-slate-400 mb-1">Actionable Interdisciplinary Training Plan</label>
                    <textarea rows={3} disabled={!editAccess.canEdit} value={reportDraft.tech_actionable_training_plan} onChange={(e) => setReportDraft({ ...reportDraft, tech_actionable_training_plan: e.target.value })} className="w-full px-3 py-2 rounded-xl border border-slate-200" />
                  </div>
                </div>
              )}

              <div className="flex justify-end pt-3 border-t border-slate-100">
                <button type="button" disabled={!editAccess.canEdit} onClick={finalizeBiomechReport} className="px-6 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-black flex items-center gap-1.5 disabled:opacity-50">
                  <CheckCircle2 className="w-4 h-4" /> Complete Case &amp; Publish 3-Audience Report
                </button>
              </div>
            </div>
          )}
        </div>
      </div>

      {/* Benchmark Library Modal with Live Simulator */}
      {showBenchmarkModal && (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm">
          <div className="bg-white rounded-2xl max-w-3xl w-full max-h-[85vh] overflow-y-auto p-6 space-y-4 shadow-2xl">
            <div className="flex items-center justify-between border-b pb-3">
              <h4 className="font-black text-slate-900">Biomechanics Normative Benchmark Library &amp; Live Simulator</h4>
              <button type="button" onClick={() => setShowBenchmarkModal(false)}><X className="w-4 h-4 text-slate-400" /></button>
            </div>
            <div className="space-y-3">
              {benchmarks.map((bm) => {
                const simVal = simInput[bm.id] || '';
                const simGrade = simVal ? gradeAgainstBenchmark(bm.test_name, simVal, benchmarks) : 'Pending Input';
                return (
                  <div key={bm.id} className="p-4 rounded-xl border border-slate-200 bg-slate-50/70 space-y-2 text-xs">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                      <div>
                        <span className="px-2 py-0.5 rounded bg-cyan-100 text-cyan-800 text-[10px] font-black uppercase mr-2">{bm.category}</span>
                        <span className="font-black text-slate-900">{bm.test_name}</span>
                        <span className="text-slate-400 ml-2">({bm.gender}, {bm.min_age}–{bm.max_age} yrs)</span>
                      </div>
                      <div className="flex items-center gap-2">
                        <input
                          type="text"
                          placeholder={`Test value (${bm.unit})`}
                          value={simVal}
                          onChange={(e) => setSimInput({ ...simInput, [bm.id]: e.target.value })}
                          className="w-28 px-2.5 py-1 rounded-lg border border-slate-200 bg-white font-bold"
                        />
                        <span className="px-2.5 py-1 rounded-lg bg-white border border-slate-200 font-black text-[10px] uppercase text-blue-700">
                          {simGrade}
                        </span>
                      </div>
                    </div>
                    <div className="grid grid-cols-4 gap-2 text-[11px]">
                      <div className="p-1.5 rounded bg-emerald-50 text-emerald-800 font-bold">Excellent: {bm.excellent_label}</div>
                      <div className="p-1.5 rounded bg-blue-50 text-blue-800 font-bold">Good: {bm.good_label}</div>
                      <div className="p-1.5 rounded bg-amber-50 text-amber-800 font-bold">Average: {bm.average_label}</div>
                      <div className="p-1.5 rounded bg-rose-50 text-rose-800 font-bold">Poor: {bm.poor_label}</div>
                    </div>
                  </div>
                );
              })}
            </div>
          </div>
        </div>
      )}

      {/* Pre-Visit Runner & Demographic Modal */}
      {showPreVisitModal && (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm">
          <div className="bg-white rounded-2xl max-w-lg w-full p-6 space-y-3 shadow-2xl">
            <div className="flex items-center justify-between border-b pb-2">
              <h4 className="font-black text-slate-900 text-sm">Pre-Visit Intake Forms (Runner &amp; Demographic)</h4>
              <button type="button" onClick={() => setShowPreVisitModal(false)}><X className="w-4 h-4 text-slate-400" /></button>
            </div>
            <p className="text-xs text-slate-500">
              Tokenized intake links for the runner assessment (Physical Metrics, Clinical Context, Injury Matrix, Training Profile, Equipment) and the demographic form.
            </p>
            <div className="p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs space-y-2">
              <div>
                <span className="font-bold text-slate-700 block">Runner Assessment Shareable Link:</span>
                <code className="text-[11px] text-blue-600 break-all">{`${window.location.origin}/?form=runner-assessment&athlete=${athlete.id}`}</code>
              </div>
              <div>
                <span className="font-bold text-slate-700 block">Demographic Form Shareable Link:</span>
                <code className="text-[11px] text-blue-600 break-all">{`${window.location.origin}/?form=biomech-demographic&athlete=${athlete.id}`}</code>
              </div>
            </div>
            <div className="flex justify-end">
              <button type="button" onClick={() => setShowPreVisitModal(false)} className="px-4 py-2 rounded-xl bg-cyan-700 text-white text-xs font-bold">Close</button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
};

