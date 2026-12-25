import React, { useEffect, useMemo, useState } from 'react';
import {
  Activity,
  BarChart3,
  CheckCircle2,
  FileSpreadsheet,
  FileText,
  History,
  Lock,
  Plus,
  Printer,
  Trash2,
  Unlock,
  Upload
} from 'lucide-react';
import {
  Bar,
  BarChart,
  CartesianGrid,
  Cell,
  ComposedChart,
  Legend,
  Line,
  LineChart,
  Pie,
  PieChart,
  ResponsiveContainer,
  Tooltip,
  XAxis,
  YAxis
} from 'recharts';
import { SNC_SECTION_TOGGLES } from '../../lib/physioConstants';
import {
  calculateAcwrMetrics,
  readLocalRecords,
  STORAGE_KEYS,
  upsertLocalRecord,
  writeLocalRecords,
  deleteLocalRecord
} from '../../lib/departmentHelpers';
import {
  evaluateReportEditAccess,
  loadReportEditRequests,
  submitReportEditRequest
} from '../../lib/reportEditAccess';
import { findOwnReportForSession, isReportAuthor, resolveReportLink } from '../../lib/reportOwnership';
import { isSupabaseConfigured, supabase } from '../../lib/supabase';
import {
  ExtendedRegistration,
  ReportEditRequestRecord,
  SncExerciseLogRow,
  SncInjuryScreeningFull,
  SncReportPayload
} from '../../types';
import { SncPrintView } from './SncPrintView';
import { ClinicalModuleProps } from './types';

function createEmptyScreeningFull(): SncInjuryScreeningFull {
  return {
    scapular: '',
    ub_flex_r: '',
    ub_flex_l: '',
    sh_ir_r: '',
    sh_ir_l: '',
    sh_er_r: '',
    sh_er_l: '',
    thor_rot: '',
    sit_reach: '',
    sls_r: '',
    sls_l: '',
    wblt_r: '',
    wblt_l: '',
    ham_r: '',
    ham_l: '',
    quad_r: '',
    quad_l: '',
    hip_er_r: '',
    hip_er_l: '',
    hip_ir_r: '',
    hip_ir_l: '',
    hip_ext_r: '',
    hip_ext_l: '',
    slr_r: '',
    slr_l: '',
    prone_plank: '',
    side_plank_r: '',
    side_plank_l: '',
    stork_r: '',
    stork_l: '',
    deep_squat: '',
    pushup: '',
    fms_score: '',
    summary: ''
  };
}

function createEmptyExercise(): SncExerciseLogRow {
  return {
    exercise: '',
    sets: '',
    reps: '',
    load_kg: '',
    rest: '',
    time_str: '',
    distance_str: ''
  };
}

function createBlankSncReport(
  athlete: ExtendedRegistration,
  specialistId: number,
  specialistName: string,
  departmentId: number
): SncReportPayload {
  const today = new Date().toISOString().split('T')[0];
  return {
    athlete_id: athlete.id,
    specialist_id: specialistId,
    specialist_name: specialistName,
    department_id: departmentId,
    session_date: today,
    training_type: '',
    duration_mins: 60,
    session_rpe: 6,
    intensity: '',
    session_load: 360,
    visible_sections: [],
    other_enabled: false,
    other_assessment_details: '',
    injury_history: athlete.injury_history || '',
    season_phase: '',
    match_dates: [],
    matches_played: '',
    skill_training: { type: '', duration_hours: '', rpe_planned: '', rpe_perceived: '' },
    sc_training: { type: '', duration_hours: '', rpe_planned: '', rpe_perceived: '' },
    total_duration_hours: 0,
    skill_planned_rpe: 0,
    skill_perceived_rpe: 0,
    snc_planned_rpe: 0,
    snc_perceived_rpe: 0,
    warmup_notes: '',
    exercises: [createEmptyExercise()],
    wellness: {
      sleep_duration: 7.5,
      sleep_quality: 5,
      stress: 5,
      soreness: 5
    },
    acwr_metrics: {
      daily_au: 0,
      acute: 0,
      chronic: 0,
      ratio: 0
    },
    injury_screening: {
      fms_total: 0,
      ankle_dorsiflexion_l: '',
      ankle_dorsiflexion_r: '',
      adductor_squeeze: '',
      notes: ''
    },
    screening_full: createEmptyScreeningFull(),
    pdf_attachment_name: '',
    coach_notes: '',
    recovery_notes: '',
    next_session_goals: '',
    signature_name: specialistName,
    is_completed: false,
    specialist_free_edit_used: false
  };
}

function normalizeLoadedSnc(raw: SncReportPayload): SncReportPayload {
  const vis = Array.isArray(raw.visible_sections) ? [...raw.visible_sections] : [];
  const pushIf = (id: string, cond: unknown) => {
    if (cond && !vis.includes(id)) vis.push(id);
  };
  pushIf('section-pdf', raw.pdf_attachment_name);
  pushIf('section-periodization', raw.season_phase || (raw.match_dates && raw.match_dates.length > 0));
  pushIf('section-training', raw.skill_training?.type || raw.sc_training?.type || raw.total_duration_hours);
  pushIf('section-log', raw.exercises?.some((e) => e.exercise.trim() !== ''));
  pushIf('section-wellness', raw.wellness && (raw.wellness.sleep_duration > 0 || raw.wellness.sleep_quality > 0));
  pushIf('section-acwr', raw.acwr_metrics && (raw.acwr_metrics.acute > 0 || raw.acwr_metrics.chronic > 0));
  pushIf(
    'section-screening',
    raw.screening_full && Object.values(raw.screening_full).some((v) => String(v || '').trim() !== '')
  );
  pushIf('section-coach-notes', raw.coach_notes);

  return {
    ...raw,
    visible_sections: vis,
    match_dates:
      raw.match_dates && raw.match_dates.length > 0
        ? raw.match_dates
        : raw.matches_played
        ? raw.matches_played.split(/[,\n|;]+/).map((s) => s.trim()).filter(Boolean)
        : [],
    skill_training: raw.skill_training || {
      type: '',
      duration_hours: '',
      rpe_planned: raw.skill_planned_rpe || '',
      rpe_perceived: raw.skill_perceived_rpe || ''
    },
    sc_training: raw.sc_training || {
      type: '',
      duration_hours: '',
      rpe_planned: raw.snc_planned_rpe || '',
      rpe_perceived: raw.snc_perceived_rpe || ''
    },
    exercises: raw.exercises && raw.exercises.length > 0 ? raw.exercises : [createEmptyExercise()],
    screening_full: raw.screening_full || {
      ...createEmptyScreeningFull(),
      wblt_l: raw.injury_screening?.ankle_dorsiflexion_l || '',
      wblt_r: raw.injury_screening?.ankle_dorsiflexion_r || '',
      fms_score: raw.injury_screening?.fms_total ? String(raw.injury_screening.fms_total) : '',
      summary: raw.injury_screening?.notes || ''
    },
    acwr_metrics: raw.acwr_metrics || { daily_au: 0, acute: 0, chronic: 0, ratio: 0 }
  };
}

function getIsoWeekKey(dateStr: string): string {
  const dt = new Date(dateStr);
  if (Number.isNaN(dt.getTime())) return dateStr;
  const d = new Date(Date.UTC(dt.getFullYear(), dt.getMonth(), dt.getDate()));
  const dayNum = d.getUTCDay() || 7;
  d.setUTCDate(d.getUTCDate() + 4 - dayNum);
  const yearStart = new Date(Date.UTC(d.getUTCFullYear(), 0, 1));
  const weekNo = Math.ceil(((d.getTime() - yearStart.getTime()) / 86400000 + 1) / 7);
  return `${d.getUTCFullYear()}-W${String(weekNo).padStart(2, '0')}`;
}

