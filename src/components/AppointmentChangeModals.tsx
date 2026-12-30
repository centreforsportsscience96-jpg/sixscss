import React, { useEffect, useState } from 'react';
import { X } from 'lucide-react';
import { AppointmentRef, changeSpecialist, loadSpecialistChoices, SpecialistChoice } from '../lib/appointmentChanges';

export const showDate = (date: string) =>
  date
    ? new Date(`${date.slice(0, 10)}T00:00:00`).toLocaleDateString('en-GB', { weekday: 'short', day: '2-digit', month: 'short', year: 'numeric' })
    : '—';

export const Shell: React.FC<{ title: string; onClose: () => void; busy?: boolean; children: React.ReactNode }> = ({ title, onClose, busy = false, children }) => {
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => e.key === 'Escape' && !busy && onClose();
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [busy, onClose]);
  return (
    <div className="fixed inset-0 z-[60] flex items-center justify-center bg-slate-900/60 p-4">
      <div role="dialog" aria-modal="true" aria-label={title} className="w-full max-w-lg max-h-[90vh] overflow-y-auto rounded-2xl bg-white p-6 shadow-2xl space-y-4">
        <div className="flex items-center justify-between border-b border-slate-100 pb-3">
          <h3 className="text-base font-black text-slate-900">{title}</h3>
          <button type="button" aria-label="Close" disabled={busy} onClick={onClose} className="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100">
            <X className="w-5 h-5" />
          </button>
        </div>
        {children}
      </div>
    </div>
  );
};

const Summary: React.FC<{ appointment: AppointmentRef }> = ({ appointment }) => (
  <div className="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-xs text-slate-600">
    <p className="text-sm font-bold text-slate-900">{appointment.patient}</p>
    <p className="mt-0.5">
      {showDate(appointment.date)}, {appointment.time.slice(0, 5)} · {appointment.department}
    </p>
    <p className="mt-0.5">Specialist: {appointment.specialist || 'not assigned'}</p>
  </div>
);

export const ErrorNote: React.FC<{ message: string | null }> = ({ message }) =>
  message ? (
    <p role="alert" className="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-xs font-semibold text-red-700">{message}</p>
  ) : null;

export const inputClass = 'mt-1 block w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs text-slate-700 outline-none focus:ring-2 focus:ring-blue-500';
export const plainButton = 'px-4 py-2 rounded-xl border border-slate-200 text-xs font-bold text-slate-600 hover:bg-slate-50 disabled:opacity-50';

interface ChangeSpecialistModalProps {
  appointment: AppointmentRef;
  /** Given when the department may be corrected too */
  departments?: { id: number; name: string }[];
  onClose: () => void;
  onDone: (message: string, change: { staffId: number; specialist: string }) => void;
}

