import React, { useEffect } from 'react';
import { ArrowLeft } from 'lucide-react';

interface RecordTopBarProps {
  backLabel: string;
  onBack: () => void;
  patientName: string;
  /** Department buttons shown on the right */
  children?: React.ReactNode;
}

/**
 * Keeps a record's history panel in view, just below the bar, while the form scrolls.
 * A long history scrolls inside the panel. Phones stack the panel above the form instead.
 */
export const RECORD_SIDE_PANEL =
  'lg:sticky lg:top-16 lg:max-h-[calc(100vh-12rem)] lg:overflow-y-auto custom-scrollbar';

/** Bar above an open patient record. It stays in view while the record scrolls. */
export const RecordTopBar: React.FC<RecordTopBarProps> = ({ backLabel, onBack, patientName, children }) => {
  // The list behind may have been scrolled down; a record should open at its top.
  useEffect(() => {
    document.getElementById('dashboardMainArea')?.scrollTo({ top: 0 });
  }, []);

  // The negative offsets cancel the padding of #dashboardMainArea. The blurred strip spans the
  // full width, so the form fades out behind it instead of showing around the bar's corners.
  return (
    <div className="sticky -top-4 md:-top-8 z-30 -mx-4 md:-mx-8 px-4 md:px-8 py-3 bg-[#eef3f9]/90 backdrop-blur-md no-print">
      <div className="bg-white border border-slate-200 rounded-2xl p-3 shadow-sm flex flex-wrap items-center justify-between gap-3">
        <div className="flex items-center gap-3 min-w-0">
          <button
            type="button"
            onClick={onBack}
            className="shrink-0 px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 text-xs font-black flex items-center gap-1.5"
          >
            <ArrowLeft className="w-4 h-4" />
            {backLabel}
          </button>
          <span className="text-sm font-black text-slate-900 truncate" title={patientName}>
            {patientName}
          </span>
        </div>
        <div className="flex flex-wrap items-center gap-1.5">{children}</div>
      </div>
    </div>
  );
};