export const SncClinicalModule: React.FC<ClinicalModuleProps> = ({
  athlete,
  specialistId,
  specialistName,
  departmentId,
  sessionAllocationId,
  initialReportId,
  defaultView = 'entry',
  isReadOnly: propReadOnly = false,
  onSessionCompleted,
  onNotify
}) => {
  const [activeTab, setActiveTab] = useState<'entry' | 'report' | 'analytics'>(
    initialReportId && defaultView === 'entry' ? 'report' : defaultView
  );
  const [reports, setReports] = useState<SncReportPayload[]>([]);
  const [form, setForm] = useState<SncReportPayload>(() =>
    createBlankSncReport(athlete, specialistId, specialistName, departmentId)
  );
  const [durationManuallyEdited, setDurationManuallyEdited] = useState(false);
  const [saving, setSaving] = useState(false);

  // Analytics filters
  const [fromDate, setFromDate] = useState(() => {
    const d = new Date();
    d.setMonth(d.getMonth() - 1);
    return d.toISOString().split('T')[0];
  });
  const [toDate, setToDate] = useState(() => new Date().toISOString().split('T')[0]);
  const [loadTrendMode, setLoadTrendMode] = useState<'weekly' | 'monthly'>('weekly');

  // Consolidated Full Report Modal (#modalSncFullReport) & Single Report Print View
  const [fullReportModalOpen, setFullReportModalOpen] = useState(false);
  const [fullReportPage, setFullReportPage] = useState(1);
  const [printOpen, setPrintOpen] = useState(false);

  // Edit lock state in Report View
  const [editRequests, setEditRequests] = useState<ReportEditRequestRecord[]>([]);
  useEffect(() => {
    loadReportEditRequests().then(setEditRequests);
  }, []);

  // Another specialist's report can be read, never changed
  const isOwnReport = isReportAuthor(form, specialistId);
  const editAccess = evaluateReportEditAccess(
    form.id,
    isOwnReport,
    Boolean(form.specialist_free_edit_used),
    editRequests,
    'snc_report'
  );
  const [unlockModalOpen, setUnlockModalOpen] = useState(false);
  const [unlockReason, setUnlockReason] = useState('');

  useEffect(() => {
    const all = readLocalRecords<SncReportPayload>(STORAGE_KEYS.SNC_REPORTS, []);
    const athReports = all
      .filter((r) => Number(r.athlete_id) === Number(athlete.id))
      .sort((a, b) => (b.session_date || '').localeCompare(a.session_date || ''));
    setReports(athReports);

    const target = initialReportId
      ? athReports.find((r) => Number(r.id) === Number(initialReportId))
      : findOwnReportForSession(
          athReports.filter((r) => !r.is_completed),
          sessionAllocationId,
          specialistId
        );
    if (target) {
      setForm(normalizeLoadedSnc(target));
    } else {
      setForm(createBlankSncReport(athlete, specialistId, specialistName, departmentId));
    }
  }, [athlete, specialistId, specialistName, departmentId, sessionAllocationId, initialReportId]);

  const isReportViewMode = activeTab === 'report';
  const canEditInReportView = editAccess.canEdit;
  const requestPending = editAccess.hasPendingRequest;
  const isReadOnly = propReadOnly || !isOwnReport || (isReportViewMode && Boolean(form.id) && !canEditInReportView);

  const isSectionVisible = (id: string) => (form.visible_sections || []).includes(id);

  const toggleSection = (id: string) => {
    setForm((prev) => {
      const cur = prev.visible_sections || [];
      return {
        ...prev,
        visible_sections: cur.includes(id) ? cur.filter((x) => x !== id) : [...cur, id]
      };
    });
  };

  const toggleAllSections = () => {
    const allIds = SNC_SECTION_TOGGLES.map((s) => s.id);
    const allOpen = allIds.every((id) => (form.visible_sections || []).includes(id));
    setForm((prev) => ({
      ...prev,
      visible_sections: allOpen ? [] : allIds
    }));
  };

  // Recalculate Training Details totals & Daily Workload (AU) matching snc_assessment_workspace_scripts.php
  const skillHrs = Number(form.skill_training?.duration_hours || 0);
  const scHrs = Number(form.sc_training?.duration_hours || 0);
  const totalTrainingHours = skillHrs + scHrs;
  const scPrpe = Number(form.sc_training?.rpe_perceived || 0);
  const dailyAuComputed = totalTrainingHours * scPrpe;

  const acuteVal = Number(form.acwr_metrics?.acute || 0);
  const chronicVal = Number(form.acwr_metrics?.chronic || 0);
  const acwrRatioComputed = chronicVal > 0 ? Number((acuteVal / chronicVal).toFixed(2)) : 0;

  const syncTrainingHours = (nextSkillHrs: number | '', nextScHrs: number | '') => {
    const tot = Number(nextSkillHrs || 0) + Number(nextScHrs || 0);
    const syncedMins = Math.round(tot * 60);
    setForm((prev) => {
      const nextDuration =
        !durationManuallyEdited && syncedMins >= 1 && syncedMins <= 360
          ? syncedMins
          : prev.duration_mins;
      return {
        ...prev,
        total_duration_hours: Number(tot.toFixed(2)),
        duration_mins: nextDuration,
        session_load: nextDuration * Number(prev.session_rpe || 0)
      };
    });
  };

  const handleDeleteHistory = (id?: number) => {
    if (!id) return;
    if (!isReportAuthor(reports.find((r) => Number(r.id) === Number(id)), specialistId)) {
      onNotify?.('Only the specialist who wrote this report can delete it.', 'warning');
      return;
    }
    if (!window.confirm('Delete this S&C session report from history?')) return;
    const remainingAll = deleteLocalRecord<SncReportPayload>(STORAGE_KEYS.SNC_REPORTS, id);
    const athRemaining = remainingAll
      .filter((r) => Number(r.athlete_id) === Number(athlete.id))
      .sort((a, b) => (b.session_date || '').localeCompare(a.session_date || ''));
    setReports(athRemaining);
    if (form.id === id) {
      setForm(createBlankSncReport(athlete, specialistId, specialistName, departmentId));
    }
    onNotify?.('Deleted S&C session report.', 'info');
  };

  // CSV / TSV Import matching legacy ajax_import_snc_reports.php aliases
  const handleCsvImport = (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = () => {
      const text = String(reader.result || '');
      const lines = text.split(/\r?\n/).filter((l) => l.trim() !== '');
      if (lines.length < 2) {
        onNotify?.('CSV file must have a header row and at least 1 data row.', 'warning');
        return;
      }
      const sep = lines[0].includes('\t') ? '\t' : ',';
      const headers = lines[0].split(sep).map((h) => h.replace(/^"|"$/g, '').trim());
      const rows = lines.slice(1).map((line) => {
        const cols = line.split(sep).map((c) => c.replace(/^"|"$/g, '').trim());
        const obj: Record<string, string> = {};
        headers.forEach((h, i) => {
          obj[h] = cols[i] ?? '';
        });
        return obj;
      });

      const pick = (row: Record<string, string>, aliases: string[]): string => {
        for (const a of aliases) {
          if (row[a] !== undefined && row[a] !== '') return row[a];
        }
        return '';
      };

      let importedCount = 0;
      let latestImported: SncReportPayload | null = null;
      for (const row of rows) {
        const dateStr =
          pick(row, ['assessmentDate', 'reportDate', 'ReportDate', 'date', 'Date']) ||
          new Date().toISOString().split('T')[0];
        let mins = Number(
          pick(row, ['duration_mins', 'DurationMins', 'Duration', 'duration', 'scDurationMins']) || 0
        );
        if (mins <= 0) {
          const hrs = Number(
            pick(row, ['scDuration', 'sc_duration', 'DurationHours', 'duration_hours', 'sc_duration_hours']) || 0
          );
          if (hrs > 0) mins = Math.round(hrs * 60);
        }
        mins = Math.max(1, Math.min(360, mins || 60));
        const rpe = Math.max(
          0,
          Math.min(
            10,
            Number(pick(row, ['session_rpe', 'SessionRPE', 'RPE', 'rpe', 'scPRPEPerceived', 'sc_prpe']) || 0)
          )
        );
        let load = Number(pick(row, ['session_load', 'SessionLoad', 'Workload', 'dailyWorkload']) || 0);
        if (load <= 0 && rpe > 0) load = mins * rpe;

        const importedPayload: SncReportPayload = {
          ...createBlankSncReport(athlete, specialistId, specialistName, departmentId),
          id: Date.now() + importedCount,
          session_date: dateStr,
          training_type:
            pick(row, ['training_type', 'TrainingType', 'sc_training_type', 'scType', 'Type']) ||
            'Strength',
          duration_mins: mins,
          session_rpe: rpe || 5,
          intensity: pick(row, ['intensity', 'Intensity']),
          session_load: load,
          coach_notes: pick(row, ['coach_notes', 'coachNotes', 'notes', 'Notes']),
          wellness: {
            sleep_duration: Number(pick(row, ['sleep_duration', 'sleepDuration']) || 7.5),
            sleep_quality: Number(pick(row, ['sleep_quality', 'sleepQuality']) || 5),
            stress: Number(pick(row, ['stress_level', 'stressLevel', 'fatigue_level', 'fatigueLevel']) || 5),
            soreness: Number(pick(row, ['muscle_soreness', 'muscleSoreness', 'soreness']) || 5)
          },
          acwr_metrics: {
            daily_au: load,
            acute: Number(pick(row, ['acute_workload', 'acuteLoad', 'acwr_acute']) || 0),
            chronic: Number(pick(row, ['chronic_workload', 'chronicLoad', 'acwr_chronic']) || 0),
            ratio: Number(pick(row, ['acwr_ratio', 'acwr', 'ACWR', 'acwrRatio']) || 0)
          },
          is_completed: true
        };
        upsertLocalRecord(STORAGE_KEYS.SNC_REPORTS, importedPayload);
        latestImported = importedPayload;
        importedCount++;
      }

      const refreshed = readLocalRecords<SncReportPayload>(STORAGE_KEYS.SNC_REPORTS, [])
        .filter((r) => Number(r.athlete_id) === Number(athlete.id))
        .sort((a, b) => (b.session_date || '').localeCompare(a.session_date || ''));
      setReports(refreshed);
      if (latestImported) setForm(normalizeLoadedSnc(latestImported));
      onNotify?.(`Imported ${importedCount} S&C row(s) from CSV.`, 'success');
    };
    reader.readAsText(file);
  };

  const buildPayloadForSave = (markCompleted: boolean, isEditSave = false): SncReportPayload => {
    const mins = Math.max(1, Math.min(360, Number(form.duration_mins || 60)));
    const rpe = Math.max(1, Math.min(10, Number(form.session_rpe || 1)));
    const computedLoad = mins * rpe;
    const link = resolveReportLink(form, { sessionAllocationId, departmentId });
    return {
      ...form,
      id: form.id || Date.now(),
      athlete_id: athlete.id,
      specialist_id: specialistId,
      specialist_name: form.signature_name || specialistName,
      department_id: link.departmentId,
      appointment_id: link.appointmentId,
      duration_mins: mins,
      session_rpe: rpe,
      session_load: computedLoad,
      total_duration_hours: Number((totalTrainingHours || mins / 60).toFixed(2)),
      matches_played: (form.match_dates || []).filter(Boolean).join(', '),
      acwr_metrics: {
        daily_au: Number(dailyAuComputed.toFixed(2)),
        acute: acuteVal,
        chronic: chronicVal,
        ratio: acwrRatioComputed
      },
      injury_screening: {
        fms_total: Number(form.screening_full?.fms_score || form.injury_screening?.fms_total || 0),
        ankle_dorsiflexion_l: form.screening_full?.wblt_l || '',
        ankle_dorsiflexion_r: form.screening_full?.wblt_r || '',
        adductor_squeeze: form.injury_screening?.adductor_squeeze || '',
        notes: form.screening_full?.summary || ''
      },
      is_completed: markCompleted || form.is_completed,
      specialist_free_edit_used: isEditSave ? true : form.specialist_free_edit_used,
      created_at: form.created_at || new Date().toISOString()
    };
  };

  const handleSave = async (markCompleted: boolean, isEditSave = false) => {
    if (!isOwnReport) {
      onNotify?.('This report was written by another specialist. Use "+ New Session" to write your own.', 'warning');
      return;
    }
    if (!form.training_type) {
      onNotify?.('Please select Training type in Session summary (required for save).', 'warning');
      return;
    }
    if (form.duration_mins < 1 || form.duration_mins > 360) {
      onNotify?.('Duration (mins) must be between 1 and 360.', 'warning');
      return;
    }
    if (form.session_rpe < 1 || form.session_rpe > 10) {
      onNotify?.('Session RPE must be between 1 and 10.', 'warning');
      return;
    }

    setSaving(true);
    try {
      const payload = buildPayloadForSave(markCompleted, isEditSave);
      const updated = upsertLocalRecord<SncReportPayload>(STORAGE_KEYS.SNC_REPORTS, payload)
        .filter((r) => Number(r.athlete_id) === Number(athlete.id))
        .sort((a, b) => (b.session_date || '').localeCompare(a.session_date || ''));
      setReports(updated);
      setForm(normalizeLoadedSnc(payload));

      if (isSupabaseConfigured && sessionAllocationId) {
        try {
          await supabase
            .from('session_allocations')
            .update({ status: 'completed' })
            .eq('id', sessionAllocationId);
        } catch {
          // Best effort
        }
      }

      onSessionCompleted?.();
      onNotify?.(
        isEditSave
          ? 'S&C report updated. Free self-service edit is now locked.'
          : 'S&C Session Report saved cleanly.',
        'success'
      );

      if (markCompleted && !isEditSave) {
        setFullReportModalOpen(true);
      }
    } finally {
      setSaving(false);
    }
  };

  // Rolling 7-day / 28-day ACWR Series mirroring ajax_get_snc_analytics.php verbatim
  const analyticsTimeline = useMemo(() => {
    const asc = [...reports].sort((a, b) =>
      (a.session_date || '').localeCompare(b.session_date || '')
    );
    const dayMs = 86400 * 1000;
    return asc.map((cur) => {
      const curMs = new Date(cur.session_date).getTime();
      let acuteSum = 0;
      let chronicSum = 0;
      if (!Number.isNaN(curMs)) {
        for (const prev of asc) {
          const prevMs = new Date(prev.session_date).getTime();
          if (Number.isNaN(prevMs)) continue;
          const diff = (curMs - prevMs) / dayMs;
          const load = Number(prev.session_load || (prev.duration_mins || 60) * (prev.session_rpe || 0));
          if (diff >= 0 && diff < 7) acuteSum += load;
          if (diff >= 0 && diff < 28) chronicSum += load;
        }
      }
      const acuteAvg = Number((acuteSum / 7).toFixed(1));
      const chronicAvg = Number((chronicSum / 28).toFixed(1));
      const acwr = chronicAvg > 0 ? Number((acuteAvg / chronicAvg).toFixed(2)) : 0;

      // Top performance highlight
      const topEx = cur.exercises?.find((e) => e.exercise.trim() !== '');
      const perfHighlight = topEx
        ? topEx.one_rm_est
          ? `${topEx.exercise}: ${topEx.one_rm_est}kg`
          : topEx.exercise
        : '—';

      return {
        id: cur.id,
        date: cur.session_date,
        training_type: cur.training_type || 'S&C',
        session_load: Number(cur.session_load || 0),
        duration_mins: Number(cur.duration_mins || 0),
        session_rpe: Number(cur.session_rpe || 0),
        acute_load: acuteAvg,
        chronic_load: chronicAvg,
        acwr,
        perfHighlight,
        exercises: cur.exercises || []
      };
    });
  }, [reports]);

  const dateFilteredTimeline = useMemo(
    () =>
      analyticsTimeline.filter((r) => {
        if (fromDate && r.date < fromDate) return false;
        if (toDate && r.date > toDate) return false;
        return true;
      }),
    [analyticsTimeline, fromDate, toDate]
  );

  // Chart 2: Strength Progression (1RM Trend, first 3 unique exercises across full history)
  const { oneRmExercises, oneRmSeries } = useMemo(() => {
    const names: string[] = [];
    for (const r of analyticsTimeline) {
      for (const ex of r.exercises) {
        const nm = ex.exercise.trim();
        if (nm && !names.includes(nm) && names.length < 3) names.push(nm);
      }
    }
    const series = analyticsTimeline.map((r) => {
      const point: Record<string, unknown> = { date: r.date };
      for (const nm of names) {
        const match = r.exercises.find((e) => e.exercise.trim() === nm);
        if (match) {
          const explicit = Number(match.one_rm_est || 0);
          const loadNum = parseFloat(String(match.load_kg || '').replace(/[^\d.]/g, ''));
          const repsNum = parseInt(String(match.reps || ''), 10);
          const est =
            explicit > 0
              ? explicit
              : !Number.isNaN(loadNum) && loadNum > 0 && repsNum > 0 && repsNum < 37
              ? Number((loadNum * (36 / (37 - repsNum))).toFixed(1))
              : null;
          point[nm] = est;
        }
      }
      return point;
    });
    return { oneRmExercises: names, oneRmSeries: series };
  }, [analyticsTimeline]);

  // Chart 4: Strength Progression (Load Trend) Weekly / Monthly
  const loadTrendSeries = useMemo(() => {
    const buckets: Record<string, number[]> = {};
    for (const r of analyticsTimeline) {
      const loads = r.exercises
        .map((e) => parseFloat(String(e.load_kg || '').replace(/[^\d.]/g, '')))
        .filter((n) => !Number.isNaN(n) && n > 0);
      if (loads.length === 0) continue;
      const reportMean = loads.reduce((a, b) => a + b, 0) / loads.length;
      const key =
        loadTrendMode === 'weekly' ? getIsoWeekKey(r.date) : (r.date || '').slice(0, 7);
      if (!buckets[key]) buckets[key] = [];
      buckets[key].push(reportMean);
    }
    return Object.entries(buckets)
      .sort(([a], [b]) => a.localeCompare(b))
      .map(([period, vals]) => ({
        period,
        avgLoad: Number((vals.reduce((a, b) => a + b, 0) / vals.length).toFixed(1))
      }));
  }, [analyticsTimeline, loadTrendMode]);

  // Wellness PieChart data
  const wellnessChartData = [
    { name: 'Sleep Duration', value: Math.max(0.1, Number(form.wellness?.sleep_duration || 0)), color: '#60a5fa' },
    { name: 'Sleep Quality', value: Math.max(0.1, Number(form.wellness?.sleep_quality || 0)), color: '#34d399' },
    { name: 'Stress', value: Math.max(0.1, Number(form.wellness?.stress || 0)), color: '#fbbf24' },
    { name: 'Soreness', value: Math.max(0.1, Number(form.wellness?.soreness || 0)), color: '#f87171' }
  ];

  // Auto-fill Acute / Chronic from rolling history helper
  const handleAutoComputeAcwrFromHistory = () => {
    const simulated = buildPayloadForSave(false);
    const metrics = calculateAcwrMetrics([...reports, simulated], form.session_date);
    setForm((prev) => ({
      ...prev,
      acwr_metrics: {
        daily_au: Number(dailyAuComputed.toFixed(2)),
        acute: metrics.acuteLoadAvg,
        chronic: metrics.chronicLoadAvg,
        ratio: metrics.acwrRatio
      }
    }));
    onNotify?.(`Computed 7d Acute (${metrics.acuteLoadAvg}) & 28d Chronic (${metrics.chronicLoadAvg}).`, 'info');
  };

  // Pagination for #modalSncFullReport (12 rows/page)
  const latestEntry = analyticsTimeline[analyticsTimeline.length - 1];
  const fullReportPerPage = 12;
  const fullReportTotalPages = Math.max(1, Math.ceil(analyticsTimeline.length / fullReportPerPage));
  const fullReportRows = [...analyticsTimeline]
    .reverse()
    .slice((fullReportPage - 1) * fullReportPerPage, fullReportPage * fullReportPerPage);

  return (
    <div className="space-y-5">
      {/* Top 3 Legacy Summary Cards + Toolbar */}
      <div className="bg-white/95 rounded-3xl border border-slate-200 shadow-sm p-5 space-y-4">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div className="grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs">
            <div>
              <p className="text-[10px] font-black uppercase tracking-wider text-slate-400">Athlete</p>
              <p className="font-black text-slate-900">{athlete.full_name}</p>
            </div>
            <div>
              <p className="text-[10px] font-black uppercase tracking-wider text-slate-400">Specialist</p>
              <p className="font-bold text-slate-700">{specialistName}</p>
            </div>
            <div>
              <p className="text-[10px] font-black uppercase tracking-wider text-slate-400">Session slot</p>
              <p className="font-bold text-sky-700">
                {sessionAllocationId ? `Allocation #${sessionAllocationId}` : 'Ad-hoc / Direct Session'}
              </p>
            </div>
          </div>

          <div className="flex flex-wrap items-center gap-2">
            {(
              [
                { id: 'entry', label: 'DATA ENTRY', icon: FileText },
                { id: 'report', label: 'REPORT VIEW', icon: History },
                { id: 'analytics', label: 'PROGRESS ANALYTICS', icon: BarChart3 }
              ] as const
            ).map((t) => {
              const Icon = t.icon;
              return (
                <button
                  key={t.id}
                  type="button"
                  onClick={() => setActiveTab(t.id)}
                  className={`px-3.5 py-2 rounded-xl text-xs font-black flex items-center gap-1.5 transition ${
                    activeTab === t.id
                      ? 'bg-[#005af5] text-white shadow-sm'
                      : 'bg-slate-100 text-slate-700 hover:bg-slate-200'
                  }`}
                >
                  <Icon className="w-3.5 h-3.5" />
                  {t.label}
                </button>
              );
            })}

            <label className="px-3.5 py-2 rounded-xl bg-emerald-50 border border-emerald-200 hover:bg-emerald-100 text-emerald-800 text-xs font-black cursor-pointer flex items-center gap-1.5">
              <FileSpreadsheet className="w-3.5 h-3.5" /> Import CSV/Excel
              <input
                type="file"
                accept=".csv,.tsv,.txt"
                onChange={handleCsvImport}
                className="hidden"
              />
            </label>

            <button
              type="button"
              onClick={() => setPrintOpen(true)}
              className="px-3.5 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-black flex items-center gap-1.5"
            >
              <Printer className="w-3.5 h-3.5" /> Print Single Report
            </button>
          </div>
        </div>
      </div>

      {/* PROGRESS ANALYTICS TAB (Dark Telemetry Layout matching snc_session_report.php) */}
      {activeTab === 'analytics' && (
        <div className="rounded-3xl bg-slate-950 text-slate-100 p-6 space-y-6 border border-slate-800 shadow-xl">
          <div className="flex flex-wrap items-end justify-between gap-4 border-b border-slate-800 pb-4">
            <div>
              <p className="text-[10px] font-black uppercase tracking-widest text-sky-400">
                Legacy #analytics-view · ajax_get_snc_analytics.php
              </p>
              <h3 className="text-lg font-black text-white">Progress Analytics Telemetry</h3>
            </div>
            <div className="flex flex-wrap items-end gap-3 text-xs">
              <div>
                <label className="block text-[10px] font-bold uppercase text-slate-400 mb-1">
                  From
                </label>
                <input
                  type="date"
                  value={fromDate}
                  onChange={(e) => setFromDate(e.target.value)}
                  className="px-3 py-1.5 rounded-xl bg-slate-900 border border-slate-700 text-white"
                />
              </div>
              <div>
                <label className="block text-[10px] font-bold uppercase text-slate-400 mb-1">
                  To
                </label>
                <input
                  type="date"
                  value={toDate}
                  onChange={(e) => setToDate(e.target.value)}
                  className="px-3 py-1.5 rounded-xl bg-slate-900 border border-slate-700 text-white"
                />
              </div>
            </div>
          </div>

          <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
            {/* Chart 1: Longitudinal Workload Analysis (ACWR) */}
            <div className="rounded-2xl bg-slate-900 border border-slate-800 p-4 space-y-3">
              <h4 className="text-xs font-black uppercase tracking-wider text-sky-300">
                Longitudinal Workload Analysis (ACWR)
              </h4>
              <div className="h-64 w-full">
                <ResponsiveContainer width="100%" height="100%">
                  <ComposedChart data={dateFilteredTimeline}>
                    <CartesianGrid strokeDasharray="3 3" stroke="#1e293b" />
                    <XAxis dataKey="date" tick={{ fontSize: 10, fill: '#94a3b8' }} />
                    <YAxis yAxisId="left" tick={{ fontSize: 10, fill: '#94a3b8' }} />
                    <YAxis
                      yAxisId="right"
                      orientation="right"
                      domain={[0, 2.5]}
                      tick={{ fontSize: 10, fill: '#fbbf24' }}
                    />
                    <Tooltip contentStyle={{ backgroundColor: '#0f172a', borderColor: '#334155' }} />
                    <Legend />
                    <Bar
                      yAxisId="left"
                      dataKey="acute_load"
                      name="Acute Load (7-Day Avg)"
                      fill="#38bdf8"
                      radius={[4, 4, 0, 0]}
                    />
                    <Line
                      yAxisId="left"
                      type="monotone"
                      dataKey="chronic_load"
                      name="Chronic Load (28-Day Avg)"
                      stroke="#94a3b8"
                      strokeDasharray="5 5"
                      strokeWidth={2}
                    />
                    <Line
                      yAxisId="right"
                      type="monotone"
                      dataKey="acwr"
                      name="ACWR Ratio (Banister)"
                      stroke="#f59e0b"
                      strokeWidth={2.5}
                    />
                  </ComposedChart>
                </ResponsiveContainer>
              </div>
            </div>

            {/* Chart 2: Strength Progression (1RM Trend) */}
            <div className="rounded-2xl bg-slate-900 border border-slate-800 p-4 space-y-3">
              <h4 className="text-xs font-black uppercase tracking-wider text-emerald-300">
                Strength Progression (1RM Trend — Unfiltered)
              </h4>
              <div className="h-64 w-full">
                <ResponsiveContainer width="100%" height="100%">
                  <LineChart data={oneRmSeries}>
                    <CartesianGrid strokeDasharray="3 3" stroke="#1e293b" />
                    <XAxis dataKey="date" tick={{ fontSize: 10, fill: '#94a3b8' }} />
                    <YAxis tick={{ fontSize: 10, fill: '#94a3b8' }} />
                    <Tooltip contentStyle={{ backgroundColor: '#0f172a', borderColor: '#334155' }} />
                    <Legend />
                    {oneRmExercises.map((nm, i) => (
                      <Line
                        key={nm}
                        type="monotone"
                        dataKey={nm}
                        name={`${nm} (Est 1RM kg)`}
                        stroke={['#34d399', '#60a5fa', '#f472b6'][i % 3]}
                        strokeWidth={2}
                        connectNulls
                      />
                    ))}
                  </LineChart>
                </ResponsiveContainer>
              </div>
            </div>

            {/* Chart 3: Session Intensity (RPE Distribution) */}
            <div className="rounded-2xl bg-slate-900 border border-slate-800 p-4 space-y-3">
              <h4 className="text-xs font-black uppercase tracking-wider text-rose-300">
                Session Intensity (RPE Distribution)
              </h4>
              <div className="h-64 w-full">
                <ResponsiveContainer width="100%" height="100%">
                  <BarChart data={dateFilteredTimeline}>
                    <CartesianGrid strokeDasharray="3 3" stroke="#1e293b" />
                    <XAxis dataKey="date" tick={{ fontSize: 10, fill: '#94a3b8' }} />
                    <YAxis domain={[0, 10]} tick={{ fontSize: 10, fill: '#94a3b8' }} />
                    <Tooltip contentStyle={{ backgroundColor: '#0f172a', borderColor: '#334155' }} />
                    <Bar dataKey="session_rpe" name="Session RPE" fill="#fb7185" radius={[4, 4, 0, 0]} />
                  </BarChart>
                </ResponsiveContainer>
              </div>
            </div>

            {/* Chart 4: Strength Progression (Load Trend) */}
            <div className="rounded-2xl bg-slate-900 border border-slate-800 p-4 space-y-3">
              <div className="flex items-center justify-between">
                <h4 className="text-xs font-black uppercase tracking-wider text-amber-300">
                  Strength Progression (Load Trend)
                </h4>
                <div className="flex gap-1.5 text-[11px]">
                  <button
                    type="button"
                    onClick={() => setLoadTrendMode('weekly')}
                    className={`px-2.5 py-1 rounded-lg font-bold ${
                      loadTrendMode === 'weekly'
                        ? 'bg-sky-600 text-white'
                        : 'bg-slate-800 text-slate-300'
                    }`}
                  >
                    Weekly
                  </button>
                  <button
                    type="button"
                    onClick={() => setLoadTrendMode('monthly')}
                    className={`px-2.5 py-1 rounded-lg font-bold ${
                      loadTrendMode === 'monthly'
                        ? 'bg-sky-600 text-white'
                        : 'bg-slate-800 text-slate-300'
                    }`}
                  >
                    Monthly
                  </button>
                </div>
              </div>
              <div className="h-64 w-full">
                <ResponsiveContainer width="100%" height="100%">
                  <LineChart data={loadTrendSeries}>
                    <CartesianGrid strokeDasharray="3 3" stroke="#1e293b" />
                    <XAxis dataKey="period" tick={{ fontSize: 10, fill: '#94a3b8' }} />
                    <YAxis tick={{ fontSize: 10, fill: '#94a3b8' }} />
                    <Tooltip contentStyle={{ backgroundColor: '#0f172a', borderColor: '#334155' }} />
                    <Line
                      type="monotone"
                      dataKey="avgLoad"
                      name="Average Load (kg)"
                      stroke="#fbbf24"
                      strokeWidth={2.5}
                    />
                  </LineChart>
                </ResponsiveContainer>
              </div>
            </div>
          </div>
        </div>
      )}

      {/* DATA ENTRY + REPORT VIEW MAIN GRID */}
      {activeTab !== 'analytics' && (
        <div className="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
          {/* Reports History Sidebar (#snc-history-sidebar) */}
          <aside className="lg:col-span-4 bg-white rounded-3xl border border-slate-200 shadow-sm p-5 space-y-3 no-print">
            <div className="flex items-center justify-between border-b border-slate-100 pb-3">
              <div>
                <p className="text-[10px] font-black uppercase tracking-widest text-sky-600">
                  Legacy #snc-history-sidebar
                </p>
                <h3 className="text-base font-black text-slate-900">Reports history</h3>
              </div>
              <button
                type="button"
                onClick={() => {
                  setForm(createBlankSncReport(athlete, specialistId, specialistName, departmentId));
                  setDurationManuallyEdited(false);
                  setActiveTab('entry');
                }}
                className="px-2.5 py-1 rounded-lg bg-sky-50 hover:bg-sky-100 text-sky-700 text-[11px] font-black"
              >
                + New Session
              </button>
            </div>

            {reports.length === 0 ? (
              <p className="text-xs text-slate-400 italic py-4 text-center">
                No S&amp;C session reports recorded yet.
              </p>
            ) : (
              <div className="space-y-2 max-h-[620px] overflow-y-auto pr-1">
                {reports.map((rep, idx) => {
                  const isCurrent = rep.id && rep.id === form.id;
                  return (
                    <div
                      key={rep.id || idx}
                      className={`p-3 rounded-2xl border transition flex items-center justify-between gap-2 ${
                        isCurrent
                          ? 'bg-sky-50 border-sky-300'
                          : 'bg-slate-50/70 border-slate-200 hover:bg-white'
                      }`}
                    >
                      <div className="min-w-0">
                        <p className="text-xs font-black text-slate-800 truncate">
                          {rep.training_type || 'S&C Session'} · {rep.session_date}
                        </p>
                        <p className="text-[11px] text-slate-500">
                          Load {rep.session_load} AU · RPE {rep.session_rpe}/10
                        </p>
                      </div>
                      <div className="flex items-center gap-1.5 shrink-0">
                        {isCurrent ? (
                          <span className="px-2 py-0.5 rounded-full bg-sky-600 text-white text-[10px] font-black">
                            Current
                          </span>
                        ) : (
                          <button
                            type="button"
                            onClick={() => {
                              setForm(normalizeLoadedSnc(rep));
                              setActiveTab('report');
                            }}
                            className="px-2.5 py-1 rounded-lg bg-white border border-slate-200 hover:border-sky-400 text-[11px] font-bold text-slate-700"
                          >
                            View report
                          </button>
                        )}
                        <button
                          type="button"
                          onClick={() => handleDeleteHistory(rep.id)}
                          className="p-1 text-rose-500 hover:bg-rose-50 rounded"
                          title="Delete S&C report"
                        >
                          <Trash2 className="w-3.5 h-3.5" />
                        </button>
                      </div>
                    </div>
                  );
                })}
              </div>
            )}
          </aside>

          {/* Main Assessment Sheet (#snc-assessment-root) */}
          <div className="lg:col-span-8 space-y-5">
            {/* Report View Lock Status Banner */}
            {isReportViewMode && form.id && (
              <div className="rounded-2xl bg-slate-50 border border-slate-200 px-5 py-3 flex flex-wrap items-center justify-between gap-3">
                <div className="flex items-center gap-2 text-xs">
                  {canEditInReportView ? (
                    <span className="px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-800 font-black flex items-center gap-1">
                      <Unlock className="w-3.5 h-3.5" />
                      {form.specialist_free_edit_used
                        ? 'Unlocked via IT Grant — save when done'
                        : 'Edit mode — save when done (1 free edit available)'}
                    </span>
                  ) : requestPending ? (
                    <span className="px-2.5 py-1 rounded-full bg-amber-100 text-amber-800 font-black flex items-center gap-1">
                      <Lock className="w-3.5 h-3.5" /> Edit request pending IT review
                    </span>
                  ) : (
                    <span className="px-2.5 py-1 rounded-full bg-slate-200 text-slate-700 font-black flex items-center gap-1">
                      <Lock className="w-3.5 h-3.5" /> {isOwnReport ? 'Read-only Report (Locked)' : 'Written by another specialist (read-only)'}
                    </span>
                  )}
                </div>
                {isOwnReport && !canEditInReportView && !requestPending && (
                  <button
                    type="button"
                    onClick={() => setUnlockModalOpen(true)}
                    className="px-3.5 py-1.5 rounded-xl bg-amber-500 hover:bg-amber-600 text-white text-xs font-black"
                  >
                    Request edit access
                  </button>
                )}
              </div>
            )}

            <fieldset disabled={isReadOnly} className="space-y-6 border-0 m-0 min-w-0">
              {/* #section-basic: Basic Information + Session Summary */}
              <section id="section-basic" className="bg-white rounded-3xl border border-slate-200 shadow-sm p-6 space-y-5">
                <h2 className="text-lg font-black text-slate-900 border-b border-slate-100 pb-2">
                  Basic Information
                </h2>

                {/* 10 Disabled Registration Reference Fields + 2 Editable Fields */}
                <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-3 text-xs">
                  <div>
                    <label className="block font-bold text-slate-500 mb-1">Athlete Name</label>
                    <input type="text" disabled value={athlete.full_name} className="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 text-slate-500" />
                  </div>
                  <div>
                    <label className="block font-bold text-slate-500 mb-1">Athlete ID</label>
                    <input type="text" disabled value={String(athlete.id)} className="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 text-slate-500" />
                  </div>
                  <div>
                    <label className="block font-bold text-slate-500 mb-1">DOB</label>
                    <input type="date" disabled value={athlete.dob || ''} className="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 text-slate-500" />
                  </div>
                  <div>
                    <label className="block font-bold text-slate-500 mb-1">Gender</label>
                    <input type="text" disabled value={athlete.gender || ''} className="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 text-slate-500" />
                  </div>
                  <div>
                    <label className="block font-bold text-slate-500 mb-1">Phone</label>
                    <input type="text" disabled value={athlete.phone || ''} className="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 text-slate-500" />
                  </div>
                  <div>
                    <label className="block font-bold text-slate-500 mb-1">Email</label>
                    <input type="text" disabled value={athlete.email || ''} className="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 text-slate-500" />
                  </div>
                  <div>
                    <label className="block font-bold text-slate-500 mb-1">Sport</label>
                    <input type="text" disabled value={athlete.sport_type || ''} className="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 text-slate-500" />
                  </div>
                  <div>
                    <label className="block font-bold text-slate-500 mb-1">Training Age (years)</label>
                    <input type="number" disabled value={athlete.training_age_years || ''} className="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 text-slate-500" />
                  </div>
                  <div>
                    <label className="block font-bold text-slate-500 mb-1">Competition Level</label>
                    <input type="text" disabled value={form.competition_level || ''} className="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 text-slate-500" />
                  </div>
                  <div>
                    <label className="block font-bold text-slate-500 mb-1">Dominant Side</label>
                    <input type="text" disabled value={form.dominant_side || ''} className="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 text-slate-500" />
                  </div>
                  <div>
                    <label className="block font-bold text-slate-700 mb-1">Report Date</label>
                    <input
                      type="date"
                      value={form.session_date}
                      onChange={(e) => setForm({ ...form, session_date: e.target.value })}
                      className="w-full px-3 py-2 rounded-xl border border-slate-200 outline-none focus:border-sky-500"
                    />
                  </div>
                  <div>
                    <label className="block font-bold text-slate-700 mb-1">Injury History</label>
                    <input
                      type="text"
                      placeholder="Past injuries and surgeries"
                      value={form.injury_history || ''}
                      onChange={(e) => setForm({ ...form, injury_history: e.target.value })}
                      className="w-full px-3 py-2 rounded-xl border border-slate-200 outline-none focus:border-sky-500"
                    />
                  </div>
                </div>

                {/* Session summary (required for save) */}
                <div className="pt-4 border-t border-slate-100 space-y-3">
                  <h3 className="text-xs font-black uppercase tracking-wider text-sky-700">
                    Session summary (required for save)
                  </h3>
                  <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-5 gap-3 text-xs">
                    <div>
                      <label className="block font-bold text-slate-700 mb-1">Training type *</label>
                      <select
                        value={form.training_type}
                        onChange={(e) => setForm({ ...form, training_type: e.target.value })}
                        className="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white outline-none focus:border-sky-500"
                      >
                        <option value="">Select type</option>
                        <option value="Strength">Strength</option>
                        <option value="Power">Power</option>
                        <option value="Agility">Agility</option>
                        <option value="Speed">Speed</option>
                        <option value="Endurance">Endurance</option>
                        <option value="Recovery">Recovery</option>
                      </select>
                    </div>
                    <div>
                      <label className="block font-bold text-slate-700 mb-1">Duration (mins) *</label>
                      <input
                        type="number"
                        min={1}
                        max={360}
                        value={form.duration_mins}
                        onChange={(e) => {
                          setDurationManuallyEdited(true);
                          const mins = Number(e.target.value || 0);
                          setForm({
                            ...form,
                            duration_mins: mins,
                            session_load: mins * Number(form.session_rpe || 0)
                          });
                        }}
                        className="w-full px-3 py-2 rounded-xl border border-slate-200 outline-none focus:border-sky-500"
                      />
                    </div>
                    <div>
                      <label className="block font-bold text-slate-700 mb-1">Session RPE (1–10) *</label>
                      <input
                        type="number"
                        min={1}
                        max={10}
                        value={form.session_rpe}
                        onChange={(e) => {
                          const rpe = Number(e.target.value || 0);
                          setForm({
                            ...form,
                            session_rpe: rpe,
                            session_load: Number(form.duration_mins || 0) * rpe
                          });
                        }}
                        className="w-full px-3 py-2 rounded-xl border border-slate-200 outline-none focus:border-sky-500"
                      />
                    </div>
                    <div>
                      <label className="block font-bold text-slate-700 mb-1">Intensity</label>
                      <input
                        type="text"
                        maxLength={80}
                        placeholder="Low / Moderate / High"
                        value={form.intensity}
                        onChange={(e) => setForm({ ...form, intensity: e.target.value })}
                        className="w-full px-3 py-2 rounded-xl border border-slate-200 outline-none focus:border-sky-500"
                      />
                    </div>
                    <div>
                      <label className="block font-bold text-slate-700 mb-1">Session load (AU)</label>
                      <input
                        type="number"
                        readOnly
                        value={Number(form.duration_mins || 0) * Number(form.session_rpe || 0)}
                        className="w-full px-3 py-2 rounded-xl border border-sky-200 bg-sky-50 text-sky-900 font-black"
                      />
                    </div>
                  </div>
                </div>
              </section>

              {/* Section Visibility Checkboxes (9 exact toggles) */}
              {!isReadOnly && (
                <div className="rounded-2xl bg-slate-50 border border-slate-200 p-4 space-y-3 no-print">
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <div>
                      <h3 className="text-xs font-black uppercase tracking-wider text-slate-700">
                        Section visibility
                      </h3>
                      <p className="text-[11px] text-slate-500">
                        Select S&amp;C modules to include in this session assessment.
                      </p>
                    </div>
                    <button
                      type="button"
                      onClick={toggleAllSections}
                      className="px-3 py-1 rounded-lg bg-white border border-slate-200 hover:border-sky-400 text-[11px] font-black text-sky-700"
                    >
                      Toggle All Sections
                    </button>
                  </div>
                  <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-2 text-xs font-semibold text-slate-700">
                    {SNC_SECTION_TOGGLES.map((sec) => (
                      <label
                        key={sec.id}
                        className="flex items-center gap-2 bg-white px-2.5 py-2 rounded-xl border border-slate-200 cursor-pointer hover:border-sky-400"
                      >
                        <input
                          type="checkbox"
                          checked={isSectionVisible(sec.id)}
                          onChange={() => toggleSection(sec.id)}
                          className="rounded border-slate-300 text-sky-600"
                        />
                        <span>{sec.label}</span>
                      </label>
                    ))}
                    <label className="flex items-center gap-2 bg-white px-2.5 py-2 rounded-xl border border-slate-200 cursor-pointer hover:border-sky-400">
                      <input
                        type="checkbox"
                        checked={Boolean(form.other_enabled)}
                        onChange={(e) => setForm({ ...form, other_enabled: e.target.checked })}
                        className="rounded border-slate-300 text-sky-600"
                      />
                      <span>Other</span>
                    </label>
                  </div>
                  {form.other_enabled && (
                    <textarea
                      rows={3}
                      placeholder="Enter other assessment details..."
                      value={form.other_assessment_details || ''}
                      onChange={(e) =>
                        setForm({ ...form, other_assessment_details: e.target.value })
                      }
                      className="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs"
                    />
                  )}
                </div>
              )}

              {/* 1. #section-pdf: Upload PDF Document */}
              {isSectionVisible('section-pdf') && (
                <section id="section-pdf" className="bg-white rounded-3xl border border-slate-200 shadow-sm p-6 space-y-3 text-xs">
                  <h2 className="text-base font-black text-slate-900">Upload PDF Document</h2>
                  <div className="flex flex-wrap items-center gap-3">
                    <label className="px-4 py-2 rounded-xl bg-slate-50 border border-slate-200 hover:border-sky-400 font-bold text-slate-700 cursor-pointer flex items-center gap-1.5">
                      <Upload className="w-4 h-4 text-sky-600" /> Choose PDF
                      <input
                        type="file"
                        accept=".pdf"
                        onChange={(e) => {
                          const f = e.target.files?.[0];
                          if (f) setForm({ ...form, pdf_attachment_name: f.name });
                        }}
                        className="hidden"
                      />
                    </label>
                    <span className="text-xs font-semibold text-slate-600">
                      {form.pdf_attachment_name || 'No PDF selected'}
                    </span>
                  </div>
                </section>
              )}

              {/* 2. #section-periodization: Season Periodization */}
              {isSectionVisible('section-periodization') && (
                <section id="section-periodization" className="bg-white rounded-3xl border border-slate-200 shadow-sm p-6 space-y-4 text-xs">
                  <h2 className="text-base font-black text-slate-900 border-b border-slate-100 pb-2">
                    Season Periodization
                  </h2>
                  <div className="max-w-sm">
                    <label className="block font-bold text-slate-700 mb-1">Season Phase</label>
                    <select
                      value={form.season_phase}
                      onChange={(e) => setForm({ ...form, season_phase: e.target.value })}
                      className="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white"
                    >
                      <option value="">Select phase</option>
                      <option value="off_season">Off-Season</option>
                      <option value="on_season">On-Season</option>
                      <option value="competition">Competition</option>
                    </select>
                  </div>

                  <div className="space-y-2">
                    <div className="flex items-center justify-between">
                      <label className="font-bold text-slate-700">List of Matches</label>
                      {!isReadOnly && (
                        <button
                          type="button"
                          onClick={() =>
                            setForm({ ...form, match_dates: [...(form.match_dates || []), ''] })
                          }
                          className="px-3 py-1 rounded-lg bg-sky-50 text-sky-700 font-black flex items-center gap-1"
                        >
                          <Plus className="w-3.5 h-3.5" /> Add Match
                        </button>
                      )}
                    </div>
                    {(form.match_dates || []).length === 0 ? (
                      <p className="text-slate-400 italic">No match dates added yet.</p>
                    ) : (
                      <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-2">
                        {(form.match_dates || []).map((md, idx) => (
                          <div key={idx} className="flex items-center gap-1.5">
                            <input
                              type="date"
                              value={md}
                              onChange={(e) => {
                                const next = [...(form.match_dates || [])];
                                next[idx] = e.target.value;
                                setForm({ ...form, match_dates: next });
                              }}
                              className="flex-1 px-2.5 py-1.5 rounded-xl border border-slate-200"
                            />
                            {!isReadOnly && (
                              <button
                                type="button"
                                onClick={() =>
                                  setForm({
                                    ...form,
                                    match_dates: (form.match_dates || []).filter((_, i) => i !== idx)
                                  })
                                }
                                className="p-1.5 text-rose-500"
                              >
                                <Trash2 className="w-3.5 h-3.5" />
                              </button>
                            )}
                          </div>
                        ))}
                      </div>
                    )}
                  </div>
                </section>
              )}

              {/* 3. #section-training: Training Details */}
              {isSectionVisible('section-training') && (
                <section id="section-training" className="bg-white rounded-3xl border border-slate-200 shadow-sm p-6 space-y-5 text-xs">
                  <h2 className="text-base font-black text-slate-900 border-b border-slate-100 pb-2">
                    Training Details
                  </h2>

                  <div className="space-y-2">
                    <h4 className="font-black text-slate-700">1. Skill Training</h4>
                    <div className="grid grid-cols-2 sm:grid-cols-4 gap-3">
                      <div>
                        <label className="block font-bold text-slate-600 mb-1">Type</label>
                        <select
                          value={form.skill_training?.type || ''}
                          onChange={(e) =>
                            setForm({
                              ...form,
                              skill_training: { ...(form.skill_training || { type: '', duration_hours: '', rpe_planned: '', rpe_perceived: '' }), type: e.target.value }
                            })
                          }
                          className="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white"
                        >
                          <option value="">Select</option>
                          <option value="sports">Sports specific</option>
                        </select>
                      </div>
                      <div>
                        <label className="block font-bold text-slate-600 mb-1">Duration Hours</label>
                        <input
                          type="number"
                          step="0.01"
                          value={form.skill_training?.duration_hours ?? ''}
                          onChange={(e) => {
                            const val = e.target.value === '' ? '' : Number(e.target.value);
                            setForm({
                              ...form,
                              skill_training: { ...(form.skill_training || { type: '', duration_hours: '', rpe_planned: '', rpe_perceived: '' }), duration_hours: val }
                            });
                            syncTrainingHours(val, form.sc_training?.duration_hours ?? '');
                          }}
                          className="w-full px-3 py-2 rounded-xl border border-slate-200"
                        />
                      </div>
                      <div>
                        <label className="block font-bold text-slate-600 mb-1">RPE Planned (/10)</label>
                        <input
                          type="number"
                          min={0}
                          max={10}
                          value={form.skill_training?.rpe_planned ?? ''}
                          onChange={(e) =>
                            setForm({
                              ...form,
                              skill_training: { ...(form.skill_training || { type: '', duration_hours: '', rpe_planned: '', rpe_perceived: '' }), rpe_planned: e.target.value === '' ? '' : Number(e.target.value) }
                            })
                          }
                          className="w-full px-3 py-2 rounded-xl border border-slate-200"
                        />
                      </div>
                      <div>
                        <label className="block font-bold text-slate-600 mb-1">PRPE Perceived (/10)</label>
                        <input
                          type="number"
                          min={0}
                          max={10}
                          value={form.skill_training?.rpe_perceived ?? ''}
                          onChange={(e) =>
                            setForm({
                              ...form,
                              skill_training: { ...(form.skill_training || { type: '', duration_hours: '', rpe_planned: '', rpe_perceived: '' }), rpe_perceived: e.target.value === '' ? '' : Number(e.target.value) }
                            })
                          }
                          className="w-full px-3 py-2 rounded-xl border border-slate-200"
                        />
                      </div>
                    </div>
                  </div>

                  <div className="space-y-2">
                    <h4 className="font-black text-slate-700">2. Strength &amp; Conditioning</h4>
                    <div className="grid grid-cols-2 sm:grid-cols-4 gap-3">
                      <div>
                        <label className="block font-bold text-slate-600 mb-1">Type</label>
                        <select
                          value={form.sc_training?.type || ''}
                          onChange={(e) =>
                            setForm({
                              ...form,
                              sc_training: { ...(form.sc_training || { type: '', duration_hours: '', rpe_planned: '', rpe_perceived: '' }), type: e.target.value }
                            })
                          }
                          className="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white"
                        >
                          <option value="">Select</option>
                          <option value="strength">Strength</option>
                        </select>
                      </div>
                      <div>
                        <label className="block font-bold text-slate-600 mb-1">Duration Hours</label>
                        <input
                          type="number"
                          step="0.01"
                          value={form.sc_training?.duration_hours ?? ''}
                          onChange={(e) => {
                            const val = e.target.value === '' ? '' : Number(e.target.value);
                            setForm({
                              ...form,
                              sc_training: { ...(form.sc_training || { type: '', duration_hours: '', rpe_planned: '', rpe_perceived: '' }), duration_hours: val }
                            });
                            syncTrainingHours(form.skill_training?.duration_hours ?? '', val);
                          }}
                          className="w-full px-3 py-2 rounded-xl border border-slate-200"
                        />
                      </div>
                      <div>
                        <label className="block font-bold text-slate-600 mb-1">RPE Planned (/10)</label>
                        <input
                          type="number"
                          min={0}
                          max={10}
                          value={form.sc_training?.rpe_planned ?? ''}
                          onChange={(e) =>
                            setForm({
                              ...form,
                              sc_training: { ...(form.sc_training || { type: '', duration_hours: '', rpe_planned: '', rpe_perceived: '' }), rpe_planned: e.target.value === '' ? '' : Number(e.target.value) }
                            })
                          }
                          className="w-full px-3 py-2 rounded-xl border border-slate-200"
                        />
                      </div>
                      <div>
                        <label className="block font-bold text-slate-600 mb-1">PRPE Perceived (/10)</label>
                        <input
                          type="number"
                          min={0}
                          max={10}
                          value={form.sc_training?.rpe_perceived ?? ''}
                          onChange={(e) =>
                            setForm({
                              ...form,
                              sc_training: { ...(form.sc_training || { type: '', duration_hours: '', rpe_planned: '', rpe_perceived: '' }), rpe_perceived: e.target.value === '' ? '' : Number(e.target.value) }
                            })
                          }
                          className="w-full px-3 py-2 rounded-xl border border-slate-200"
                        />
                      </div>
                    </div>
                  </div>

                  <div className="max-w-xs">
                    <label className="block font-bold text-slate-700 mb-1">Total Duration (Hours)</label>
                    <input
                      type="text"
                      disabled
                      value={totalTrainingHours.toFixed(2)}
                      className="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 font-black text-slate-700"
                    />
                  </div>
                </section>
              )}

              {/* 4. #section-log: 8-Column Exercise Log */}
              {isSectionVisible('section-log') && (
                <section id="section-log" className="bg-white rounded-3xl border border-slate-200 shadow-sm p-6 space-y-4 text-xs">
                  <div className="flex items-center justify-between border-b border-slate-100 pb-2">
                    <h2 className="text-base font-black text-slate-900">Exercise Log</h2>
                    {!isReadOnly && (
                      <button
                        type="button"
                        onClick={() =>
                          setForm({ ...form, exercises: [...form.exercises, createEmptyExercise()] })
                        }
                        className="px-3 py-1.5 rounded-xl bg-sky-600 hover:bg-sky-700 text-white font-black flex items-center gap-1"
                      >
                        <Plus className="w-3.5 h-3.5" /> Add Exercise
                      </button>
                    )}
                  </div>
                  <div className="overflow-x-auto rounded-xl border border-slate-200">
                    <table className="min-w-full divide-y divide-slate-200 text-left">
                      <thead className="bg-slate-50">
                        <tr>
                          <th className="px-3 py-2.5 font-bold">Exercise Name</th>
                          <th className="px-3 py-2.5 font-bold w-20">Sets</th>
                          <th className="px-3 py-2.5 font-bold w-20">Reps</th>
                          <th className="px-3 py-2.5 font-bold w-28">Load</th>
                          <th className="px-3 py-2.5 font-bold w-24">Rest</th>
                          <th className="px-3 py-2.5 font-bold w-24">Time</th>
                          <th className="px-3 py-2.5 font-bold w-24">Distance</th>
                          <th className="px-3 py-2.5 font-bold w-14 text-center">Action</th>
                        </tr>
                      </thead>
                      <tbody className="divide-y divide-slate-200 bg-white">
                        {form.exercises.map((row, idx) => (
                          <tr key={idx}>
                            <td className="px-2 py-1.5">
                              <input
                                type="text"
                                placeholder="Exercise"
                                value={row.exercise}
                                onChange={(e) => {
                                  const next = [...form.exercises];
                                  next[idx] = { ...next[idx], exercise: e.target.value };
                                  setForm({ ...form, exercises: next });
                                }}
                                className="w-full px-2 py-1.5 rounded border border-slate-200"
                              />
                            </td>
                            <td className="px-2 py-1.5">
                              <input
                                type="number"
                                placeholder="0"
                                value={row.sets}
                                onChange={(e) => {
                                  const next = [...form.exercises];
                                  next[idx] = { ...next[idx], sets: e.target.value };
                                  setForm({ ...form, exercises: next });
                                }}
                                className="w-full px-2 py-1.5 rounded border border-slate-200"
                              />
                            </td>
                            <td className="px-2 py-1.5">
                              <input
                                type="text"
                                inputMode="numeric"
                                placeholder="0"
                                value={row.reps}
                                onChange={(e) => {
                                  const raw = e.target.value.replace(/\D/g, '');
                                  const clamped = raw === '' ? '' : String(Math.min(30, Number(raw)));
                                  const next = [...form.exercises];
                                  next[idx] = { ...next[idx], reps: clamped };
                                  setForm({ ...form, exercises: next });
                                }}
                                className="w-full px-2 py-1.5 rounded border border-slate-200"
                              />
                            </td>
                            <td className="px-2 py-1.5">
                              <input
                                type="text"
                                placeholder="0"
                                value={row.load_kg}
                                onChange={(e) => {
                                  const next = [...form.exercises];
                                  next[idx] = { ...next[idx], load_kg: e.target.value };
                                  setForm({ ...form, exercises: next });
                                }}
                                className="w-full px-2 py-1.5 rounded border border-slate-200"
                              />
                            </td>
                            <td className="px-2 py-1.5">
                              <input
                                type="number"
                                placeholder="0"
                                value={row.rest}
                                onChange={(e) => {
                                  const next = [...form.exercises];
                                  next[idx] = { ...next[idx], rest: e.target.value };
                                  setForm({ ...form, exercises: next });
                                }}
                                className="w-full px-2 py-1.5 rounded border border-slate-200"
                              />
                            </td>
                            <td className="px-2 py-1.5">
                              <input
                                type="text"
                                placeholder="Time"
                                value={row.time_str}
                                onChange={(e) => {
                                  const next = [...form.exercises];
                                  next[idx] = { ...next[idx], time_str: e.target.value };
                                  setForm({ ...form, exercises: next });
                                }}
                                className="w-full px-2 py-1.5 rounded border border-slate-200"
                              />
                            </td>
                            <td className="px-2 py-1.5">
                              <input
                                type="text"
                                placeholder="Distance"
                                value={row.distance_str}
                                onChange={(e) => {
                                  const next = [...form.exercises];
                                  next[idx] = { ...next[idx], distance_str: e.target.value };
                                  setForm({ ...form, exercises: next });
                                }}
                                className="w-full px-2 py-1.5 rounded border border-slate-200"
                              />
                            </td>
                            <td className="px-2 py-1.5 text-center">
                              <button
                                type="button"
                                disabled={form.exercises.length <= 1}
                                onClick={() =>
                                  setForm({
                                    ...form,
                                    exercises: form.exercises.filter((_, i) => i !== idx)
                                  })
                                }
                                className="p-1 text-rose-500 disabled:opacity-30"
                              >
                                <Trash2 className="w-4 h-4" />
                              </button>
                            </td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                </section>
              )}

              {/* 5. #section-wellness: Wellness Score + Live PieChart */}
              {isSectionVisible('section-wellness') && (
                <section id="section-wellness" className="bg-white rounded-3xl border border-slate-200 shadow-sm p-6 space-y-4 text-xs">
                  <h2 className="text-base font-black text-slate-900 border-b border-slate-100 pb-2">
                    Wellness Score
                  </h2>
                  <div className="grid grid-cols-1 md:grid-cols-2 gap-6 items-center">
                    <div className="space-y-4">
                      <div>
                        <label className="block font-bold text-slate-700 mb-1">
                          Sleep Duration (hours)
                        </label>
                        <input
                          type="number"
                          step="0.01"
                          value={form.wellness.sleep_duration}
                          onChange={(e) =>
                            setForm({
                              ...form,
                              wellness: { ...form.wellness, sleep_duration: Number(e.target.value) }
                            })
                          }
                          className="w-full px-3 py-2 rounded-xl border border-slate-200"
                        />
                      </div>
                      <div className="grid grid-cols-3 gap-3">
                        <div>
                          <label className="block font-bold text-slate-700 mb-1">
                            Sleep Quality (1–10)
                          </label>
                          <input
                            type="number"
                            min={1}
                            max={10}
                            value={form.wellness.sleep_quality}
                            onChange={(e) =>
                              setForm({
                                ...form,
                                wellness: { ...form.wellness, sleep_quality: Number(e.target.value) }
                              })
                            }
                            className="w-full px-3 py-2 rounded-xl border border-slate-200"
                          />
                        </div>
                        <div>
                          <label className="block font-bold text-slate-700 mb-1">
                            Stress (fatigue 1–10)
                          </label>
                          <input
                            type="number"
                            min={1}
                            max={10}
                            value={form.wellness.stress}
                            onChange={(e) =>
                              setForm({
                                ...form,
                                wellness: { ...form.wellness, stress: Number(e.target.value) }
                              })
                            }
                            className="w-full px-3 py-2 rounded-xl border border-slate-200"
                          />
                        </div>
                        <div>
                          <label className="block font-bold text-slate-700 mb-1">
                            Soreness (1–10)
                          </label>
                          <input
                            type="number"
                            min={1}
                            max={10}
                            value={form.wellness.soreness}
                            onChange={(e) =>
                              setForm({
                                ...form,
                                wellness: { ...form.wellness, soreness: Number(e.target.value) }
                              })
                            }
                            className="w-full px-3 py-2 rounded-xl border border-slate-200"
                          />
                        </div>
                      </div>
                    </div>

                    <div className="h-56 rounded-2xl border border-slate-200 bg-slate-50 p-3">
                      <ResponsiveContainer width="100%" height="100%">
                        <PieChart>
                          <Pie
                            data={wellnessChartData}
                            dataKey="value"
                            nameKey="name"
                            outerRadius={70}
                            label
                          >
                            {wellnessChartData.map((entry) => (
                              <Cell key={entry.name} fill={entry.color} />
                            ))}
                          </Pie>
                          <Tooltip />
                          <Legend />
                        </PieChart>
                      </ResponsiveContainer>
                    </div>
                  </div>
                </section>
              )}

              {/* 6. #section-acwr: ACWR Monitoring */}
              {isSectionVisible('section-acwr') && (
                <section id="section-acwr" className="bg-sky-50/70 rounded-3xl border border-sky-200 shadow-sm p-6 space-y-4 text-xs">
                  <div className="flex flex-wrap items-center justify-between gap-2 border-b border-sky-200 pb-2">
                    <h2 className="text-base font-black text-slate-900">ACWR Monitoring</h2>
                    {!isReadOnly && (
                      <button
                        type="button"
                        onClick={handleAutoComputeAcwrFromHistory}
                        className="px-3 py-1 rounded-xl bg-white border border-sky-300 hover:bg-sky-100 text-sky-800 font-black flex items-center gap-1"
                      >
                        <Activity className="w-3.5 h-3.5" /> Auto-fill Rolling 7d / 28d
                      </button>
                    )}
                  </div>
                  <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-4">
                    <div className="rounded-2xl bg-white p-4 border border-slate-200">
                      <label className="block text-[10px] font-black uppercase text-slate-500">
                        Daily (A.U.)
                      </label>
                      <p className="text-2xl font-black text-slate-900 mt-1">
                        {dailyAuComputed.toFixed(2)}
                      </p>
                    </div>
                    <div className="rounded-2xl bg-white p-4 border border-slate-200">
                      <label className="block text-[10px] font-black uppercase text-slate-500 mb-1">
                        Acute
                      </label>
                      <input
                        type="number"
                        step="0.01"
                        value={form.acwr_metrics?.acute ?? 0}
                        onChange={(e) =>
                          setForm({
                            ...form,
                            acwr_metrics: {
                              ...(form.acwr_metrics || { daily_au: 0, acute: 0, chronic: 0, ratio: 0 }),
                              acute: Number(e.target.value)
                            }
                          })
                        }
                        className="w-full px-2.5 py-1.5 rounded-xl border border-slate-200 text-base font-black"
                      />
                    </div>
                    <div className="rounded-2xl bg-white p-4 border border-slate-200">
                      <label className="block text-[10px] font-black uppercase text-slate-500 mb-1">
                        Chronic
                      </label>
                      <input
                        type="number"
                        step="0.01"
                        value={form.acwr_metrics?.chronic ?? 0}
                        onChange={(e) =>
                          setForm({
                            ...form,
                            acwr_metrics: {
                              ...(form.acwr_metrics || { daily_au: 0, acute: 0, chronic: 0, ratio: 0 }),
                              chronic: Number(e.target.value)
                            }
                          })
                        }
                        className="w-full px-2.5 py-1.5 rounded-xl border border-slate-200 text-base font-black"
                      />
                    </div>
                    <div className="rounded-2xl bg-sky-600 p-4 border border-sky-700 text-white">
                      <label className="block text-[10px] font-black uppercase text-sky-200">
                        Ratio
                      </label>
                      <p className="text-2xl font-black mt-1">{acwrRatioComputed.toFixed(2)}</p>
                    </div>
                  </div>
                </section>
              )}

              {/* 7. #section-screening: Complete 21-field Injury Risk Screening */}
              {isSectionVisible('section-screening') && (
                <section id="section-screening" className="bg-white rounded-3xl border border-slate-200 shadow-sm p-6 space-y-5 text-xs">
                  <h2 className="text-base font-black text-slate-900 border-b border-slate-100 pb-2">
                    Injury Risk Screening
                  </h2>

                  <div>
                    <label className="block text-[11px] font-black uppercase text-slate-500 mb-1">
                      Scapular Dyskinesia Test
                    </label>
                    <input
                      type="text"
                      placeholder="Enter result"
                      value={form.screening_full?.scapular || ''}
                      onChange={(e) =>
                        setForm({
                          ...form,
                          screening_full: {
                            ...(form.screening_full || createEmptyScreeningFull()),
                            scapular: e.target.value
                          }
                        })
                      }
                      className="w-full px-3 py-2 rounded-xl border border-slate-200"
                    />
                  </div>

                  {/* Upper Screening Table */}
                  <div className="overflow-x-auto rounded-xl border border-slate-200">
                    <table className="min-w-full divide-y divide-slate-200">
                      <thead className="bg-slate-50">
                        <tr>
                          <th className="px-4 py-2.5 text-left font-bold w-1/3">Fields</th>
                          <th className="px-4 py-2.5 text-left font-bold w-1/3">Right</th>
                          <th className="px-4 py-2.5 text-left font-bold w-1/3">Left</th>
                        </tr>
                      </thead>
                      <tbody className="divide-y divide-slate-200 bg-white">
                        {(
                          [
                            { label: 'Upper Limb Flexibility', r: 'ub_flex_r', l: 'ub_flex_l' },
                            { label: 'Shoulder Internal Rotation', r: 'sh_ir_r', l: 'sh_ir_l' },
                            { label: 'Shoulder External Rotation', r: 'sh_er_r', l: 'sh_er_l' }
                          ] as const
                        ).map((row) => (
                          <tr key={row.label}>
                            <td className="px-4 py-2 font-semibold text-slate-700">{row.label}</td>
                            <td className="px-3 py-1.5">
                              <input
                                type="text"
                                value={form.screening_full?.[row.r] || ''}
                                onChange={(e) =>
                                  setForm({
                                    ...form,
                                    screening_full: {
                                      ...(form.screening_full || createEmptyScreeningFull()),
                                      [row.r]: e.target.value
                                    }
                                  })
                                }
                                className="w-full px-2 py-1 rounded border border-slate-200"
                              />
                            </td>
                            <td className="px-3 py-1.5">
                              <input
                                type="text"
                                value={form.screening_full?.[row.l] || ''}
                                onChange={(e) =>
                                  setForm({
                                    ...form,
                                    screening_full: {
                                      ...(form.screening_full || createEmptyScreeningFull()),
                                      [row.l]: e.target.value
                                    }
                                  })
                                }
                                className="w-full px-2 py-1 rounded border border-slate-200"
                              />
                            </td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>

                  <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                      <label className="block text-[11px] font-black uppercase text-slate-500 mb-1">
                        Thoracic Rotation
                      </label>
                      <input
                        type="text"
                        placeholder="Enter result"
                        value={form.screening_full?.thor_rot || ''}
                        onChange={(e) =>
                          setForm({
                            ...form,
                            screening_full: {
                              ...(form.screening_full || createEmptyScreeningFull()),
                              thor_rot: e.target.value
                            }
                          })
                        }
                        className="w-full px-3 py-2 rounded-xl border border-slate-200"
                      />
                    </div>
                    <div>
                      <label className="block text-[11px] font-black uppercase text-slate-500 mb-1">
                        Sit And Reach Test
                      </label>
                      <input
                        type="text"
                        placeholder="Enter result"
                        value={form.screening_full?.sit_reach || ''}
                        onChange={(e) =>
                          setForm({
                            ...form,
                            screening_full: {
                              ...(form.screening_full || createEmptyScreeningFull()),
                              sit_reach: e.target.value
                            }
                          })
                        }
                        className="w-full px-3 py-2 rounded-xl border border-slate-200"
                      />
                    </div>
                  </div>

                  {/* Lower Body Screening Table (8 rows) */}
                  <div className="overflow-x-auto rounded-xl border border-slate-200">
                    <table className="min-w-full divide-y divide-slate-200">
                      <thead className="bg-slate-50">
                        <tr>
                          <th className="px-4 py-2.5 text-left font-bold w-1/3">Fields</th>
                          <th className="px-4 py-2.5 text-left font-bold w-1/3">Right</th>
                          <th className="px-4 py-2.5 text-left font-bold w-1/3">Left</th>
                        </tr>
                      </thead>
                      <tbody className="divide-y divide-slate-200 bg-white">
                        {(
                          [
                            { label: 'Single Leg Squat', r: 'sls_r', l: 'sls_l' },
                            { label: 'Weight Bearing Lunge Test', r: 'wblt_r', l: 'wblt_l' },
                            { label: 'Hamstrings Flexibility', r: 'ham_r', l: 'ham_l' },
                            { label: 'Quadriceps Flexibility', r: 'quad_r', l: 'quad_l' },
                            { label: 'Hip External Rotation', r: 'hip_er_r', l: 'hip_er_l' },
                            { label: 'Hip Internal Rotation', r: 'hip_ir_r', l: 'hip_ir_l' },
                            { label: 'Hip Extension', r: 'hip_ext_r', l: 'hip_ext_l' },
                            { label: 'Active SLR', r: 'slr_r', l: 'slr_l' }
                          ] as const
                        ).map((row) => (
                          <tr key={row.label}>
                            <td className="px-4 py-2 font-semibold text-slate-700">{row.label}</td>
                            <td className="px-3 py-1.5">
                              <input
                                type="text"
                                value={form.screening_full?.[row.r] || ''}
                                onChange={(e) =>
                                  setForm({
                                    ...form,
                                    screening_full: {
                                      ...(form.screening_full || createEmptyScreeningFull()),
                                      [row.r]: e.target.value
                                    }
                                  })
                                }
                                className="w-full px-2 py-1 rounded border border-slate-200"
                              />
                            </td>
                            <td className="px-3 py-1.5">
                              <input
                                type="text"
                                value={form.screening_full?.[row.l] || ''}
                                onChange={(e) =>
                                  setForm({
                                    ...form,
                                    screening_full: {
                                      ...(form.screening_full || createEmptyScreeningFull()),
                                      [row.l]: e.target.value
                                    }
                                  })
                                }
                                className="w-full px-2 py-1 rounded border border-slate-200"
                              />
                            </td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>

                  <div>
                    <label className="block text-[11px] font-black uppercase text-slate-500 mb-1">
                      Prone Plank
                    </label>
                    <input
                      type="text"
                      placeholder="Enter result"
                      value={form.screening_full?.prone_plank || ''}
                      onChange={(e) =>
                        setForm({
                          ...form,
                          screening_full: {
                            ...(form.screening_full || createEmptyScreeningFull()),
                            prone_plank: e.target.value
                          }
                        })
                      }
                      className="w-full px-3 py-2 rounded-xl border border-slate-200"
                    />
                  </div>

                  {/* Stability Screening Table */}
                  <div className="overflow-x-auto rounded-xl border border-slate-200">
                    <table className="min-w-full divide-y divide-slate-200">
                      <thead className="bg-slate-50">
                        <tr>
                          <th className="px-4 py-2.5 text-left font-bold w-1/3">Fields</th>
                          <th className="px-4 py-2.5 text-left font-bold w-1/3">Right</th>
                          <th className="px-4 py-2.5 text-left font-bold w-1/3">Left</th>
                        </tr>
                      </thead>
                      <tbody className="divide-y divide-slate-200 bg-white">
                        {(
                          [
                            { label: 'Side Plank', r: 'side_plank_r', l: 'side_plank_l' },
                            { label: 'Stork Standing Balance Test', r: 'stork_r', l: 'stork_l' }
                          ] as const
                        ).map((row) => (
                          <tr key={row.label}>
                            <td className="px-4 py-2 font-semibold text-slate-700">{row.label}</td>
                            <td className="px-3 py-1.5">
                              <input
                                type="text"
                                value={form.screening_full?.[row.r] || ''}
                                onChange={(e) =>
                                  setForm({
                                    ...form,
                                    screening_full: {
                                      ...(form.screening_full || createEmptyScreeningFull()),
                                      [row.r]: e.target.value
                                    }
                                  })
                                }
                                className="w-full px-2 py-1 rounded border border-slate-200"
                              />
                            </td>
                            <td className="px-3 py-1.5">
                              <input
                                type="text"
                                value={form.screening_full?.[row.l] || ''}
                                onChange={(e) =>
                                  setForm({
                                    ...form,
                                    screening_full: {
                                      ...(form.screening_full || createEmptyScreeningFull()),
                                      [row.l]: e.target.value
                                    }
                                  })
                                }
                                className="w-full px-2 py-1 rounded border border-slate-200"
                              />
                            </td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>

                  <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                      <label className="block text-[11px] font-black uppercase text-slate-500 mb-1">
                        Deep Squat
                      </label>
                      <input
                        type="text"
                        placeholder="Enter result"
                        value={form.screening_full?.deep_squat || ''}
                        onChange={(e) =>
                          setForm({
                            ...form,
                            screening_full: {
                              ...(form.screening_full || createEmptyScreeningFull()),
                              deep_squat: e.target.value
                            }
                          })
                        }
                        className="w-full px-3 py-2 rounded-xl border border-slate-200"
                      />
                    </div>
                    <div>
                      <label className="block text-[11px] font-black uppercase text-slate-500 mb-1">
                        Pushup
                      </label>
                      <input
                        type="text"
                        placeholder="Enter result"
                        value={form.screening_full?.pushup || ''}
                        onChange={(e) =>
                          setForm({
                            ...form,
                            screening_full: {
                              ...(form.screening_full || createEmptyScreeningFull()),
                              pushup: e.target.value
                            }
                          })
                        }
                        className="w-full px-3 py-2 rounded-xl border border-slate-200"
                      />
                    </div>
                    <div>
                      <label className="block text-[11px] font-black uppercase text-slate-500 mb-1">
                        FMS Score
                      </label>
                      <input
                        type="text"
                        placeholder="Enter result"
                        value={form.screening_full?.fms_score || ''}
                        onChange={(e) =>
                          setForm({
                            ...form,
                            screening_full: {
                              ...(form.screening_full || createEmptyScreeningFull()),
                              fms_score: e.target.value
                            }
                          })
                        }
                        className="w-full px-3 py-2 rounded-xl border border-slate-200"
                      />
                    </div>
                  </div>

                  <div>
                    <label className="block text-[11px] font-black uppercase text-slate-500 mb-1">
                      Summary
                    </label>
                    <textarea
                      rows={4}
                      placeholder="Overall assessment summary..."
                      value={form.screening_full?.summary || ''}
                      onChange={(e) =>
                        setForm({
                          ...form,
                          screening_full: {
                            ...(form.screening_full || createEmptyScreeningFull()),
                            summary: e.target.value
                          }
                        })
                      }
                      className="w-full px-3 py-2 rounded-xl border border-slate-200"
                    />
                  </div>
                </section>
              )}

              {/* 8. #section-coach-notes: Coach Notes */}
              {isSectionVisible('section-coach-notes') && (
                <section id="section-coach-notes" className="bg-white rounded-3xl border border-slate-200 shadow-sm p-6 space-y-2 text-xs">
                  <h2 className="text-base font-black text-slate-900">Coach Notes</h2>
                  <textarea
                    rows={4}
                    placeholder="Observations, technique, tweaks..."
                    value={form.coach_notes}
                    onChange={(e) => setForm({ ...form, coach_notes: e.target.value })}
                    className="w-full px-3 py-2 rounded-xl border border-slate-200"
                  />
                </section>
              )}

              {/* 9. #section-snc-signature: Specialist Signature */}
              <section id="section-snc-signature" className="bg-white rounded-3xl border-t-2 border-sky-200 border border-slate-200 shadow-sm p-6 space-y-3 text-xs">
                <h2 className="text-base font-black text-slate-900">Specialist Signature</h2>
                <div className="max-w-md">
                  <label className="block font-bold text-slate-600 mb-1">Specialist Name</label>
                  <input
                    type="text"
                    value={form.signature_name}
                    onChange={(e) => setForm({ ...form, signature_name: e.target.value })}
                    className="w-full px-3 py-2 rounded-xl border border-slate-200 font-semibold"
                  />
                </div>
              </section>
            </fieldset>

            {/* Bottom Action Bar matching snc_session_report.php */}
            {!isReadOnly && (
              <div className="bg-white rounded-2xl border border-slate-200 p-4 flex flex-wrap items-center justify-end gap-3 shadow-sm">
                {isReportViewMode && form.id ? (
                  <button
                    type="button"
                    disabled={saving}
                    onClick={() => handleSave(true, true)}
                    className="px-5 py-2.5 rounded-xl bg-[#005af5] hover:bg-blue-700 text-white text-xs font-black"
                  >
                    Save Report
                  </button>
                ) : (
                  <>
                    <button
                      type="button"
                      disabled={saving}
                      onClick={() => handleSave(false, false)}
                      className="px-5 py-2.5 rounded-xl bg-[#005af5] hover:bg-blue-700 text-white text-xs font-black"
                    >
                      Save Session Report
                    </button>
                    <button
                      type="button"
                      disabled={saving}
                      onClick={() => handleSave(true, false)}
                      className="px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-black flex items-center gap-1.5"
                    >
                      <CheckCircle2 className="w-4 h-4" /> Complete Treatment and Generate Report
                    </button>
                  </>
                )}
              </div>
            )}
          </div>
        </div>
      )}

      {/* Consolidated Longitudinal Report Modal (#modalSncFullReport, 12 rows/page + 3 KPIs) */}
      {fullReportModalOpen && (
        <div className="fixed inset-0 z-50 bg-slate-900/75 backdrop-blur-sm overflow-y-auto p-4">
          <div className="max-w-5xl mx-auto bg-white rounded-3xl border border-slate-200 shadow-2xl p-6 sm:p-8 space-y-6">
            <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-4">
              <div>
                <p className="text-[10px] font-black uppercase tracking-widest text-sky-600">
                  Legacy #modalSncFullReport · Centre for Sports Science
                </p>
                <h3 className="text-xl font-black text-slate-900">
                  Strength &amp; Conditioning Longitudinal Report — {athlete.full_name}
                </h3>
              </div>
              <div className="flex items-center gap-2 no-print">
                <button
                  type="button"
                  onClick={() => window.print()}
                  className="px-4 py-2 rounded-xl bg-[#005af5] text-white text-xs font-black flex items-center gap-1.5"
                >
                  <Printer className="w-3.5 h-3.5" /> Print Longitudinal Table
                </button>
                <button
                  type="button"
                  onClick={() => setFullReportModalOpen(false)}
                  className="px-3.5 py-2 rounded-xl bg-slate-100 text-slate-700 text-xs font-black"
                >
                  Close
                </button>
              </div>
            </div>

            {/* 3 KPI Cards on Page 1 */}
            <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
              <div className="p-4 rounded-2xl bg-slate-50 border border-slate-200">
                <p className="text-[11px] font-black uppercase text-slate-500">Latest Acute Load</p>
                <p className="text-2xl font-black text-slate-900 mt-1">
                  {latestEntry?.acute_load ?? 0}
                </p>
              </div>
              <div className="p-4 rounded-2xl bg-slate-50 border border-slate-200">
                <p className="text-[11px] font-black uppercase text-slate-500">Latest Chronic Load</p>
                <p className="text-2xl font-black text-slate-900 mt-1">
                  {latestEntry?.chronic_load ?? 0}
                </p>
              </div>
              <div
                className={`p-4 rounded-2xl border ${
                  (latestEntry?.acwr ?? 0) > 1.3
                    ? 'bg-rose-50 border-rose-200 text-rose-900'
                    : 'bg-emerald-50 border-emerald-200 text-emerald-900'
                }`}
              >
                <p className="text-[11px] font-black uppercase opacity-75">Final ACWR Ratio</p>
                <p className="text-2xl font-black mt-1">{latestEntry?.acwr ?? 0}</p>
              </div>
            </div>

            {/* Paginated 12 rows/page Table */}
            <div className="overflow-x-auto rounded-2xl border border-slate-200">
              <table className="min-w-full divide-y divide-slate-200 text-xs text-left">
                <thead className="bg-slate-50">
                  <tr>
                    <th className="px-3 py-2.5 font-black">Date</th>
                    <th className="px-3 py-2.5 font-black">Type</th>
                    <th className="px-3 py-2.5 font-black">Load</th>
                    <th className="px-3 py-2.5 font-black">Duration</th>
                    <th className="px-3 py-2.5 font-black">RPE</th>
                    <th className="px-3 py-2.5 font-black">Acute</th>
                    <th className="px-3 py-2.5 font-black">Chronic</th>
                    <th className="px-3 py-2.5 font-black">ACWR</th>
                    <th className="px-3 py-2.5 font-black">Performance Highlight</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-200 bg-white">
                  {fullReportRows.map((r, i) => (
                    <tr key={r.id || i}>
                      <td className="px-3 py-2 font-semibold">{r.date}</td>
                      <td className="px-3 py-2">{r.training_type}</td>
                      <td className="px-3 py-2 font-bold">{r.session_load}</td>
                      <td className="px-3 py-2">{r.duration_mins}m</td>
                      <td className="px-3 py-2">{r.session_rpe}/10</td>
                      <td className="px-3 py-2">{r.acute_load}</td>
                      <td className="px-3 py-2">{r.chronic_load}</td>
                      <td className="px-3 py-2 font-black">{r.acwr}</td>
                      <td className="px-3 py-2 text-slate-600">{r.perfHighlight}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>

            {fullReportTotalPages > 1 && (
              <div className="flex items-center justify-between text-xs no-print">
                <span className="text-slate-500 font-semibold">
                  Page {fullReportPage} of {fullReportTotalPages}
                </span>
                <div className="flex gap-2">
                  <button
                    type="button"
                    disabled={fullReportPage <= 1}
                    onClick={() => setFullReportPage((p) => p - 1)}
                    className="px-3 py-1 rounded-lg bg-slate-100 disabled:opacity-40 font-bold"
                  >
                    Prev
                  </button>
                  <button
                    type="button"
                    disabled={fullReportPage >= fullReportTotalPages}
                    onClick={() => setFullReportPage((p) => p + 1)}
                    className="px-3 py-1 rounded-lg bg-slate-100 disabled:opacity-40 font-bold"
                  >
                    Next
                  </button>
                </div>
              </div>
            )}
          </div>
        </div>
      )}

      {/* Request IT Edit Access Modal */}
      {unlockModalOpen && (
        <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl border border-slate-200 max-w-md w-full p-6 space-y-4 shadow-2xl">
            <h3 className="text-base font-black text-slate-900">Request S&amp;C Edit Access</h3>
            <textarea
              rows={3}
              value={unlockReason}
              onChange={(e) => setUnlockReason(e.target.value)}
              placeholder="Explain why this finalized S&C report needs unlocking..."
              className="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs"
            />
            <div className="flex justify-end gap-2">
              <button
                type="button"
                onClick={() => setUnlockModalOpen(false)}
                className="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 text-xs font-bold"
              >
                Cancel
              </button>
              <button
                type="button"
                onClick={async () => {
                  const res = await submitReportEditRequest({
                    context_type: 'snc_report',
                    context_id: form.id || 0,
                    requester_staff_id: specialistId,
                    requester_name: specialistName,
                    subject: 'S&C Report Edit Access Request',
                    description: unlockReason || 'Requested S&C report amendment'
                  });
                  if (res.record) setEditRequests((prev) => [res.record!, ...prev]);
                  setUnlockModalOpen(false);
                  onNotify?.('Edit access ticket sent to IT Administrator.', 'info');
                }}
                className="px-4 py-2 rounded-xl bg-[#005af5] text-white text-xs font-black"
              >
                Submit Request
              </button>
            </div>
          </div>
        </div>
      )}

      {/* Single A4 S&C Report Print Preview */}
      <SncPrintView
        open={printOpen}
        onClose={() => setPrintOpen(false)}
        athlete={athlete}
        report={buildPayloadForSave(form.is_completed, false)}
      />
    </div>
  );
};
