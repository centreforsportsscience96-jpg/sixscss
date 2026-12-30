import React, { useState } from 'react';
import { Clock, FileText, History, Lock, ShieldCheck } from 'lucide-react';
import {
  loadReportVersions,
  ReportContextType,
  ReportEditAccessState,
  ReportVersion,
  requestReportEdit
} from '../../lib/reportEditAccess';
import { ErrorNote, inputClass, plainButton, Shell } from '../AppointmentChangeModals';

const showTime = (value: string) =>
  new Date(value).toLocaleString('en-IN', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });

interface ReportEditAccessBarProps {
  access: ReportEditAccessState;
  contextType: ReportContextType;
  contextId?: number;
  onRequestSubmitted: () => void;
  viewing: ReportVersion | null;
  /** null: show the report as it is now */
  onView: (version: ReportVersion | null) => void;
  /** Starts a new report, offered while this one cannot be changed */
  onNew?: () => void;
}

/** Whether the open report can be changed, the request to IT Support, and its earlier versions. */
export const ReportEditAccessBar: React.FC<ReportEditAccessBarProps> = ({
  access,
  contextType,
  contextId,
  onRequestSubmitted,
  viewing,
  onView,
  onNew
}) => {
  const [dialog, setDialog] = useState<'request' | 'versions' | null>(null);
  const [reason, setReason] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [versions, setVersions] = useState<ReportVersion[] | null>(null);

  if (!contextId || contextId <= 0) return null;

  const openVersions = async () => {
    setDialog('versions');
    setVersions(null);
    setError(null);
    const res = await loadReportVersions(contextType, contextId);
    setVersions(res.versions);
    setError(res.error);
  };

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (busy || reason.trim().length < 5) return;
    setBusy(true);
    setError(null);
    const message = await requestReportEdit(contextType, contextId, reason.trim());
    setBusy(false);
    if (message) return setError(message);
    setDialog(null);
    setReason('');
    onRequestSubmitted();
  };

  const state = viewing
    ? { icon: History, color: 'text-amber-800', text: `You are reading Version ${viewing.version_number}, saved ${showTime(viewing.saved_at)}. It cannot be changed.` }
    : !access.isOwner
    ? { icon: Lock, color: 'text-slate-700', text: 'Written by another specialist. You can read it, but not change it.' }
    : !access.isFinal
    ? { icon: FileText, color: 'text-blue-700', text: 'Draft. You can change it until you press Final save.' }
    : access.activeGrant
    ? { icon: ShieldCheck, color: 'text-emerald-700', text: `IT Support approved your edit. You can save once, until ${showTime(access.activeGrant.expires_at as string)}.` }
    : access.hasPendingRequest
    ? { icon: Clock, color: 'text-amber-800', text: 'Locked. Your edit request is waiting for IT Support.' }
    : {
        icon: Lock,
        color: 'text-slate-700',
        text: access.declinedReason ? `Locked. Your last request was declined: ${access.declinedReason}` : 'Final report, locked. To change it, ask IT Support for edit access.'
      };
  const Icon = state.icon;

  return (
    <>
      <div className="flex flex-wrap items-center justify-between gap-3 px-4 py-2.5 rounded-xl border text-xs bg-white border-slate-200 shadow-sm no-print">
        <p className={`flex items-center gap-2 font-bold ${state.color}`}>
          <Icon className="w-4 h-4 shrink-0" /> {state.text}
        </p>
        <div className="flex flex-wrap items-center gap-2">
          {viewing && (
            <button type="button" onClick={() => onView(null)} className={plainButton}>Back to current report</button>
          )}
          {access.isFinal && (
            <button type="button" onClick={() => void openVersions()} className={plainButton}>Versions</button>
          )}
          {onNew && !access.canEdit && !viewing && (
            <button type="button" onClick={onNew} className={plainButton}>New report</button>
          )}
          {access.showRequestButton && !viewing && (
            <button
              type="button"
              onClick={() => {
                setError(null);
                setDialog('request');
              }}
              className="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-bold text-xs"
            >
              Request edit access
            </button>
          )}
        </div>
      </div>

      {dialog === 'request' && (
        <Shell title="Request edit access" onClose={() => setDialog(null)} busy={busy}>
          <form onSubmit={handleSubmit} className="space-y-4">
            <p className="text-xs text-slate-600">
              IT Support approves or declines this. An approval lets you save once within 24 hours. The report as it is now is kept as an earlier version.
            </p>
            <label className="block text-xs font-bold text-slate-700">
              Why must it be changed?
              <input
                type="text"
                autoFocus
                value={reason}
                maxLength={300}
                onChange={(e) => setReason(e.target.value)}
                placeholder="For example: wrong side selected"
                className={inputClass}
              />
            </label>
            <p className="text-xs text-slate-600">IT Support reads this, so leave out medical details.</p>
            <ErrorNote message={error} />
            <div className="flex justify-end gap-2">
              <button type="button" disabled={busy} onClick={() => setDialog(null)} className={plainButton}>Cancel</button>
              <button type="submit" disabled={busy || reason.trim().length < 5} className="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold disabled:opacity-50">
                {busy ? 'Sending…' : 'Send request'}
              </button>
            </div>
          </form>
        </Shell>
      )}

      {dialog === 'versions' && (
        <Shell title="Versions of this report" onClose={() => setDialog(null)}>
          <ErrorNote message={error} />
          {!versions && <p className="text-xs text-slate-600">Loading…</p>}
          {versions?.length === 0 && !error && <p className="text-xs text-slate-600">No versions found.</p>}
          <ul className="space-y-2 max-h-96 overflow-y-auto">
            {(versions || []).map((v, i) => (
              <li key={v.id} className="flex items-start justify-between gap-3 rounded-xl border border-slate-200 p-3 text-xs text-slate-600">
                <div className="min-w-0">
                  <p className="font-bold text-slate-900">Version {v.version_number}{i === 0 ? ' (current)' : ''}</p>
                  <p>{showTime(v.saved_at)}{v.saved_by_name ? ` by ${v.saved_by_name}` : ''}</p>
                  {v.reason && <p className="break-words">Reason: {v.reason}</p>}
                  {v.approved_by_name && <p>Approved by {v.approved_by_name}</p>}
                </div>
                <button
                  type="button"
                  onClick={() => {
                    onView(i === 0 ? null : v);
                    setDialog(null);
                  }}
                  className={plainButton}
                >
                  View
                </button>
              </li>
            ))}
          </ul>
        </Shell>
      )}
    </>
  );
};

