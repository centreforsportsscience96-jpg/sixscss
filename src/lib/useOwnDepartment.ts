import { useMemo } from 'react';
import { useAuth } from '../context/AuthContext';
import { departmentIdsOf } from './handover';
import { useSpecialistStaff } from './useSpecialistStaff';

/** The signed-in person's departments, or their role. Saved with a leave request, so approvers see the real one. */
export function useOwnDepartment(): string {
  const { user, role, departmentsList } = useAuth();
  const { staffList } = useSpecialistStaff();
  return useMemo(() => {
    if (/^(IT Support|Admin|Admin\/Frontdesk|Frontdesk|Front Desk)$/.test(role)) return role;
    const ids = departmentIdsOf(String(user?.id || ''), staffList);
    return ids.map((id) => departmentsList.find((d) => Number(d.id) === id)?.name).filter(Boolean).join(', ') || role;
  }, [role, user?.id, staffList, departmentsList]);
}
