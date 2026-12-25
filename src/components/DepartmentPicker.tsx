import React from 'react';
import { Department } from '../types';

export interface DepartmentSelection {
  ids: number[];
  primaryId: number;
  /** Departments they head. Leave out where HODs are not chosen, and the HOD boxes are hidden. */
  hodIds?: number[];
}

export const EMPTY_DEPARTMENT_SELECTION: DepartmentSelection = { ids: [], primaryId: 0 };

interface DepartmentPickerProps {
  departments: Department[];
  value: DepartmentSelection;
  onChange: (next: DepartmentSelection) => void;
  required?: boolean;
}

/** Tick one or more departments and mark one as primary. */
export const DepartmentPicker: React.FC<DepartmentPickerProps> = ({ departments, value, onChange, required }) => {
  const options = departments.filter(
    (d) => d.is_active !== false && String(d.name || '').trim().toLowerCase() !== 'it support'
  );

  const toggle = (id: number, checked: boolean) => {
    const ids = checked ? [...value.ids, id] : value.ids.filter((d) => d !== id);
    onChange({
      ids,
      primaryId: ids.includes(value.primaryId) ? value.primaryId : ids[0] || 0,
      hodIds: value.hodIds?.filter((d) => ids.includes(d))
    });
  };

  return (
    <fieldset>
      <legend className="block text-slate-500 text-sm mb-2">
        Departments {required ? <span className="text-rose-500">*</span> : '(optional)'}
      </legend>
      <div className="flex flex-wrap gap-2">
        {options.map((d) => {
          const id = Number(d.id);
          const checked = value.ids.includes(id);
          return (
            <div
              key={id}
              className={`flex items-center gap-2 px-3 py-2 rounded-lg border text-sm ${
                checked ? 'border-blue-300 bg-blue-50 text-blue-900' : 'border-slate-200 bg-white text-slate-600'
              }`}
            >
              <label className="flex items-center gap-2 cursor-pointer">
                <input
                  type="checkbox"
                  checked={checked}
                  onChange={(e) => toggle(id, e.target.checked)}
                  className="rounded text-blue-500"
                />
                {d.name}
              </label>
              {checked &&
                (value.primaryId === id ? (
                  <span className="px-1.5 py-0.5 rounded bg-blue-200 text-blue-900 text-[10px] font-bold">Primary</span>
                ) : (
                  <button
                    type="button"
                    onClick={() => onChange({ ...value, primaryId: id })}
                    className="text-[10px] font-bold text-blue-600 hover:underline"
                  >
                    Make primary
                  </button>
                ))}
              {checked && value.hodIds && (
                <label className="flex items-center gap-1 pl-2 border-l border-blue-200 text-xs font-bold text-amber-800 cursor-pointer">
                  <input
                    type="checkbox"
                    aria-label={`Head of ${d.name}`}
                    checked={value.hodIds.includes(id)}
                    onChange={(e) =>
                      onChange({
                        ...value,
                        hodIds: e.target.checked ? [...value.hodIds!, id] : value.hodIds!.filter((h) => h !== id)
                      })
                    }
                    className="rounded text-amber-500"
                  />
                  HOD
                </label>
              )}
            </div>
          );
        })}
      </div>
      <p className="text-xs text-slate-400 mt-1.5">
        They can be booked under every department ticked. Their dashboard opens on the primary one.
        {value.hodIds && ' A HOD can see every patient and report of that department.'}
      </p>
    </fieldset>
  );
};
