import React, { useState } from 'react';
import { X } from 'lucide-react';
import {
  ALL_PAIN_REGION_NAMES,
  ANTERIOR_PAIN_REGIONS,
  PAIN_SEVERITY_COLORS,
  POSTERIOR_PAIN_REGIONS
} from '../../lib/physioConstants';

interface PhysioBodyPainMapProps {
  scores: Record<string, number>;
  onChange?: (nextScores: Record<string, number>) => void;
  readOnly?: boolean;
  compactForPrint?: boolean;
}

export const PhysioBodyPainMap: React.FC<PhysioBodyPainMapProps> = ({
  scores,
  onChange,
  readOnly = false,
  compactForPrint = false
}) => {
  const [selectedRegionId, setSelectedRegionId] = useState<string | null>(null);

  const sortedEntries = Object.entries(scores)
    .filter(([, sev]) => Number(sev) > 0)
    .sort((a, b) => Number(b[1]) - Number(a[1]));

  const handleSelectRegion = (id: string) => {
    if (readOnly) return;
    setSelectedRegionId(id);
  };

  const handleSeverityChange = (sev: number) => {
    if (readOnly || !selectedRegionId || !onChange) return;
    const next = { ...scores };
    if (sev <= 0) {
      delete next[selectedRegionId];
    } else {
      next[selectedRegionId] = sev;
    }
    onChange(next);
  };

  const handleRemoveRegion = (id: string) => {
    if (readOnly || !onChange) return;
    const next = { ...scores };
    delete next[id];
    if (selectedRegionId === id) setSelectedRegionId(null);
    onChange(next);
  };

  const renderSvg = (regions: typeof ANTERIOR_PAIN_REGIONS, label: string) => (
    <div className="flex flex-col items-center">
      <p className="text-[11px] font-black uppercase tracking-wider text-slate-600 mb-2">{label}</p>
      <div
        className={`w-full ${
          compactForPrint ? 'max-w-[180px]' : 'max-w-[230px]'
        } rounded-xl border border-slate-200 bg-slate-50/70 p-2`}
      >
        <svg viewBox="0 0 300 650" xmlns="http://www.w3.org/2000/svg" className="w-full h-auto drop-shadow-sm">
          {regions.map((region) => {
            const sev = Number(scores[region.id] || 0);
            const isSelected = !readOnly && selectedRegionId === region.id;
            const fill = sev > 0 ? PAIN_SEVERITY_COLORS[Math.min(10, Math.max(1, sev))] : '#e5e7eb';
            return (
              <path
                key={region.id}
                id={compactForPrint ? `print-${region.id}` : region.id}
                d={region.d}
                fill={fill}
                stroke={isSelected ? '#0ea5e9' : '#94a3b8'}
                strokeWidth={isSelected ? 4 : 2.5}
                className={readOnly ? '' : 'cursor-pointer transition-colors hover:stroke-slate-700'}
                onClick={() => handleSelectRegion(region.id)}
              >
                <title>
                  {region.name}
                  {sev > 0 ? ` (${sev}/10)` : ''}
                </title>
              </path>
            );
          })}
        </svg>
      </div>
    </div>
  );

  if (compactForPrint) {
    return (
      <div className="grid grid-cols-2 gap-6 items-start">
        {renderSvg(ANTERIOR_PAIN_REGIONS, 'Anterior (Front)')}
        {renderSvg(POSTERIOR_PAIN_REGIONS, 'Posterior (Back)')}
      </div>
    );
  }

  const selectedSeverity = selectedRegionId ? Number(scores[selectedRegionId] || 0) : 0;

  return (
    <div className="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
      <div className="lg:col-span-7 grid grid-cols-2 gap-4 bg-white rounded-xl border border-slate-200 p-4">
        {renderSvg(ANTERIOR_PAIN_REGIONS, 'Anterior (Front)')}
        {renderSvg(POSTERIOR_PAIN_REGIONS, 'Posterior (Back)')}
      </div>

      <div className="lg:col-span-5 space-y-4">
        {/* Selection Pain Details Panel */}
        <div className="rounded-xl border border-slate-200 bg-slate-50/80 p-4 space-y-3">
          <div className="flex items-center justify-between">
            <h5 className="text-xs font-black uppercase tracking-wider text-slate-700">Pain Details</h5>
            {selectedRegionId && (
              <span className="text-xs font-black text-sky-700 bg-sky-100 px-2 py-0.5 rounded-full">
                {ALL_PAIN_REGION_NAMES[selectedRegionId] || selectedRegionId}
              </span>
            )}
          </div>

          {selectedRegionId ? (
            <div className="space-y-2.5">
              <div className="flex items-center justify-between text-xs font-bold text-slate-600">
                <span>Region Severity (0–10)</span>
                <span className="font-black text-slate-900">{selectedSeverity}/10</span>
              </div>
              <input
                type="range"
                min={0}
                max={10}
                step={1}
                disabled={readOnly}
                value={selectedSeverity}
                onChange={(e) => handleSeverityChange(Number(e.target.value))}
                className="w-full accent-rose-600"
              />
              <div className="flex justify-between text-[10px] font-bold text-slate-400">
                {[0, 2, 4, 6, 8, 10].map((tick) => (
                  <span key={tick}>{tick}</span>
                ))}
              </div>
            </div>
          ) : (
            <p className="text-xs text-slate-500 italic">
              {readOnly
                ? 'Pain map regions marked on assessment.'
                : 'Click any anatomical region on the Anterior or Posterior diagram to set pain severity (0–10).'}
            </p>
          )}
        </div>

        {/* Recorded Pain Regions List */}
        <div className="rounded-xl border border-slate-200 bg-slate-50/80 p-4 space-y-2.5">
          <div className="flex items-center justify-between">
            <h5 className="text-xs font-black uppercase tracking-wider text-slate-700">Recorded Pain Regions</h5>
            <span className="text-[11px] font-bold text-slate-500">{sortedEntries.length} marked</span>
          </div>
          {sortedEntries.length === 0 ? (
            <p className="text-xs text-slate-400 italic py-2 text-center">No regions marked yet.</p>
          ) : (
            <ul className="space-y-1.5 max-h-60 overflow-y-auto pr-1">
              {sortedEntries.map(([id, sev]) => {
                const level = Math.min(10, Math.max(0, Number(sev)));
                return (
                  <li
                    key={id}
                    className="flex items-center justify-between py-2 px-3 rounded-lg bg-white border border-slate-100 shadow-sm cursor-pointer hover:border-sky-300"
                    onClick={() => handleSelectRegion(id)}
                  >
                    <span className="font-medium text-slate-700 text-xs">
                      {ALL_PAIN_REGION_NAMES[id] || id}
                    </span>
                    <div className="flex items-center gap-2">
                      <span className="text-[10px] font-semibold text-slate-500 uppercase tracking-wide">
                        Lvl {level}
                      </span>
                      <div
                        className="w-3.5 h-3.5 rounded-full border border-slate-300"
                        style={{ backgroundColor: PAIN_SEVERITY_COLORS[level] || '#e5e7eb' }}
                      />
                      {!readOnly && (
                        <button
                          type="button"
                          onClick={(e) => {
                            e.stopPropagation();
                            handleRemoveRegion(id);
                          }}
                          className="ml-1 text-slate-400 hover:text-rose-500"
                          title="Remove Region"
                        >
                          <X className="w-3.5 h-3.5" />
                        </button>
                      )}
                    </div>
                  </li>
                );
              })}
            </ul>
          )}
        </div>
      </div>
    </div>
  );
};

