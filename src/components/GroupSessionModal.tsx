import React, { useMemo, useState } from 'react';
import { X } from 'lucide-react';
import { bookGroupSession, groupBookingProblem } from '../lib/groupSessions';
import { localToday } from '../lib/closedDays';
import { staffWorksInDepartment } from '../lib/staffDepartments';
import { useClosedDays } from '../lib/useClosedDays';
import { SpecialistStaff } from '../types';
import { ClosedDayNotice } from './ClosedDayNotice';

interface GroupSessionModalProps {
  patients: any[];
  departments: { id: number; name: string }[];
  staff: SpecialistStaff[];
  /** A specialist books only for themselves */
  ownStaffId?: number;
  /** IT Support may book a specialist who is not In Office today */
  canOverride: boolean;
  initialDate: string;
  onClose: () => void;
  onBooked: (message: string) => void;
}

const inputClass = 'mt-1 block w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800 outline-none focus:ring-2 focus:ring-blue-500';
const labelClass = 'block text-2xs font-bold text-slate-600';

export const GroupSessionModal: React.FC<GroupSessionModalProps> = ({
  patients, departments, staff, ownStaffId, canOverride, initialDate, onClose, onBooked,
}) => {
  const [title, setTitle] = useState('');
  const [departmentId, setDepartmentId] = useState(Number(departments[0]?.id) || 0);
  const [staffId, setStaffId] = useState(ownStaffId || 0);
  const [date, setDate] = useState(initialDate);
  const [time, setTime] = useState('09:00');
  const [location, setLocation] = useState('High Performance Centre');
  const [capacity, setCapacity] = useState(8);
  const [members, setMembers] = useState<Array<{ id: number; name: string }>>([]);
  const [search, setSearch] = useState('');
  const [overrideReason, setOverrideReason] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const { closedMessage } = useClosedDays();
  const closed = closedMessage(date);
  const today = localToday();

  const specialists = staff.filter(
    (s) => s.is_active !== false && s.has_staff_record !== false && staffWorksInDepartment(s, departmentId) && (!ownStaffId || s.id === ownStaffId)
  );
  const matches = useMemo(() => {
    const q = search.trim().toLowerCase();
    if (q.length < 2) return [];
    return patients
      .filter((p) => Number(p.id) > 0 && !members.some((m) => m.id === Number(p.id)))
      .filter((p) => `${p.full_name || ''} ${p.phone || ''} ${p.athlete_uid || ''}`.toLowerCase().includes(q))
      .slice(0, 12);
  }, [search, patients, members]);

  const booking = { title, departmentId, staffId, date, time, patientIds: members.map((m) => m.id), capacity, location, overrideReason };

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    const problem = closed || groupBookingProblem(booking);
    if (problem) {
      setError(problem);
      return;
    }
    setBusy(true);
    setError(null);
    const res = await bookGroupSession(booking);
    setBusy(false);
    if (res.error) {
      setError(res.error);
      return;
    }
    const lead = specialists.find((s) => s.id === staffId)?.full_name || 'the specialist';
    onBooked(`Group session booked with ${lead} for ${members.length} patient${members.length === 1 ? '' : 's'}.`);
    onClose();
  };

  return (
    <div className="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
      <div role="dialog" aria-modal="true" aria-label="Book a group session" className="bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl space-y-4 max-h-[90vh] overflow-y-auto">
        <div className="flex items-center justify-between border-b border-slate-100 pb-3">
          <h3 className="font-extrabold text-sm text-slate-900">Book a group session</h3>
          <button type="button" aria-label="Close" disabled={busy} onClick={onClose} className="text-slate-500 hover:text-slate-700">
            <X className="w-5 h-5" />
          </button>
        </div>

        <form onSubmit={handleSubmit} className="space-y-3 text-xs">
          <label className={labelClass}>
            Title (optional)
            <input type="text" maxLength={100} placeholder="For example: Sprint drills" value={title} onChange={(e) => setTitle(e.target.value)} className={inputClass} />
          </label>

          <div>
            <label className={labelClass}>
              Patients ({members.length} of {capacity || 0})
              <input type="text" autoComplete="off" placeholder="Type a name, phone or ID (min. 2 letters)" value={search} onChange={(e) => setSearch(e.target.value)} className={inputClass} />
            </label>
            {search.trim().length >= 2 && (
              <ul className="mt-1 max-h-40 overflow-y-auto rounded-xl border border-slate-200 divide-y divide-slate-100">
                {matches.length === 0 && <li className="px-3 py-2 text-slate-500">No patient found.</li>}
                {matches.map((p) => (
                  <li key={p.id}>
                    <button
                      type="button"
                      onClick={() => {
                        setMembers((prev) => [...prev, { id: Number(p.id), name: p.full_name }]);
                        setSearch('');
                      }}
                      className="w-full px-3 py-2 text-left text-slate-800 hover:bg-blue-50"
                    >
                      {p.full_name} <span className="text-slate-500">{p.athlete_uid}</span>
                    </button>
                  </li>
                ))}
              </ul>
            )}
            {members.length > 0 && (
              <div className="mt-2 flex flex-wrap gap-2">
                {members.map((m) => (
                  <span key={m.id} className="inline-flex items-center gap-1.5 rounded-full border border-blue-200 bg-blue-50 px-3 py-1 font-semibold text-blue-700">
                    {m.name}
                    <button type="button" aria-label={`Remove ${m.name}`} onClick={() => setMembers((prev) => prev.filter((x) => x.id !== m.id))}>
                      <X className="w-3 h-3" />
                    </button>
                  </span>
                ))}
              </div>
            )}
          </div>

          <div className="grid grid-cols-2 gap-3">
            <label className={labelClass}>
              Department
              <select
                value={departmentId}
                onChange={(e) => {
                  setDepartmentId(Number(e.target.value));
                  if (!ownStaffId) setStaffId(0);
                }}
                className={inputClass}
              >
                {departments.map((d) => (
                  <option key={d.id} value={d.id}>{d.name}</option>
                ))}
              </select>
            </label>
            <label className={labelClass}>
              Specialist
              <select value={staffId} onChange={(e) => setStaffId(Number(e.target.value))} className={inputClass}>
                <option value={0}>{specialists.length ? 'Choose a specialist' : 'No specialist in this department'}</option>
                {specialists.map((s) => (
                  <option key={s.id} value={s.id}>{s.full_name}</option>
                ))}
              </select>
            </label>
            <label className={labelClass}>
              Date
              <input type="date" min={today} value={date} onChange={(e) => setDate(e.target.value)} className={inputClass} />
            </label>
            <label className={labelClass}>
              Time
              <input type="time" value={time} onChange={(e) => setTime(e.target.value)} className={inputClass} />
            </label>
            <label className={labelClass}>
              Maximum patients
              <input type="number" min={1} max={200} value={capacity || ''} onChange={(e) => setCapacity(Number(e.target.value))} className={inputClass} />
            </label>
            <label className={labelClass}>
              Location
              <input type="text" maxLength={200} value={location} onChange={(e) => setLocation(e.target.value)} className={inputClass} />
            </label>
          </div>

          {canOverride && date === today && (
            <label className={labelClass}>
              Reason, only if the specialist is not In Office today
              <input type="text" maxLength={300} value={overrideReason} onChange={(e) => setOverrideReason(e.target.value)} className={inputClass} />
            </label>
          )}

          <ClosedDayNotice message={closed} />
          {error && error !== closed && (
            <p role="alert" className="rounded-xl border border-red-200 bg-red-50 px-4 py-3 font-semibold text-red-700">{error}</p>
          )}

          <div className="flex justify-end gap-2 pt-2 border-t border-slate-100">
            <button type="button" disabled={busy} onClick={onClose} className="px-4 py-2 bg-slate-100 text-slate-700 font-bold rounded-xl hover:bg-slate-200">
              Close
            </button>
            <button type="submit" disabled={busy || Boolean(closed)} className="px-4 py-2 bg-blue-600 text-white font-bold rounded-xl hover:bg-blue-700 disabled:opacity-50">
              {busy ? 'Booking…' : 'Book group session'}
            </button>
          </div>
        </form>
      </div>
    </div>
  );
};
