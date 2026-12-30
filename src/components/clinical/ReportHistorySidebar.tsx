import React from 'react';
import { ChevronRight, History } from 'lucide-react';

export interface SameDeptHistoryEntry {
  id: number;
  title: string;
  subtitle?: string;
  date: string;
  specialistName?: string;
}

interface ReportHistorySidebarProps {
  sameDeptTitle?: string;
  sameDeptEntries: SameDeptHistoryEntry[];
  selectedSameDeptId?: number | null;
  onSelectSameDept?: (id: number) => void;
  onCreateNew?: () => void;
}

export const ReportHistorySidebar: React.FC<ReportHistorySidebarProps> = ({
  sameDeptTitle = 'Previous Reports',
  sameDeptEntries,
  selectedSameDeptId,
  onSelectSameDept,
  onCreateNew
}) => {
  return (
    <aside className="bg-white/95 border border-slate-200/80 rounded-2xl shadow-sm overflow-hidden flex flex-col max-h-[760px] no-print">
      <div className="p-3 border-b border-slate-100 bg-slate-50/70 flex items-center justify-between gap-2">
        <p className="flex items-center gap-1.5 text-[11px] font-bold text-slate-900">
          <History className="w-3.5 h-3.5" />
          <span>{sameDeptTitle} ({sameDeptEntries.length})</span>
        </p>
      </div>

      <div className="p-3 space-y-2 overflow-y-auto flex-1 custom-scrollbar">
        {onCreateNew && (
          <button
            type="button"
            onClick={onCreateNew}
            className="w-full py-2 px-3 rounded-xl border border-dashed border-blue-300 bg-blue-50/60 hover:bg-blue-50 text-blue-700 font-bold text-xs transition"
          >
            + Start New Session Note
          </button>
        )}
        {sameDeptEntries.length === 0 ? (
          <div className="text-center py-8 text-xs text-slate-400">
            No previous reports recorded for this athlete in this department.
          </div>
        ) : (
          sameDeptEntries.map((entry) => {
            const isSelected = selectedSameDeptId === entry.id;
            return (
              <button
                key={entry.id}
                type="button"
                onClick={() => onSelectSameDept?.(entry.id)}
                className={`w-full text-left p-3 rounded-xl border transition flex items-start justify-between gap-2 ${
                  isSelected
                    ? 'bg-blue-50 border-blue-300 shadow-xs'
                    : 'bg-slate-50/60 border-slate-100 hover:border-slate-300'
                }`}
              >
                <div className="min-w-0">
                  <p className="text-xs font-black text-slate-800 truncate">{entry.title}</p>
                  {entry.subtitle && (
                    <p className="text-[11px] text-slate-500 truncate mt-0.5">{entry.subtitle}</p>
                  )}
                  <p className="text-[10px] text-slate-400 font-semibold mt-1">
                    {entry.date ? String(entry.date).slice(0, 10) : 'Recent'}
                    {entry.specialistName ? ` · ${entry.specialistName}` : ''}
                  </p>
                </div>
                <ChevronRight className="w-4 h-4 text-slate-400 shrink-0 mt-0.5" />
              </button>
            );
          })
        )}
      </div>
    </aside>
  );
};

