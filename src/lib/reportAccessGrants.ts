import { ReportAccessGrant, ReportEditRequestRecord } from '../types';
import { readLocalRecords, STORAGE_KEYS, writeLocalRecords } from './departmentHelpers';
import { isSupabaseConfigured, supabase } from './supabase';

export interface ReportAccessEvaluation {
  isAuthor: boolean;
  canEdit: boolean;
  canView: boolean;
  isReadOnlyReplacement: boolean;
  hasActiveGrant: boolean;
  hasPendingRequest: boolean;
  statusLabel: string;
}

export async function grantReportAccess(params: {
  athlete_id: number;
  programme_id?: number | null;
  department_id: number;
  report_id?: number | null;
  legacy_context_type?: ReportEditRequestRecord['context_type'] | null;
  legacy_context_id?: number | null;
  granted_to_specialist_id: number;
  granted_by_user_id?: string | number | null;
  reason?: 'replacement_specialist' | 'hod_oversight' | 'it_admin_grant';
  expires_at?: string | null;
}): Promise<ReportAccessGrant> {
  const grant: ReportAccessGrant = {
    id: Date.now() + Math.floor(Math.random() * 1000),
    athlete_id: params.athlete_id,
    programme_id: params.programme_id ?? null,
    department_id: params.department_id,
    report_id: params.report_id ?? null,
    legacy_context_type: params.legacy_context_type ?? null,
    legacy_context_id: params.legacy_context_id ?? null,
    granted_to_specialist_id: params.granted_to_specialist_id,
    granted_by_user_id: params.granted_by_user_id ?? null,
    access_level: 'read_only',
    reason: params.reason || 'replacement_specialist',
    is_active: true,
    created_at: new Date().toISOString(),
    expires_at: params.expires_at ?? null
  };

  const existing = readLocalRecords<ReportAccessGrant>(STORAGE_KEYS.REPORT_ACCESS_GRANTS, []);
  // Avoid duplicate active grants for same report & specialist
  const filtered = existing.filter(
    (g) =>
      !(
        g.granted_to_specialist_id === grant.granted_to_specialist_id &&
        ((grant.report_id && g.report_id === grant.report_id) ||
          (grant.legacy_context_id &&
            g.legacy_context_id === grant.legacy_context_id &&
            g.legacy_context_type === grant.legacy_context_type))
      )
  );
  writeLocalRecords(STORAGE_KEYS.REPORT_ACCESS_GRANTS, [grant, ...filtered]);

  if (isSupabaseConfigured) {
    try {
      const { error } = await supabase.from('report_access_grants').insert([
        {
          athlete_id: grant.athlete_id,
          programme_id: grant.programme_id,
          department_id: grant.department_id,
          report_id: grant.report_id,
          legacy_context_type: grant.legacy_context_type,
          legacy_context_id: grant.legacy_context_id,
          granted_to_specialist_id: grant.granted_to_specialist_id,
          granted_by_user_id: typeof grant.granted_by_user_id === 'string' ? grant.granted_by_user_id : null,
          access_level: grant.access_level,
          reason: grant.reason,
          is_active: grant.is_active,
          created_at: grant.created_at,
          expires_at: grant.expires_at
        }
      ]);
      if (error) console.warn('Report access grant could not be saved:', error.message);
    } catch (e) {
      console.warn('report_access_grants Supabase insert note:', e);
    }
  }

  return grant;
}

export async function loadReportAccessGrants(specialistId?: number): Promise<ReportAccessGrant[]> {
  const local = readLocalRecords<ReportAccessGrant>(STORAGE_KEYS.REPORT_ACCESS_GRANTS, []);
  if (!isSupabaseConfigured) {
    return specialistId ? local.filter((g) => g.granted_to_specialist_id === specialistId && g.is_active) : local;
  }

  try {
    let query = supabase.from('report_access_grants').select('*').eq('is_active', true);
    if (specialistId) {
      query = query.eq('granted_to_specialist_id', specialistId);
    }
    const { data, error } = await query;
    if (!error && Array.isArray(data)) {
      return data as ReportAccessGrant[];
    }
  } catch {
    // Fallback
  }

  return specialistId ? local.filter((g) => g.granted_to_specialist_id === specialistId && g.is_active) : local;
}

