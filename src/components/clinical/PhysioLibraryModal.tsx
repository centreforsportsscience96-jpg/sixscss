import React, { useMemo, useState } from 'react';
import { AlertTriangle, ChevronDown, ChevronRight, Plus, Search, X } from 'lucide-react';
import {
  EXERCISE_LIBRARY,
  PhysioLibraryCategory,
  SPECIAL_TESTS_LIBRARY
} from '../../lib/physioLibraries';

interface PhysioLibraryModalProps {
  mode: 'specialTests' | 'exercises' | null;
  onClose: () => void;
  onInsertText: (textToAppend: string) => void;
}

export const PhysioLibraryModal: React.FC<PhysioLibraryModalProps> = ({
  mode,
  onClose,
  onInsertText
}) => {
  const [activeTab, setActiveTab] = useState<'joint' | 'condition' | 'search'>('joint');
  const [searchQuery, setSearchQuery] = useState('');
  const [expandedJoints, setExpandedJoints] = useState<Record<string, boolean>>({});
  const [expandedConditions, setExpandedConditions] = useState<Record<string, boolean>>({});
  const [checkedItems, setCheckedItems] = useState<Record<string, boolean>>({});

  const library = mode === 'exercises' ? EXERCISE_LIBRARY : SPECIAL_TESTS_LIBRARY;

  const flatSearchHits = useMemo(() => {
    const q = searchQuery.trim().toLowerCase();
    if (!q) return [];
    const hits: { text: string; ctx: string; sub: string; kind: 'By Joint' | 'By Condition' }[] = [];
    const scan = (cats: PhysioLibraryCategory[], kind: 'By Joint' | 'By Condition') => {
      for (const cat of cats) {
        if (cat.groups) {
          for (const g of cat.groups) {
            for (const item of g.items) {
              if (
                item.toLowerCase().includes(q) ||
                cat.category.toLowerCase().includes(q) ||
                g.label.toLowerCase().includes(q)
              ) {
                hits.push({ text: item, ctx: cat.category, sub: g.label, kind });
              }
            }
          }
        } else if (cat.items) {
          for (const item of cat.items) {
            if (item.toLowerCase().includes(q) || cat.category.toLowerCase().includes(q)) {
              hits.push({ text: item, ctx: cat.category, sub: '', kind });
            }
          }
        }
        if (hits.length >= 400) break;
      }
    };
    scan(library.byJoint, 'By Joint');
    scan(library.byCondition, 'By Condition');
    return hits.slice(0, 400);
  }, [library, searchQuery]);

  if (!mode) return null;

  const title = mode === 'exercises' ? 'Exercise Library' : 'Special Tests Library';
  const selectedKeys = Object.keys(checkedItems).filter((k) => checkedItems[k]);

  const toggleJoint = (cat: string) => {
    setExpandedJoints((prev) => ({ ...prev, [cat]: !prev[cat] }));
  };

  const toggleCondition = (cat: string) => {
    setExpandedConditions((prev) => ({ ...prev, [cat]: !prev[cat] }));
  };

  const toggleChecked = (item: string) => {
    setCheckedItems((prev) => ({ ...prev, [item]: !prev[item] }));
  };

  const handleAddChecked = () => {
    if (selectedKeys.length === 0) return;
    onInsertText(selectedKeys.map((item) => `• ${item}`).join('\n'));
    setCheckedItems({});
    onClose();
  };

  const handleInsertProtocol = (cat: PhysioLibraryCategory) => {
    const lines: string[] = [`[${cat.category}]`];
    if (cat.groups) {
      for (const g of cat.groups) {
        lines.push(`${g.label}:`);
        for (const item of g.items) {
          lines.push(`• ${item}`);
        }
      }
    } else if (cat.items) {
      for (const item of cat.items) {
        lines.push(`• ${item}`);
      }
    }
    onInsertText(lines.join('\n'));
    onClose();
  };

  return (
    <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4 no-print">
      <div className="bg-white rounded-3xl border border-slate-200 shadow-2xl w-full max-w-4xl max-h-[88vh] flex flex-col overflow-hidden">
        {/* Header */}
        <div className="px-6 py-4 bg-gradient-to-r from-[#0a192f] to-[#005af5] text-white flex items-center justify-between">
          <div>
            <p className="text-[10px] font-black uppercase tracking-widest text-blue-200">
              Legacy Physio Reference Library
            </p>
            <h3 className="text-lg font-black">{title}</h3>
          </div>
          <button
            type="button"
            onClick={onClose}
            className="p-2 rounded-xl bg-white/10 hover:bg-white/20 text-white"
            aria-label="Close library"
          >
            <X className="w-5 h-5" />
          </button>
        </div>

        {/* 3 Legacy Tabs */}
        <div className="px-6 pt-3 pb-2 border-b border-slate-200 bg-slate-50 flex flex-wrap items-center justify-between gap-2">
          <div className="flex gap-2">
            {(
              [
                { id: 'joint', label: 'By Joint' },
                { id: 'condition', label: 'By Condition' },
                { id: 'search', label: 'Search' }
              ] as const
            ).map((t) => (
              <button
                key={t.id}
                type="button"
                onClick={() => setActiveTab(t.id)}
                className={`px-4 py-1.5 rounded-xl text-xs font-black transition ${
                  activeTab === t.id
                    ? 'bg-[#005af5] text-white shadow-sm'
                    : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-100'
                }`}
              >
                {t.label}
              </button>
            ))}
          </div>

          {activeTab === 'joint' && (
            <button
              type="button"
              disabled={selectedKeys.length === 0}
              onClick={handleAddChecked}
              className="px-4 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 disabled:opacity-40 text-white text-xs font-black flex items-center gap-1.5"
            >
              <Plus className="w-3.5 h-3.5" /> Add selected to report ({selectedKeys.length})
            </button>
          )}
        </div>

        {/* Search strip */}
        {activeTab === 'search' && (
          <div className="px-6 py-3 bg-white border-b border-slate-200">
            <div className="relative">
              <Search className="w-4 h-4 text-slate-400 absolute left-3 top-2.5" />
              <input
                type="text"
                autoFocus
                placeholder="Search any test, exercise, joint, or condition..."
                value={searchQuery}
                onChange={(e) => setSearchQuery(e.target.value)}
                className="w-full pl-9 pr-3 py-2 rounded-xl border border-slate-200 text-xs font-semibold outline-none focus:border-sky-500"
              />
            </div>
          </div>
        )}

        {/* Body */}
        <div className="p-6 overflow-y-auto flex-1 space-y-3 bg-slate-50/50">
          {activeTab === 'joint' &&
            library.byJoint.map((cat) => {
              const isOpen = !!expandedJoints[cat.category];
              const isIntro = !cat.groups && cat.items;
              if (isIntro) {
                return (
                  <div
                    key={cat.category}
                    className="p-3.5 rounded-xl bg-sky-50 border border-sky-200 text-sky-900"
                  >
                    <p className="text-xs font-black uppercase tracking-wide">{cat.category}</p>
                    {cat.items?.map((it) => (
                      <p key={it} className="text-[11px] font-semibold text-sky-700 mt-0.5">
                        {it}
                      </p>
                    ))}
                  </div>
                );
              }
              return (
                <div
                  key={cat.category}
                  className="rounded-2xl border border-slate-200 bg-white shadow-sm overflow-hidden"
                >
                  <button
                    type="button"
                    onClick={() => toggleJoint(cat.category)}
                    className="w-full px-4 py-3 flex items-center justify-between bg-slate-50 hover:bg-slate-100 text-left"
                  >
                    <span className="text-xs font-black text-slate-800 uppercase tracking-wide">
                      {cat.category}
                    </span>
                    {isOpen ? (
                      <ChevronDown className="w-4 h-4 text-slate-500" />
                    ) : (
                      <ChevronRight className="w-4 h-4 text-slate-500" />
                    )}
                  </button>
                  {isOpen && cat.groups && (
                    <div className="p-4 grid grid-cols-1 md:grid-cols-2 gap-4">
                      {cat.groups.map((grp) => (
                        <div key={grp.label} className="space-y-1.5">
                          <p className="text-[11px] font-black uppercase tracking-wider text-sky-700 border-b border-slate-100 pb-1">
                            {grp.label}
                          </p>
                          <div className="space-y-1">
                            {grp.items.map((item) => {
                              const checkKey = `${cat.category} — ${item}`;
                              return (
                                <label
                                  key={checkKey}
                                  className="flex items-start gap-2 text-xs font-medium text-slate-700 cursor-pointer hover:text-slate-900"
                                >
                                  <input
                                    type="checkbox"
                                    checked={!!checkedItems[item]}
                                    onChange={() => toggleChecked(item)}
                                    className="mt-0.5 rounded border-slate-300 text-sky-600 focus:ring-sky-500"
                                  />
                                  <span>{item}</span>
                                </label>
                              );
                            })}
                          </div>
                        </div>
                      ))}
                    </div>
                  )}
                </div>
              );
            })}

          {activeTab === 'condition' &&
            library.byCondition.map((cat) => {
              const isOpen = !!expandedConditions[cat.category];
              const isIntro = !cat.groups && cat.items;
              if (isIntro) {
                return (
                  <div
                    key={cat.category}
                    className="p-3.5 rounded-xl bg-sky-50 border border-sky-200 text-sky-900"
                  >
                    <p className="text-xs font-black uppercase tracking-wide">{cat.category}</p>
                    {cat.items?.map((it) => (
                      <p key={it} className="text-[11px] font-semibold text-sky-700 mt-0.5">
                        {it}
                      </p>
                    ))}
                  </div>
                );
              }
              return (
                <div
                  key={cat.category}
                  className={`rounded-2xl border shadow-sm p-4 bg-white space-y-3 ${
                    cat.red_flag ? 'border-rose-300 bg-rose-50/40' : 'border-slate-200'
                  }`}
                >
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="flex items-center gap-2">
                      {cat.red_flag && <AlertTriangle className="w-4 h-4 text-rose-600" />}
                      <h4
                        className={`text-sm font-black ${
                          cat.red_flag ? 'text-rose-700' : 'text-slate-900'
                        }`}
                      >
                        {cat.category}
                      </h4>
                    </div>
                    <div className="flex items-center gap-2">
                      <button
                        type="button"
                        onClick={() => toggleCondition(cat.category)}
                        className="px-3 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-bold"
                      >
                        {isOpen ? 'Hide Details' : 'View Details'}
                      </button>
                      <button
                        type="button"
                        onClick={() => handleInsertProtocol(cat)}
                        className="px-3 py-1 rounded-lg bg-[#005af5] hover:bg-blue-700 text-white text-[11px] font-black"
                      >
                        {mode === 'exercises' ? 'Insert bundle' : 'Insert protocol'}
                      </button>
                    </div>
                  </div>
                  {cat.groups && !isOpen && (
                    <p className="text-xs text-slate-500">
                      {cat.groups
                        .map((g) => `${g.label} (${g.items.length})`)
                        .join(' · ')}
                    </p>
                  )}
                  {cat.groups && isOpen && (
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-3 pt-2 border-t border-slate-100">
                      {cat.groups.map((g) => (
                        <div key={g.label} className="space-y-1">
                          <p className="text-[11px] font-black uppercase text-slate-600">{g.label}</p>
                          <ul className="list-disc pl-4 space-y-0.5 text-xs text-slate-700">
                            {g.items.map((it) => (
                              <li key={it}>{it}</li>
                            ))}
                          </ul>
                        </div>
                      ))}
                    </div>
                  )}
                </div>
              );
            })}

          {activeTab === 'search' && (
            <div className="space-y-1.5">
              {!searchQuery.trim() ? (
                <p className="text-xs text-slate-500 text-center py-8">
                  Type keywords above to search across all anatomical regions and condition protocols.
                </p>
              ) : flatSearchHits.length === 0 ? (
                <p className="text-xs text-slate-500 text-center py-8">
                  No matches found for &ldquo;{searchQuery}&rdquo;.
                </p>
              ) : (
                flatSearchHits.map((hit, idx) => (
                  <button
                    key={`${hit.ctx}-${hit.text}-${idx}`}
                    type="button"
                    onClick={() => {
                      onInsertText(`• ${hit.text}`);
                      onClose();
                    }}
                    className="w-full text-left p-3 rounded-xl bg-white border border-slate-200 hover:border-sky-400 hover:bg-sky-50/40 flex items-center justify-between gap-3 transition"
                  >
                    <div>
                      <p className="text-xs font-bold text-slate-800">{hit.text}</p>
                      <p className="text-[11px] text-slate-500">
                        {hit.kind} · {hit.ctx}
                        {hit.sub ? ` › ${hit.sub}` : ''}
                      </p>
                    </div>
                    <span className="text-[10px] font-black text-sky-700 bg-sky-100 px-2 py-0.5 rounded-lg shrink-0">
                      + Append
                    </span>
                  </button>
                ))
              )}
            </div>
          )}
        </div>
      </div>
    </div>
  );
};

