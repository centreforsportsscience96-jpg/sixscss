import { useCallback, useEffect, useMemo, useState } from 'react';
import { useAuth } from '../context/AuthContext';
import { SpecialistDepartmentMapping, SpecialistStaff } from '../types';
import { apiGetTableResult } from './db';
import { loadSpecialistDepartmentMappings } from './departmentManagement';
import { buildSpecialistList } from './staffDepartments';
import { isSupabaseConfigured } from './supabase';

/** Specialists with their real staff ids and departments, shared by every screen that books or assigns them. */
export function useSpecialistStaff() {
  const { usersList } = useAuth();
  const [staffRows, setStaffRows] = useState<any[]>([]);
  const [mappings, setMappings] = useState<SpecialistDepartmentMapping[]>([]);
  const [loaded, setLoaded] = useState(false);
  const [failed, setFailed] = useState(false);

  const reload = useCallback(async () => {
    const [staffRes, nextMappings] = await Promise.all([
      apiGetTableResult<any>('staff', { orderBy: 'id', ascending: true }),
      loadSpecialistDepartmentMappings(),
    ]);
    if (staffRes.success) setStaffRows(staffRes.data || []);
    setFailed(isSupabaseConfigured && !staffRes.success);
    setMappings(nextMappings);
    setLoaded(true);
  }, []);

  useEffect(() => {
    void reload().catch((err) => console.warn('Specialist list load notice:', err));
  }, [reload]);

  const staffList = useMemo<SpecialistStaff[]>(
    () => buildSpecialistList(staffRows, usersList, mappings),
    [staffRows, usersList, mappings]
  );

  return { staffList, staffRows, mappings, loaded, failed, reload };
}
