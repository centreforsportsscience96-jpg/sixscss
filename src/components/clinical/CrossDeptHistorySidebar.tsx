import React, { useEffect, useState } from 'react';
import { History, Layers, FileText, ChevronRight } from 'lucide-react';
import { CrossDeptHistoryItem, DepartmentKind } from '../../types';
import { DEPARTMENT_KIND_BADGES, fetchCrossDepartmentHistory } from '../../lib/departmentHelpers';

export interface SameDeptHistoryEntry {
  id: number;
  title: string;
  subtitle?: string;
  date: string;
  specialistName?: string;
}

interface CrossDeptHistorySidebarProps {
  athleteId: number;
  currentKind: DepartmentKind;
  sameDeptTitle?: string;
  sameDeptEntries: SameDeptHistoryEntry[];
  selectedSameDeptId?: number | null;
  onSelectSameDept?: (id: number) => void;
  onCreateNew?: () => void;
}

export const CrossDeptHistorySidebar: React.FC<CrossDeptHistorySidebarProps> = ({
  athleteId,
  currentKind,
  sameDeptTitle = 'Previous Reports',
  sameDeptEntries,
  selectedSameDeptId,
  onSelectSameDept,
  onCreateNew
}) => {
  const [crossHistory, setCrossHistory] = useState<CrossDeptHistoryItem[]>([]);
  const [activeTab, setActiveTab] = useState<'same' | 'cross'>('same');

  useEffect(() => {
    let mounted = true;
    fetchCrossDepartmentHistory(athleteId, currentKind).then((items) => {
      if (mounted) setCrossHistory(items);
    });
    return () => {
      mounted = false;
    };
  }, [athleteId, currentKind, sameDeptEntries.length]);

  return (
    <aside className="bg-white/95 border border-slate-200/80 rounded-2xl shadow-sm overflow-hidden flex flex-col max-h-[760px] no-print">
      <div className="p-3 border-b border-slate-100 bg-slate-50/70 flex items-center justify-between gap-2">
        <div className="flex bg-slate-200/70 p-0.5 rounded-xl w-full text-[11px] font-bold">
          <button
            type="button"
            onClick={() => setActiveTab('same')}
            className={`flex-1 py-1.5 px-2 rounded-lg flex items-center justify-center gap-1 transition ${
              activeTab === 'same' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600'
            }`}
          >
            <History className="w-3.5 h-3.5" />
            <span>{sameDeptTitle} ({sameDeptEntries.length})</span>
          </button>
          <button
            type="button"
            onClick={() => setActiveTab('cross')}
            className={`flex-1 py-1.5 px-2 rounded-lg flex items-center justify-center gap-1 transition ${
              activeTab === 'cross' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600'
            }`}
          >
            <Layers className="w-3.5 h-3.5" />
            <span>Other Depts ({crossHistory.length})</span>
          </button>
        </div>
      </div>

      {activeTab === 'same' ? (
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
      ) : (
        <div className="p-3 space-y-2.5 overflow-y-auto flex-1 custom-scrollbar">
          {crossHistory.length === 0 ? (
            <div className="text-center py-8 text-xs text-slate-400">
              No cross-department reports recorded yet for this athlete.
            </div>
          ) : (
            crossHistory.map((item) => {
              const badge = DEPARTMENT_KIND_BADGES[item.kind];
              return (
                <div
                  key={`${item.kind}-${item.id}`}
                  className="p-3 rounded-xl border border-slate-100 bg-slate-50/70 space-y-1.5"
                >
                  <div className="flex items-center justify-between gap-2">
                    <span
                      className={`px-2 py-0.5 rounded-full text-[10px] font-black uppercase border ${badge.bg} ${badge.text} ${badge.border}`}
                    >
                      {item.departmentLabel}
                    </span>
                    <span className="text-[10px] text-slate-400 font-semibold">
                      {item.createdAt ? String(item.createdAt).slice(0, 10) : ''}
                    </span>
                  </div>
                  <p className="text-xs font-bold text-slate-800 flex items-center gap-1.5">
                    <FileText className="w-3.5 h-3.5 text-slate-400 shrink-0" />
                    <span className="truncate">{item.title}</span>
                  </p>
                  <p className="text-[11px] text-slate-600 line-clamp-2">{item.summary}</p>
                  <p className="text-[10px] text-slate-400">By {item.specialistName}</p>
                </div>
              );
            })
          )}
        </div>
      )}
    </aside>
  );
};

