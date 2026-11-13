import React, { useState } from 'react';
import { Lock, ShieldCheck, Clock, X } from 'lucide-react';
import { ReportEditAccessState, ReportContextType, submitReportEditRequest } from '../../lib/reportEditAccess';

interface ReportEditAccessBarProps {
  access: ReportEditAccessState;
  contextType: ReportContextType;
  contextId?: number;
  requesterStaffId?: number | null;
  requesterName: string;
  onRequestSubmitted: () => void;
}

export const ReportEditAccessBar: React.FC<ReportEditAccessBarProps> = ({
  access,
  contextType,
  contextId,
  requesterStaffId,
  requesterName,
  onRequestSubmitted
}) => {
  const [modalOpen, setModalOpen] = useState(false);
  const [subject, setSubject] = useState('');
  const [description, setDescription] = useState('');
  const [errorMsg, setErrorMsg] = useState('');
  const [submitting, setSubmitting] = useState(false);

  if (!contextId || contextId <= 0) return null;

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setErrorMsg('');
    setSubmitting(true);
    const res = await submitReportEditRequest({
      context_type: contextType,
      context_id: contextId,
      requester_staff_id: requesterStaffId,
      requester_name: requesterName,
      subject,
      description
    });
    setSubmitting(false);
    if (!res.ok) {
      setErrorMsg(res.message || 'Unable to submit request.');
      return;
    }
    setModalOpen(false);
    setSubject('');
    setDescription('');
    onRequestSubmitted();
  };

  return (
    <>
      <div className="flex flex-wrap items-center justify-between gap-3 px-4 py-2.5 rounded-xl border text-xs bg-white/90 border-slate-200 shadow-sm no-print">
        {access.canEdit ? (
          <div className="flex items-center gap-2 text-emerald-700 font-bold">
            <ShieldCheck className="w-4 h-4 text-emerald-600" />
            <span>
              {access.hasActiveGrant
                ? 'IT Edit Grant Active — Report unlocked for modification'
                : 'Edit Mode Active (1 free specialist post-save edit available)'}
            </span>
          </div>
        ) : access.hasPendingRequest ? (
          <div className="flex items-center gap-2 text-amber-700 font-bold">
            <Clock className="w-4 h-4 text-amber-600" />
            <span>Report Locked — Edit Access Request Pending IT Review</span>
          </div>
        ) : (
          <div className="flex items-center gap-2 text-slate-600 font-semibold">
            <Lock className="w-4 h-4 text-amber-600" />
            <span>Report Finalized & Locked (free specialist edit already consumed)</span>
          </div>
        )}

        {access.showRequestButton && (
          <button
            type="button"
            onClick={() => setModalOpen(true)}
            className="px-3.5 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-700 text-white font-bold text-xs shadow-sm transition"
          >
            Request Edit Access
          </button>
        )}
      </div>

      {modalOpen && (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm">
          <div className="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl border border-slate-100">
            <div className="flex items-center justify-between mb-2">
              <h3 className="text-lg font-black text-slate-900">Request IT Edit Access</h3>
              <button
                type="button"
                onClick={() => setModalOpen(false)}
                className="p-1.5 rounded-lg text-slate-400 hover:bg-slate-100"
              >
                <X className="w-4 h-4" />
              </button>
            </div>
            <p className="text-xs text-slate-500 mb-4">
              Legacy Governance: Each report permits 1 free specialist edit. Further updates require an IT justification ticket.
            </p>
            <form onSubmit={handleSubmit} className="space-y-3">
              <div>
                <label className="block text-[10px] font-black uppercase tracking-wider text-slate-400 mb-1">
                  Reason Subject *
                </label>
                <input
                  type="text"
                  required
                  value={subject}
                  onChange={(e) => setSubject(e.target.value)}
                  placeholder="e.g. Correct ROM measurement angle"
                  className="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-blue-500 outline-none"
                />
              </div>
              <div>
                <label className="block text-[10px] font-black uppercase tracking-wider text-slate-400 mb-1">
                  Detailed Justification
                </label>
                <textarea
                  rows={3}
                  value={description}
                  onChange={(e) => setDescription(e.target.value)}
                  placeholder="Explain what needs to be changed and why..."
                  className="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-blue-500 outline-none"
                />
              </div>
              {errorMsg && <p className="text-xs font-bold text-rose-600">{errorMsg}</p>}
              <div className="flex justify-end gap-2 pt-2">
                <button
                  type="button"
                  onClick={() => setModalOpen(false)}
                  className="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 text-xs font-bold hover:bg-slate-50"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  disabled={submitting}
                  className="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold shadow-sm"
                >
                  {submitting ? 'Submitting...' : 'Submit Edit Request'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </>
  );
};

