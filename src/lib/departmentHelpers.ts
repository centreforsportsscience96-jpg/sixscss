import { deleteSyncedRecord, ensureSyncKeys, isSyncedCollection, queueRecordUpserts } from './recordSync';
import {
  CrossDeptHistoryItem,
  Department,
  DepartmentKind,
  SncReportPayload
} from '../types';
import { DEMO_DEPARTMENTS, isSupabaseConfigured, supabase } from './supabase';

export const DEPARTMENT_KIND_LABELS: Record<DepartmentKind, string> = {
  physio: 'Physiotherapy',
  snc: 'Strength & Conditioning',
  biomech: 'Biomechanics',
  psych: 'Psychology',
  nutrition: 'Nutrition'
};

export const DEPARTMENT_KIND_BADGES: Record<
  DepartmentKind,
  { bg: string; text: string; border: string; accent: string }
> = {
  physio: {
    bg: 'bg-blue-50',
    text: 'text-blue-700',
    border: 'border-blue-200',
    accent: '#2563eb'
  },
  snc: {
    bg: 'bg-indigo-50',
    text: 'text-indigo-700',
    border: 'border-indigo-200',
    accent: '#4f46e5'
  },
  biomech: {
    bg: 'bg-cyan-50',
    text: 'text-cyan-700',
    border: 'border-cyan-200',
    accent: '#0891b2'
  },
  psych: {
    bg: 'bg-violet-50',
    text: 'text-violet-700',
    border: 'border-violet-200',
    accent: '#7c3aed'
  },
  nutrition: {
    bg: 'bg-emerald-50',
    text: 'text-emerald-700',
    border: 'border-emerald-200',
    accent: '#059669'
  }
};

/**
 * Match legacy PHP `dept_session_kind_matches_name()` logic strictly.
 */
export function deptSessionKindMatchesName(
  kind: DepartmentKind,
  deptName?: string | null
): boolean {
  const n = (deptName || '').trim().toLowerCase();
  if (!n) return false;
  switch (kind) {
    case 'physio':
      return n.includes('physio');
    case 'snc':
      return (
        (n.includes('strength') && n.includes('conditioning')) ||
        n.includes('s&c') ||
        n.includes('s & c') ||
        n.includes('snc') ||
        n === 's and c'
      );
    case 'biomech':
      return n.includes('biomech');
    case 'psych':
      return n.includes('psych');
    case 'nutrition':
      return n.includes('nutri');
    default:
      return false;
  }
}

export function resolveDepartmentKindFromName(
  deptName?: string | null
): DepartmentKind | 'other' {
  const kinds: DepartmentKind[] = ['physio', 'snc', 'biomech', 'psych', 'nutrition'];
  for (const k of kinds) {
    if (deptSessionKindMatchesName(k, deptName)) return k;
  }
  return 'other';
}

/**
 * Legacy PHP `dept_session_default_duration_minutes()` defaults:
 * S&C = 60, Biomech = 60, Psych = 45, Nutrition = 45, Physio / default = 30.
 */
export function deptSessionDefaultDurationMinutes(
  deptNameOrKind?: string | null
): number {
  const raw = (deptNameOrKind || '').trim().toLowerCase();
  if (!raw) return 30;
  if (raw === 'snc' || deptSessionKindMatchesName('snc', raw)) return 60;
  if (raw === 'biomech' || deptSessionKindMatchesName('biomech', raw)) return 60;
  if (raw === 'psych' || deptSessionKindMatchesName('psych', raw)) return 45;
  if (raw === 'nutrition' || deptSessionKindMatchesName('nutrition', raw)) return 45;
  return 30;
}

export function resolveDepartmentByIdOrName(
  departments: Department[],
  idOrName?: number | string | null
): Department {
  const list = departments.length > 0 ? departments : DEMO_DEPARTMENTS;
  if (typeof idOrName === 'number') {
    const byId = list.find((d) => d.id === idOrName);
    if (byId) return byId;
  }
  if (typeof idOrName === 'string' && idOrName.trim()) {
    const q = idOrName.trim().toLowerCase();
    const byName = list.find(
      (d) => d.name.toLowerCase() === q || d.code.toLowerCase() === q || d.name.toLowerCase().includes(q)
    );
    if (byName) return byName;
  }
  return list[0];
}

/**
 * Categorize FPI-6 total score matching legacy `biomech_fpi6_category()`.
 */
export function categorizeFpi6Score(value: number): string {
  if (!Number.isFinite(value)) return 'Outside FPI-6 range';
  if (value >= 0 && value <= 5) return 'Neutral';
  if (value >= 6 && value <= 9) return 'Slightly Pronated';
  if (value >= 10 && value <= 12) return 'Increased Pronation';
  if (value >= -4 && value <= -1) return 'Slight Supination';
  if (value >= -12 && value <= -5) return 'Increased Supination';
  return 'Outside FPI-6 range';
}

