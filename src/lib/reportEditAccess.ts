import { ReportEditRequestRecord } from '../types';
import { readLocalRecords, STORAGE_KEYS, writeLocalRecords } from './departmentHelpers';
import { isSupabaseConfigured, supabase } from './supabase';

export type ReportContextType = ReportEditRequestRecord['context_type'];

export interface ReportEditAccessState {
  canEdit: boolean;
  freeEditRemaining: boolean;
  hasActiveGrant: boolean;
  hasPendingRequest: boolean;
  showRequestButton: boolean;
}

export function evaluateReportEditAccess(
  reportId: number | undefined,
  isOwner: boolean,
  freeEditUsed: boolean,
  requests: ReportEditRequestRecord[],
  contextType: ReportContextType
): ReportEditAccessState {
  if (!reportId || reportId <= 0) {
    return {
      canEdit: true,
      freeEditRemaining: true,
      hasActiveGrant: false,
      hasPendingRequest: false,
      showRequestButton: false
    };
  }

  const matching = requests.filter(
    (r) => r.context_type === contextType && Number(r.context_id) === Number(reportId)
  );
  const hasActiveGrant = matching.some((r) => r.status === 'Granted');
  const hasPendingRequest = matching.some((r) => r.status === 'Pending');
  const freeEditRemaining = !freeEditUsed;
  const canEdit = isOwner && (freeEditRemaining || hasActiveGrant);

  return {
    canEdit,
    freeEditRemaining,
    hasActiveGrant,
    hasPendingRequest,
    showRequestButton: isOwner && !canEdit && !hasPendingRequest
  };
}

export async function loadReportEditRequests(): Promise<ReportEditRequestRecord[]> {
  const local = readLocalRecords<ReportEditRequestRecord>(STORAGE_KEYS.REPORT_EDIT_REQUESTS, []);
  if (!isSupabaseConfigured) return local;
  try {
    const { data, error } = await supabase
      .from('report_edit_requests')
      .select('*')
      .order('created_at', { ascending: false });
    if (!error && Array.isArray(data)) {
      return data as ReportEditRequestRecord[];
    }
  } catch {
    // Fallback to local
  }
  return local;
}

export async function submitReportEditRequest(payload: {
  context_type: ReportContextType;
  context_id: number;
  requester_staff_id?: number | null;
  requester_name: string;
  subject: string;
  description: string;
}): Promise<{ ok: boolean; record?: ReportEditRequestRecord; message?: string }> {
  const subject = payload.subject.trim();
  if (!subject) {
    return { ok: false, message: 'Please enter a reason subject.' };
  }

  const record: ReportEditRequestRecord = {
    id: Date.now(),
    context_type: payload.context_type,
    context_id: payload.context_id,
    requester_staff_id: payload.requester_staff_id ?? null,
    requester_name: payload.requester_name,
    subject,
    description: payload.description.trim(),
    status: 'Pending',
    created_at: new Date().toISOString()
  };

  if (isSupabaseConfigured) {
    try {
      const { data, error } = await supabase
        .from('report_edit_requests')
        .insert([
          {
            context_type: record.context_type,
            context_id: record.context_id,
            requester_staff_id: record.requester_staff_id,
            requester_name: record.requester_name,
            subject: record.subject,
            description: record.description,
            status: 'Pending'
          }
        ])
        .select();
      if (!error && data?.[0]) {
        const saved = data[0] as ReportEditRequestRecord;
        const local = readLocalRecords<ReportEditRequestRecord>(STORAGE_KEYS.REPORT_EDIT_REQUESTS, []);
        writeLocalRecords(STORAGE_KEYS.REPORT_EDIT_REQUESTS, [saved, ...local]);
        return { ok: true, record: saved };
      }
    } catch {
      // Fallback below
    }
  }

  const local = readLocalRecords<ReportEditRequestRecord>(STORAGE_KEYS.REPORT_EDIT_REQUESTS, []);
  writeLocalRecords(STORAGE_KEYS.REPORT_EDIT_REQUESTS, [record, ...local]);
  return { ok: true, record };
}