/**
 * Evaluate access for a specialist viewing an assessment report.
 * Strictly enforces:
 * - Original author can edit if draft or free-edit remaining or active IT edit unlock.
 * - Replacement specialist with grant has read_only access.
 * - No editing, deleting, or author alteration permitted for replacement specialists.
 */
export function evaluateSpecialistReportAccess(params: {
  reportSpecialistId?: number | null;
  currentStaffId?: number | null;
  athleteId?: number | null;
  departmentId?: number | null;
  programmeId?: number | null;
  reportId?: number | null;
  contextType?: ReportEditRequestRecord['context_type'];
  contextId?: number | null;
  specialistFreeEditUsed?: boolean;
  requests?: ReportEditRequestRecord[];
  grants?: ReportAccessGrant[];
}): ReportAccessEvaluation {
  const isAuthor =
    Boolean(params.currentStaffId && params.reportSpecialistId) &&
    Number(params.currentStaffId) === Number(params.reportSpecialistId);

  // If report has not been created yet (new session draft)
  if (!params.reportId && !params.contextId) {
    return {
      isAuthor: true,
      canEdit: true,
      canView: true,
      isReadOnlyReplacement: false,
      hasActiveGrant: false,
      hasPendingRequest: false,
      statusLabel: 'New Assessment Session'
    };
  }

  const matchingRequests = (params.requests || []).filter(
    (r) =>
      params.contextType &&
      r.context_type === params.contextType &&
      params.contextId &&
      Number(r.context_id) === Number(params.contextId)
  );

  const hasActiveEditUnlock = matchingRequests.some((r) => r.status === 'Granted');
  const hasPendingRequest = matchingRequests.some((r) => r.status === 'Pending');

  // Check if current specialist holds a replacement read-only grant
  const hasReplacementGrant = (params.grants || []).some(
    (g) =>
      g.is_active &&
      params.currentStaffId &&
      Number(g.granted_to_specialist_id) === Number(params.currentStaffId) &&
      ((params.reportId && Number(g.report_id) === Number(params.reportId)) ||
        (params.contextId &&
          Number(g.legacy_context_id) === Number(params.contextId) &&
          (!params.contextType || g.legacy_context_type === params.contextType)) ||
        (params.athleteId &&
          Number(g.athlete_id) === Number(params.athleteId) &&
          (!params.departmentId || Number(g.department_id) === Number(params.departmentId)) &&
          (!params.programmeId || !g.programme_id || Number(g.programme_id) === Number(params.programmeId))))
  );

  if (isAuthor) {
    const freeEditRemaining = !params.specialistFreeEditUsed;
    const canEdit = freeEditRemaining || hasActiveEditUnlock;
    return {
      isAuthor: true,
      canEdit,
      canView: true,
      isReadOnlyReplacement: false,
      hasActiveGrant: hasActiveEditUnlock,
      hasPendingRequest,
      statusLabel: canEdit
        ? freeEditRemaining
          ? 'Author Edit Mode (1 free post-save edit available)'
          : 'IT Edit Grant Active'
        : 'Report Finalized & Locked (Author)'
    };
  }

  // Not original author
  if (hasReplacementGrant) {
    return {
      isAuthor: false,
      canEdit: false, // Strict read-only
      canView: true,
      isReadOnlyReplacement: true,
      hasActiveGrant: false,
      hasPendingRequest: false,
      statusLabel: 'Replacement Specialist (Read-Only Historical Access)'
    };
  }

  return {
    isAuthor: false,
    canEdit: false,
    canView: false,
    isReadOnlyReplacement: false,
    hasActiveGrant: false,
    hasPendingRequest: false,
    statusLabel: 'Unauthorized Report Access'
  };
}
