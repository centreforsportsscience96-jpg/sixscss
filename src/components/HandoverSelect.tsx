import React, { useMemo } from 'react';
import { useAuth } from '../context/AuthContext';
import { handoverChoices } from '../lib/handover';
import { useSpecialistStaff } from '../lib/useSpecialistStaff';

interface HandoverSelectProps {
  id?: string;
  /** The chosen colleague's name */
  value: string;
  onChange: (name: string) => void;
  required?: boolean;
  className?: string;
}

export const NO_HANDOVER = 'No one available';

/** Who takes over during leave: only colleagues of the signed-in person's own department or team. */
export const HandoverSelect: React.FC<HandoverSelectProps> = ({ id, value, onChange, required, className }) => {
  const { user, role, usersList } = useAuth();
  const { staffList, loaded, failed } = useSpecialistStaff();
  const { people, fallback } = useMemo(
    () => handoverChoices({ id: String(user?.id || ''), role }, usersList, staffList),
    [user?.id, role, usersList, staffList]
  );
  const ready = loaded && !failed;

  return (
    <>
      <select id={id} required={required} disabled={!ready && !failed} value={value} onChange={(e) => onChange(e.target.value)} className={className}>
        <option value="">{ready || failed ? '-- Select Staff Member --' : 'Loading…'}</option>
        {ready &&
          people.map((p) => {
            const name = p.full_name || p.username;
            return <option key={p.id} value={name}>{name} ({p.role})</option>;
          })}
        {(failed || (ready && fallback)) && <option value={NO_HANDOVER}>{NO_HANDOVER}</option>}
      </select>
      {(failed || (ready && fallback)) && (
        <p className="mt-1 text-xs text-slate-600">
          {failed
            ? 'Your department colleagues could not be loaded. Refresh the page to try again.'
            : people.length > 0
              ? 'No one else is in your department or team, so the people who approve leave are shown.'
              : 'No one else is in your department or team.'}
        </p>
      )}
    </>
  );
};
