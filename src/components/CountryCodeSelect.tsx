import React, { useState, useMemo, useRef, useEffect } from 'react';
import { ChevronDown, Search, X, Check } from 'lucide-react';
import { ALL_COUNTRY_CODES, CountryCodeOption } from '../lib/countryCodes';

interface CountryCodeSelectProps {
  iso: string;
  dialCode: string;
  onChange: (option: CountryCodeOption) => void;
  buttonClassName?: string;
}

export const CountryCodeSelect: React.FC<CountryCodeSelectProps> = ({
  iso,
  dialCode,
  onChange,
  buttonClassName = '',
}) => {
  const [open, setOpen] = useState(false);
  const [searchQuery, setSearchQuery] = useState('');
  const containerRef = useRef<HTMLDivElement | null>(null);

  const filteredCountries = useMemo(() => {
    const q = searchQuery.trim().toLowerCase();
    if (!q) return ALL_COUNTRY_CODES;
    const strippedQ = q.replace(/^\+/, '');
    return ALL_COUNTRY_CODES.filter((c) => {
      const codeNorm = c.dialCode.toLowerCase();
      return (
        c.name.toLowerCase().includes(q) ||
        c.iso.toLowerCase().includes(q) ||
        codeNorm.includes(q) ||
        codeNorm.replace(/[^0-9]/g, '').includes(strippedQ)
      );
    });
  }, [searchQuery]);

  useEffect(() => {
    if (!open) return;
    const handleClickOutside = (event: MouseEvent) => {
      if (containerRef.current && !containerRef.current.contains(event.target as Node)) {
        setOpen(false);
      }
    };
    const handleEscape = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        setOpen(false);
      }
    };
    document.addEventListener('mousedown', handleClickOutside);
    document.addEventListener('keydown', handleEscape);
    return () => {
      document.removeEventListener('mousedown', handleClickOutside);
      document.removeEventListener('keydown', handleEscape);
    };
  }, [open]);

  return (
    <div ref={containerRef} className="relative shrink-0">
      <button
        type="button"
        onClick={() => setOpen((prev) => !prev)}
        aria-expanded={open}
        aria-haspopup="listbox"
        title="Select country calling code"
        className={`h-full px-3 py-2.5 bg-slate-100 hover:bg-slate-200/70 border border-slate-300 rounded-xl text-xs font-bold text-[#0a192f] flex items-center gap-1.5 outline-none focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5] transition ${buttonClassName}`}
      >
        <span>{dialCode}</span>
        <ChevronDown
          className={`w-3.5 h-3.5 text-slate-500 transition-transform duration-150 ${
            open ? 'rotate-180' : ''
          }`}
        />
      </button>

      {open && (
        <div className="absolute left-0 top-full mt-1.5 w-72 z-50 bg-white border border-slate-200 rounded-2xl shadow-xl overflow-hidden animate-in fade-in zoom-in-95 duration-150">
          <div className="p-2 border-b border-slate-100 bg-slate-50/70">
            <div className="relative flex items-center">
              <Search className="w-3.5 h-3.5 text-slate-400 absolute left-3 pointer-events-none" />
              <input
                type="text"
                autoFocus
                value={searchQuery}
                onChange={(e) => setSearchQuery(e.target.value)}
                placeholder="Search country or code (e.g. +91, US)..."
                className="w-full pl-8 pr-8 py-2 bg-white border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 placeholder-slate-400 outline-none focus:ring-2 focus:ring-blue-500/30 focus:border-blue-500"
              />
              {searchQuery && (
                <button
                  type="button"
                  onClick={() => setSearchQuery('')}
                  className="absolute right-2.5 text-slate-400 hover:text-slate-600"
                  aria-label="Clear country search"
                >
                  <X className="w-3.5 h-3.5" />
                </button>
              )}
            </div>
          </div>

          <div role="listbox" className="max-h-56 overflow-y-auto divide-y divide-slate-100 custom-scrollbar">
            {filteredCountries.length > 0 ? (
              filteredCountries.map((country) => {
                const isSelected = iso === country.iso;
                return (
                  <button
                    key={country.iso}
                    type="button"
                    role="option"
                    aria-selected={isSelected}
                    onClick={() => {
                      onChange(country);
                      setOpen(false);
                      setSearchQuery('');
                    }}
                    className={`w-full px-3.5 py-2 text-left text-xs font-semibold flex items-center justify-between gap-2 transition ${
                      isSelected
                        ? 'bg-blue-50 text-blue-900'
                        : 'hover:bg-slate-50 text-slate-800'
                    }`}
                  >
                    <span className="truncate">
                      {country.name}{' '}
                      <span className="text-slate-400 font-normal">({country.iso})</span>
                    </span>
                    <span className="flex items-center gap-1.5 shrink-0 font-bold text-slate-600">
                      <span>{country.dialCode}</span>
                      {isSelected && <Check className="w-3.5 h-3.5 text-blue-600" />}
                    </span>
                  </button>
                );
              })
            ) : (
              <div className="px-4 py-6 text-center text-xs text-slate-400 font-medium">
                No matching countries found.
              </div>
            )}
          </div>
        </div>
      )}
    </div>
  );
};