interface ReportSaveButtonsProps {
  access: ReportEditAccessState;
  saving: boolean;
  onDraft: () => void;
  onFinal: () => void;
  finalLabel?: string;
}

/** Save draft and Final save; for an approved edit, one Save changes button. Nothing when the report is locked. */
export const ReportSaveButtons: React.FC<ReportSaveButtonsProps> = ({ access, saving, onDraft, onFinal, finalLabel = 'Final save' }) => {
  const [confirming, setConfirming] = useState(false);
  if (!access.canEdit) return null;
  const label = access.isFinal ? 'Save changes' : finalLabel;
  return (
    <>
      {!access.isFinal && (
        <button type="button" disabled={saving} onClick={onDraft} className={plainButton}>{saving ? 'Saving…' : 'Save draft'}</button>
      )}
      <button
        type="button"
        disabled={saving}
        onClick={() => setConfirming(true)}
        className="px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold disabled:opacity-50"
      >
        {label}
      </button>
      {confirming && (
        <Shell title={access.isFinal ? 'Save this change?' : 'Save the final report?'} onClose={() => setConfirming(false)}>
          <p className="text-xs text-slate-600">
            {access.isFinal
              ? 'This becomes a new version and the report locks again. Your approval allows only this one save.'
              : 'The report is locked after this. To change it later, you need approval from IT Support. If you are not finished, use Save draft.'}
          </p>
          <div className="mt-4 flex justify-end gap-2">
            <button type="button" onClick={() => setConfirming(false)} className={plainButton}>Go back</button>
            <button
              type="button"
              autoFocus
              onClick={() => {
                setConfirming(false);
                onFinal();
              }}
              className="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold"
            >
              {label}
            </button>
          </div>
        </Shell>
      )}
    </>
  );
};