/**
 * Calculate ACWR (7-day acute average / 28-day chronic average) matching legacy `ajax_get_snc_analytics.php`.
 */
export function calculateAcwrMetrics(
  reports: Pick<SncReportPayload, 'session_date' | 'session_load' | 'duration_mins' | 'session_rpe'>[],
  referenceDateStr?: string
): {
  acuteLoadAvg: number;
  chronicLoadAvg: number;
  acwrRatio: number;
  zone: 'Optimal' | 'Undertraining' | 'Caution' | 'High Risk';
} {
  if (reports.length === 0) {
    return { acuteLoadAvg: 0, chronicLoadAvg: 0, acwrRatio: 0, zone: 'Undertraining' };
  }

  const refDate = referenceDateStr ? new Date(referenceDateStr) : new Date();
  const refMs = refDate.getTime();
  const dayMs = 24 * 60 * 60 * 1000;

  let acuteSum = 0;
  let chronicSum = 0;

  for (const r of reports) {
    const load = Number(r.session_load || (r.duration_mins || 60) * (r.session_rpe || 0));
    const dt = new Date(r.session_date);
    if (Number.isNaN(dt.getTime())) continue;
    const diffDays = (refMs - dt.getTime()) / dayMs;
    if (diffDays >= -1 && diffDays <= 7) {
      acuteSum += load;
    }
    if (diffDays >= -1 && diffDays <= 28) {
      chronicSum += load;
    }
  }

  const acuteAvg = Math.round(acuteSum / 7);
  const chronicAvg = Math.round(chronicSum / 28);
  const ratio = chronicAvg > 0 ? Number((acuteAvg / chronicAvg).toFixed(2)) : 0;

  let zone: 'Optimal' | 'Undertraining' | 'Caution' | 'High Risk' = 'Optimal';
  if (ratio > 1.5) zone = 'High Risk';
  else if (ratio > 1.3) zone = 'Caution';
  else if (ratio > 0 && ratio < 0.8) zone = 'Undertraining';

  return {
    acuteLoadAvg: acuteAvg,
    chronicLoadAvg: chronicAvg,
    acwrRatio: ratio,
    zone
  };
}

/**
 * Calculate Nutrition HEI (0-100) from Youth Athlete Assessment payload & BMI,
 * mirroring `nutrition_print_preview.php`.
 */
export function calculateNutritionHeiScore(payload: Record<string, any>): {
  score: number;
  title: string;
  colorClass: string;
  description: string;
} {
  const explicitRaw = payload.hei_score;
  let score: number;
  if (explicitRaw !== undefined && explicitRaw !== null && String(explicitRaw).trim() !== '' && !Number.isNaN(Number(explicitRaw))) {
    score = Math.round(Number(explicitRaw));
  } else {
    let computed = 68;
    const diary = String(payload.food_diary_notes || '').toLowerCase();
    const hydration = String(payload.hydration_habits || '').toLowerCase();
    const mealPattern = String(payload.meal_pattern || '').toLowerCase();
    const iron = String(payload.iron_status || '').toLowerCase();
    if (diary.includes('fruit') || diary.includes('veg') || diary.includes('balanced')) computed += 8;
    if (hydration.includes('2') || hydration.includes('3') || hydration.includes('electrolyte')) computed += 6;
    if (mealPattern.includes('regular') || mealPattern.includes('pre-training') || mealPattern.includes('5')) computed += 6;
    if (iron.includes('deficit') || iron.includes('low') || diary.includes('skip')) computed -= 10;
    score = computed;
  }

  score = Math.max(0, Math.min(100, score));

  if (score > 80) {
    return {
      score,
      title: 'Good',
      colorClass: 'text-lime-700',
      description:
        'Dietary pattern aligns closely with optimal youth athletic fuelling guidelines, providing steady energy and essential micronutrients.'
    };
  }
  if (score > 50) {
    return {
      score,
      title: 'Needs Improvement',
      colorClass: 'text-amber-700',
      description:
        'Small targeted improvements in meal timing, complex carbohydrates, and micronutrient diversity will meaningfully improve your HEI score.'
    };
  }
  return {
    score,
    title: 'Poor',
    colorClass: 'text-rose-700',
    description:
      'Significant nutritional gaps identified. Targeted adjustments in energy availability, protein timing, and micronutrient intake are recommended.'
  };
}

/**
 * Local storage persistence helper for specialist clinical records so everything works
 * seamlessly offline / demo mode AND syncs cleanly with Supabase when live.
 */
const memoryFallbackStore = new Map<string, string>();