export const ChangeSpecialistModal: React.FC<ChangeSpecialistModalProps> = ({ appointment, departments, onClose, onDone }) => {
  const [departmentId, setDepartmentId] = useState<number | null>(appointment.departmentId);
  const [choices, setChoices] = useState<SpecialistChoice[] | null>(null);
  const [staffId, setStaffId] = useState<number | null>(null);
  const [reason, setReason] = useState('');
  const [override, setOverride] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    let active = true;
    setChoices(null);
    setStaffId(null);
    setOverride(false);
    setError(null);
    if (!departmentId) {
      setChoices([]);
      return;
    }
    void loadSpecialistChoices(appointment.id, departmentId).then((res) => {
      if (!active) return;
      setChoices(res.data || []);
      setError(res.error);
    });
    return () => {
      active = false;
    };
  }, [appointment.id, departmentId]);

  const chosen = choices?.find((c) => c.staff_id === staffId);
  const needsOverride = Boolean(chosen?.warning);
  const ready = Boolean(chosen) && reason.trim().length >= 3 && (!needsOverride || override) && !busy;

  const handleSave = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!ready || !chosen) return;
    setBusy(true);
    setError(null);
    const res = await changeSpecialist(appointment, { staffId: chosen.staff_id, departmentId, reason: reason.trim(), override });
    setBusy(false);
    if (res.error) setError(res.error);
    else {
      onDone(`${appointment.patient} is now with ${chosen.full_name}.`, { staffId: chosen.staff_id, specialist: chosen.full_name });
      onClose();
    }
  };

  return (
    <Shell title="Change specialist" onClose={onClose} busy={busy}>
      <form onSubmit={handleSave} className="space-y-4">
        <Summary appointment={appointment} />

        {departments && (
          <label className="block text-xs font-bold text-slate-700">
            Department
            <select value={departmentId ?? ''} onChange={(e) => setDepartmentId(Number(e.target.value) || null)} className={inputClass}>
              <option value="">Choose a department</option>
              {departments.map((d) => (
                <option key={d.id} value={d.id}>{d.name}</option>
              ))}
            </select>
          </label>
        )}

        <fieldset>
          <legend className="text-xs font-bold text-slate-700">New specialist</legend>
          <div className="mt-1 max-h-56 overflow-y-auto divide-y divide-slate-100 rounded-xl border border-slate-200">
            {choices === null ? (
              <p className="px-3 py-3 text-xs text-slate-500">Loading…</p>
            ) : choices.length === 0 ? (
              <p className="px-3 py-3 text-xs text-slate-500">
                {error ? 'The specialists could not be loaded.' : departmentId ? 'No specialist works in this department.' : 'Choose a department first.'}
              </p>
            ) : (
              choices.map((c) => {
                const disabled = Boolean(c.blocked);
                return (
                  <label key={c.staff_id} className={`flex items-center gap-3 px-3 py-2.5 text-xs ${disabled ? 'cursor-not-allowed bg-slate-50 text-slate-500' : 'cursor-pointer text-slate-800 hover:bg-blue-50'}`}>
                    <input
                      type="radio"
                      name="specialist"
                      disabled={disabled}
                      checked={staffId === c.staff_id}
                      onChange={() => {
                        setStaffId(c.staff_id);
                        setOverride(false);
                      }}
                    />
                    <span className="flex-1 font-semibold">{c.full_name}</span>
                    <span className={c.blocked ? 'text-red-700' : c.warning ? 'text-amber-700' : 'text-emerald-700'}>
                      {c.blocked || c.warning || 'Available'}
                    </span>
                  </label>
                );
              })
            )}
          </div>
        </fieldset>

        {needsOverride && (
          <label className="flex items-start gap-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs font-semibold text-amber-800">
            <input type="checkbox" checked={override} onChange={(e) => setOverride(e.target.checked)} className="mt-0.5" />
            {chosen?.full_name} is not In Office now. Assign anyway as an IT Support override. This will be recorded.
          </label>
        )}

        <label className="block text-xs font-bold text-slate-700">
          Reason
          <input type="text" value={reason} maxLength={300} onChange={(e) => setReason(e.target.value)} placeholder="For example: wrongly allocated" className={inputClass} />
        </label>

        <ErrorNote message={error} />
        <div className="flex justify-end gap-2">
          <button type="button" disabled={busy} onClick={onClose} className={plainButton}>Close</button>
          <button type="submit" disabled={!ready} className="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-xs font-bold text-white disabled:opacity-50">
            {busy ? 'Saving…' : 'Change specialist'}
          </button>
        </div>
      </form>
    </Shell>
  );
};

interface CancelAppointmentModalProps {
  appointment: AppointmentRef;
  /** Cancels and returns an error message, or null when it worked */
  onConfirm: (reason: string) => Promise<string | null>;
  /** A whole group session: how many patients are booked in it */
  groupSize?: number;
  onClose: () => void;
}

export const CancelAppointmentModal: React.FC<CancelAppointmentModalProps> = ({ appointment, onConfirm, groupSize, onClose }) => {
  const isGroup = groupSize !== undefined;
  const [reason, setReason] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const handleCancel = async (e: React.FormEvent) => {
    e.preventDefault();
    if (reason.trim().length < 3 || busy) return;
    setBusy(true);
    setError(null);
    const message = await onConfirm(reason.trim());
    setBusy(false);
    if (message) setError(message);
    else onClose();
  };

  return (
    <Shell title={isGroup ? 'Cancel this group session?' : 'Cancel this appointment?'} onClose={onClose} busy={busy}>
      <form onSubmit={handleCancel} className="space-y-4">
        <Summary appointment={appointment} />
        <p className="text-xs text-slate-600">{isGroup ? `The appointments of all ${groupSize} patients in this group are cancelled too. ` : ''}The slot becomes free and it stays in the list as Cancelled. This cannot be undone.</p>
        <label className="block text-xs font-bold text-slate-700">
          Reason
          <input type="text" autoFocus value={reason} maxLength={300} onChange={(e) => setReason(e.target.value)} placeholder="For example: booked by mistake" className={inputClass} />
        </label>
        <ErrorNote message={error} />
        <div className="flex justify-end gap-2">
          <button type="button" disabled={busy} onClick={onClose} className={plainButton}>{isGroup ? 'Keep group session' : 'Keep appointment'}</button>
          <button type="submit" disabled={busy || reason.trim().length < 3} className="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-xs font-bold text-white disabled:opacity-50">
            {busy ? 'Cancelling…' : isGroup ? 'Cancel group session' : 'Cancel appointment'}
          </button>
        </div>
      </form>
    </Shell>
  );
};
