import { useCallback, useEffect, useState } from 'react';
import {
  evaluateReportEditAccess,
  isReportFinal,
  loadReportEditRequests,
  ReportContextType,
  ReportVersion
} from '../../lib/reportEditAccess';
import { isReportAuthor } from '../../lib/reportOwnership';
import { ReportEditRequestRecord } from '../../types';

interface OpenReport {
  id?: number | null;
  specialist_id?: number | null;
  workflow_status?: string;
  is_completed?: boolean;
  status?: string;
  is_final?: boolean | null;
}

/** The lock, the edit request and the earlier versions of the report open in a clinical module. */
export function useReportEdit<F>(options: {
  contextType: ReportContextType;
  report: OpenReport | null | undefined;
  specialistId: number;
  readOnly: boolean;
  form: F;
  setForm: (form: F) => void;
  /** The form of a saved version, from its database row */
  fromVersion: (row: Record<string, any>) => F;
}) {
  const { contextType, report, specialistId, readOnly, form, setForm, fromVersion } = options;
  const [requests, setRequests] = useState<ReportEditRequestRecord[]>([]);
  const [viewing, setViewing] = useState<ReportVersion | null>(null);
  const [current, setCurrent] = useState<F>(form);
  const reportId = report?.id || undefined;

  const reload = useCallback(() => {
    void loadReportEditRequests().then(setRequests);
  }, []);

  // Coming back to this page shows an answer IT Support gave meanwhile
  useEffect(() => {
    reload();
    window.addEventListener('focus', reload);
    return () => window.removeEventListener('focus', reload);
  }, [reload]);

  useEffect(() => setViewing(null), [reportId]);

  const state = evaluateReportEditAccess(
    reportId,
    isReportAuthor(report, specialistId),
    isReportFinal(contextType, report),
    requests,
    contextType
  );
  const access = {
    ...state,
    canEdit: state.canEdit && !readOnly && !viewing,
    showRequestButton: state.showRequestButton && !readOnly
  };

  /** Shows an earlier version, or with null what was on the page before. */
  const showVersion = (version: ReportVersion | null) => {
    if (version) {
      if (!viewing) setCurrent(form);
      setForm(fromVersion(version.content));
    } else if (viewing) {
      setForm(current);
    }
    setViewing(version);
  };

  return {
    access,
    reload,
    showVersion,
    bar: { access, contextType, contextId: reportId, onRequestSubmitted: reload, viewing, onView: showVersion }
  };
}