export function readLocalRecords<T>(storageKey: string, fallback: T[] = []): T[] {
  try {
    const raw = typeof localStorage !== 'undefined'
      ? localStorage.getItem(storageKey)
      : memoryFallbackStore.get(storageKey);
    if (!raw) return fallback;
    const parsed = JSON.parse(raw);
    return Array.isArray(parsed) ? parsed : fallback;
  } catch {
    return fallback;
  }
}

export function writeLocalRecords<T>(storageKey: string, records: T[]): void {
  // Collections backed by Supabase tables are written through (see recordSync.ts).
  const synced = isSyncedCollection(storageKey);
  const prepared = synced ? ensureSyncKeys(records) : records;
  const previous = synced ? readLocalRecords<T>(storageKey, []) : [];
  try {
    const json = JSON.stringify(prepared);
    if (typeof localStorage !== 'undefined') {
      localStorage.setItem(storageKey, json);
    } else {
      memoryFallbackStore.set(storageKey, json);
    }
  } catch {
    // Ignore quota errors in constrained environments
  }
  if (synced) queueRecordUpserts(storageKey, previous, prepared);
}

/** Remove one record locally and from its Supabase table (explicit, never inferred). */
export function deleteLocalRecord<T extends { id?: number | string }>(storageKey: string, id: number | string): T[] {
  const existing = readLocalRecords<T>(storageKey, []);
  const target = existing.find((r) => String(r.id) === String(id));
  const remaining = existing.filter((r) => String(r.id) !== String(id));
  writeLocalRecords(storageKey, remaining);
  if (target) void deleteSyncedRecord(storageKey, target);
  return remaining;
}

export function upsertLocalRecord<T extends { id?: number }>(storageKey: string, record: T): T[] {
  const existing = readLocalRecords<T>(storageKey, []);
  const id = record.id;
  const idx = id ? existing.findIndex((r) => Number(r.id) === Number(id)) : -1;
  const next = idx >= 0 ? existing.map((r, i) => (i === idx ? record : r)) : [record, ...existing];
  writeLocalRecords(storageKey, next);
  return next;
}

export const STORAGE_KEYS = {
  PHYSIO_CASES: 'sixs_physio_cases_v1',
  PHYSIO_REPORTS: 'sixs_physio_reports_v1',
  SNC_REPORTS: 'sixs_snc_reports_v1',
  BIOMECH_CASES: 'sixs_biomech_cases_v1',
  BIOMECH_METRICS: 'sixs_biomech_metrics_v1',
  BIOMECH_ANALYSIS: 'sixs_biomech_analysis_v1',
  BIOMECH_REPORTS: 'sixs_biomech_reports_v1',
  BIOMECH_BENCHMARKS: 'sixs_biomech_benchmarks_v1',
  BIOMECH_FLAGS: 'sixs_biomech_flags_v1',
  PSYCH_REPORTS: 'sixs_psych_reports_v1',
  NUTRITION_REPORTS: 'sixs_nutrition_reports_v1',
  NUTRITION_RECALLS: 'sixs_nutrition_recalls_v1',
  COUNSELLING_NOTES: 'sixs_counselling_notes_v1',
  APPT_REQUESTS: 'sixs_appointment_requests_v1',
  SESSION_EXTENSIONS: 'sixs_session_extensions_v1',
  RESCHEDULE_QUEUE: 'sixs_reschedule_queue_v1',
  SCHEDULER_ACTIVITIES: 'sixs_scheduler_activities_v1',
  REPORT_EDIT_REQUESTS: 'sixs_report_edit_requests_v1',
  SPECIALIST_DEPARTMENTS: 'sixs_specialist_departments_v1',
  PROGRAMMES: 'sixs_programmes_v1',
  ASSESSMENT_REPORTS: 'sixs_assessment_reports_v1',
  REPORT_ACCESS_GRANTS: 'sixs_report_access_grants_v1',
  APPOINTMENT_REASSIGNMENTS: 'sixs_appointment_reassignments_v1',
  AUDIT_LOGS: 'sixs_audit_logs_v1',
  SYSTEM_NOTIFICATIONS: 'sixs_system_notifications_v1',
  REGISTRATIONS: 'sixs_registrations_v1'
} as const;

/**
 * Cross-department athlete report history matching legacy `dept_session_cross_department_report_history()`.
 */
