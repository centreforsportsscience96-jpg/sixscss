import { ReportEditRequestRecord } from '../types';
import { callDatabase } from './appointmentChanges';
import { isSupabaseConfigured, supabase } from './supabase';

/**
 * A report is a draft until its final save (Version 1), then locked. Its author asks for access with a reason, and
 * an approval by IT Support allows one save within 24 hours, which makes the next version.
 * The database decides: supabase/migrations/20261229000100_report_versions.sql
 */
export const REPORT_VERSIONS_MIGRATION = '20261229000100_report_versions.sql';

export type ReportContextType = ReportEditRequestRecord['context_type'];

const REPORT_TABLES: Record<ReportContextType, string> = {
  physio_report: 'physio_session_reports',
  snc_report: 'snc_session_reports',
  biomech_case: 'biomech_cases',
  psychology_report: 'psychology_session_reports',
  nutrition_report: 'nutrition_session_reports'
};

export interface ReportVersion {
  id: number;
  report_key: string;
  version_number: number;
  /** The whole database row as it was saved */
  content: Record<string, any>;
  saved_by_name: string | null;
  saved_at: string;
  reason: string | null;
  approved_by_name: string | null;
}

export interface ReportEditAccessState {
  canEdit: boolean;
  isOwner: boolean;
  isFinal: boolean;
  activeGrant: ReportEditRequestRecord | null;
  hasPendingRequest: boolean;
  /** Why IT Support declined the latest request, when that was the last answer */
  declinedReason: string | null;
  showRequestButton: boolean;
}

/** Same rule as app_report_is_final in the database. */
export function isReportFinal(
  contextType: ReportContextType,
  report: { id?: unknown; workflow_status?: string; is_completed?: boolean; status?: string; is_final?: boolean | null } | null | undefined
): boolean {
  if (!report?.id) return false;
  if (contextType === 'physio_report') return report.workflow_status !== 'Draft';
  if (contextType === 'snc_report') return report.is_completed !== false;
  if (contextType === 'biomech_case') return report.status === 'Completed';
  return report.is_final !== false;
}

export function evaluateReportEditAccess(
  reportId: number | undefined,
  isOwner: boolean,
  isFinal: boolean,
  requests: ReportEditRequestRecord[],
  contextType: ReportContextType,
  now: Date = new Date()
): ReportEditAccessState {
  const mine = reportId
    ? requests
        .filter((r) => r.context_type === contextType && r.report_key === String(reportId))
        .sort((a, b) => Number(b.id) - Number(a.id))
    : [];
  const activeGrant =
    mine.find((r) => r.status === 'Granted' && Boolean(r.expires_at) && new Date(r.expires_at as string) > now) || null;
  const hasPendingRequest = mine.some((r) => r.status === 'Pending');
  const canEdit = isOwner && (!isFinal || Boolean(activeGrant));
  return {
    canEdit,
    isOwner,
    isFinal,
    activeGrant,
    hasPendingRequest,
    declinedReason: mine[0]?.status === 'Rejected' ? mine[0].decline_reason || 'No reason given' : null,
    showRequestButton: isOwner && isFinal && !activeGrant && !hasPendingRequest
  };
}

export async function loadReportEditRequests(): Promise<ReportEditRequestRecord[]> {
  if (!isSupabaseConfigured) return [];
  const { data, error } = await supabase.from('report_edit_requests').select('*').order('id', { ascending: false });
  if (error) console.warn('Report edit requests could not be loaded:', error.message);
  return (data || []) as ReportEditRequestRecord[];
}

/** Returns an error message, or null when IT Support has the request. */
export async function requestReportEdit(contextType: ReportContextType, reportId: number, reason: string): Promise<string | null> {
  const { error } = await callDatabase(
    'app_request_report_edit',
    { p_context: contextType, p_report_key: String(reportId), p_reason: reason },
    REPORT_VERSIONS_MIGRATION
  );
  return error;
}

/** IT Support only. Returns an error message, or null when it worked. */
export async function reviewReportEdit(requestId: number, approve: boolean, note = ''): Promise<string | null> {
  const { error } = await callDatabase(
    'app_review_report_edit',
    { p_request_id: requestId, p_approve: approve, p_note: note },
    REPORT_VERSIONS_MIGRATION
  );
  return error;
}

export async function loadReportVersions(
  contextType: ReportContextType,
  reportId: number
): Promise<{ versions: ReportVersion[]; error: string | null }> {
  const { data, error } = await supabase
    .from('report_versions')
    .select('id, report_key, version_number, content, saved_by_name, saved_at, reason, approved_by_name')
    .eq('report_table', REPORT_TABLES[contextType])
    .eq('report_key', String(reportId))
    .order('version_number', { ascending: false });
  return { versions: (data || []) as ReportVersion[], error: error?.message || null };
}