export async function fetchCrossDepartmentHistory(
  athleteId: number,
  excludeKind?: DepartmentKind
): Promise<CrossDeptHistoryItem[]> {
  if (!athleteId) return [];
  const items: CrossDeptHistoryItem[] = [];

  const loadTableOrLocal = async <T = any>(
    table: string,
    localKey: string,
    filterFn: (row: any) => boolean
  ): Promise<T[]> => {
    const localRows = readLocalRecords<any>(localKey, []).filter(filterFn);
    if (!isSupabaseConfigured) return localRows;
    try {
      const { data, error } = await supabase.from(table).select('*');
      if (!error && Array.isArray(data)) {
        const remote = data.filter(filterFn);
        return remote.length > 0 ? remote : localRows;
      }
    } catch {
      // Fallback to local records
    }
    return localRows;
  };

  if (excludeKind !== 'physio') {
    const physioRows = await loadTableOrLocal<any>(
      'physio_session_reports',
      STORAGE_KEYS.PHYSIO_REPORTS,
      (r) => Number(r.athlete_id) === athleteId || Number(r.case_id) > 0
    );
    physioRows
      .filter((r) => !r.athlete_id || Number(r.athlete_id) === athleteId)
      .slice(0, 6)
      .forEach((r) => {
        items.push({
          id: Number(r.id || Date.now()),
          kind: 'physio',
          departmentLabel: 'Physiotherapy',
          title: `Phase ${r.phase_step || 1} — ${r.provisional_diagnosis || 'Clinical SOAP'}`,
          summary: r.treatment_plan || r.pain_location || `VAS: ${r.vas_score ?? '-'} / 10`,
          specialistName: r.specialist_name || 'Physiotherapist',
          createdAt: r.report_date || r.created_at || ''
        });
      });
  }

  if (excludeKind !== 'snc') {
    const sncRows = await loadTableOrLocal<any>(
      'snc_session_reports',
      STORAGE_KEYS.SNC_REPORTS,
      (r) => Number(r.athlete_id) === athleteId
    );
    sncRows.slice(0, 6).forEach((r) => {
      items.push({
        id: Number(r.id || Date.now()),
        kind: 'snc',
        departmentLabel: 'Strength & Conditioning',
        title: `${r.training_type || r.session_focus || 'S&C Session'} (Load: ${r.session_load || 0})`,
        summary: r.coach_notes || r.recovery_notes || `RPE ${r.session_rpe || r.rpe_score || '-'} / 10`,
        specialistName: r.specialist_name || 'S&C Coach',
        createdAt: r.session_date || r.created_at || ''
      });
    });
  }

  if (excludeKind !== 'biomech') {
    const bioCases = await loadTableOrLocal<any>(
      'biomech_cases',
      STORAGE_KEYS.BIOMECH_CASES,
      (r) => Number(r.athlete_id) === athleteId
    );
    bioCases.slice(0, 6).forEach((c) => {
      items.push({
        id: Number(c.id || Date.now()),
        kind: 'biomech',
        departmentLabel: 'Biomechanics',
        title: `${c.test_type || 'Movement Assessment'} (${c.status || 'Testing'})`,
        summary: c.summary_analysis || c.recommendations || 'Biomechanical diagnostic case',
        specialistName: c.specialist_name || 'Biomechanist',
        createdAt: c.test_date || c.created_at || ''
      });
    });
  }

  if (excludeKind !== 'psych') {
    const psychRows = await loadTableOrLocal<any>(
      'psychology_session_reports',
      STORAGE_KEYS.PSYCH_REPORTS,
      (r) => Number(r.athlete_id) === athleteId
    );
    psychRows.slice(0, 6).forEach((p) => {
      const payload = p.report_payload || {};
      items.push({
        id: Number(p.id || Date.now()),
        kind: 'psych',
        departmentLabel: 'Psychology',
        title: `Mental Conditioning (${payload.assessment_phase || 'Session Report'})`,
        summary:
          payload.extra_assessments ||
          payload.present_concerns_history ||
          `Toughness Total: ${payload.mental_toughness_total || '-'}`,
        specialistName: p.specialist_name || payload.psychologist_name || 'Sports Psychologist',
        createdAt: p.created_at || payload.report_date || ''
      });
    });
  }

  if (excludeKind !== 'nutrition') {
    const nutRows = await loadTableOrLocal<any>(
      'nutrition_session_reports',
      STORAGE_KEYS.NUTRITION_REPORTS,
      (r) => Number(r.athlete_id) === athleteId
    );
    nutRows.slice(0, 6).forEach((n) => {
      const payload = n.report_payload || {};
      items.push({
        id: Number(n.id || Date.now()),
        kind: 'nutrition',
        departmentLabel: 'Nutrition',
        title: `Nutritional Assessment (HEI: ${n.hei_score ?? payload.hei_score ?? '-'}/100)`,
        summary: payload.key_findings || payload.plan_summary || 'Youth athlete nutrition assessment',
        specialistName: n.specialist_name || payload.signoff_nutritionist || 'Sports Nutritionist',
        createdAt: n.created_at || payload.date_of_assessment || ''
      });
    });
  }

  return items.sort((a, b) => String(b.createdAt).localeCompare(String(a.createdAt)));
}

