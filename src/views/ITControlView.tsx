import React, { useEffect, useMemo, useState } from 'react';
import {
  CheckCircle2,
  AlertCircle,
  Download,
  Plus,
  RotateCcw,
  ShieldCheck,
  Terminal,
  Trash2,
  UserPlus,
  X,
} from 'lucide-react';
import { normalizeSystemRole, useAuth } from '../context/AuthContext';
import { loadAuditLogs, logAuditEvent } from '../lib/auditLogger';
import { apiGetTableResult, apiInsertRecord, apiUpdateRecord, authFetch } from '../lib/db';
import { isClinicalSpecialistRole, isSupabaseConfigured } from '../lib/supabase';
import { roleRequiresDepartment } from '../lib/staffDepartments';
import { useSpecialistStaff } from '../lib/useSpecialistStaff';
import { saveSpecialistDepartments } from '../lib/departmentManagement';
import { hodDepartmentIds } from '../lib/specialistScope';
import { DepartmentPicker, DepartmentSelection, EMPTY_DEPARTMENT_SELECTION } from '../components/DepartmentPicker';
import { SpecialistStaff, SystemAuditLog } from '../types';

const LEGACY_IT_PERMISSIONS: Array<{ id: string; label: string }> = [
  { id: 'appointment_requests', label: 'Booked Appointments' },
  { id: 'centre_head', label: 'Centre Head' },
  { id: 'counsellor', label: 'Counsellor' },
  { id: 'internship_coordinator', label: 'Internship Co-ordinator Role' },
  { id: 'mentor', label: 'Mentor' },
  { id: 'people_allocated_to_department', label: 'People Allocated to the Department' },
];

/** Per-user permissions live in public.user_permissions (legacy user_permissions), via /api/permissions. */
async function fetchPermissionMap(): Promise<Record<string, string[]> | null> {
  try {
    const res = await authFetch('/api/permissions');
    const data = await res.json().catch(() => null);
    return res.ok && data?.success ? (data.map as Record<string, string[]>) : null;
  } catch {
    return null;
  }
}

async function savePermissionsFor(userId: string, permissions: string[]): Promise<{ success: boolean; message?: string }> {
  try {
    const res = await authFetch(`/api/permissions/${encodeURIComponent(userId)}`, {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ permissions }),
    });
    const data = await res.json().catch(() => null);
    return { success: Boolean(res.ok && data?.success), message: data?.message };
  } catch (err: any) {
    return { success: false, message: err?.message || 'Could not reach the server.' };
  }
}

interface StoppedSessionQueueRow {
  id: number;
  registration_id: number;
  athlete_name: string;
  original_appointment_date: string;
  original_appointment_time: string;
  flagged_by_staff_id: number;
  appointment_status: string;
  created_at: string;
}

interface PackageRecord {
  id: number;
  name: string;
  display_name: string;
  price: number;
  duration_info: string;
  category: string;
  is_active?: boolean;
}

interface ActiveLoginRow {
  id: string;
  full_name: string;
  username: string;
  role: string;
  total_seconds: number;
  first_seen_at: string;
  last_seen_at: string;
}

function formatSlotDateLabel(dateStr: string): string {
  if (!dateStr || dateStr === '0000-00-00') return 'Not on file';
  const parsed = new Date(`${dateStr.slice(0, 10)}T00:00:00`);
  if (isNaN(parsed.getTime())) return dateStr;
  return parsed.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
}

function formatSlotTimeLabel(dateStr: string, timeStr: string): string {
  if (!timeStr || timeStr === '00:00:00') return '';
  if (/\b(am|pm)\b/i.test(timeStr)) return timeStr;
  const baseDate = dateStr && dateStr !== '0000-00-00' ? dateStr.slice(0, 10) : new Date().toISOString().slice(0, 10);
  const parsed = new Date(`${baseDate}T${timeStr}`);
  if (isNaN(parsed.getTime())) return timeStr;
  return parsed.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit', hour12: true });
}

function formatUsageHms(seconds: number): string {
  const safe = Math.max(0, Math.floor(seconds || 0));
  const h = Math.floor(safe / 3600);
  const m = Math.floor((safe % 3600) / 60);
  const s = safe % 60;
  return `${h} h ${m} m ${s} s`;
}

export const ITControlView: React.FC = () => {
  const {
    user,
    role,
    usersList,
    rolesList,
    branchesList,
    departmentsList,
    createUser,
    updateUser,
    deleteUser,
  } = useAuth();

  const [mainTab, setMainTab] = useState<'users' | 'packages' | 'logs'>('users');
  const [logSubTab, setLogSubTab] = useState<'diagnostic' | 'active_login'>('diagnostic');

  const [successMsg, setSuccessMsg] = useState('');
  const [errorMsg, setErrorMsg] = useState('');

  // Role options combining legacy PHP $roles_for_select + active custom roles
  const systemRoleOptions = useMemo(() => {
    const baseOptions: Array<{ value: string; label: string }> = [
      { value: 'Super Admin', label: 'Super Admin' },
      { value: 'IT Support', label: 'IT Support' },
      { value: 'Admin', label: 'Admin' },
      { value: 'Specialist', label: 'Specialist' },
      { value: 'Centre Head', label: 'Centre Head' },
      { value: 'Frontdesk', label: 'Frontdesk' },
      { value: 'Department Head', label: 'Department Head' },
      { value: 'Athlete', label: 'Athlete' },
      { value: 'Visitor', label: 'Visitor' },
      { value: 'Coach', label: 'Coach' },
      { value: 'Accountant', label: 'Accountant' },
      { value: 'Director', label: 'Director' },
      { value: 'Intern Coordinator', label: 'Intern Coordinator' },
      { value: 'Interns', label: 'Interns' },
    ];
    const seen = new Set(baseOptions.map((o) => o.value.toLowerCase()));
    for (const r of rolesList || []) {
      if (r.is_active === false) continue;
      const canonical = normalizeSystemRole(r.id);
      if (!seen.has(canonical.toLowerCase())) {
        seen.add(canonical.toLowerCase());
        baseOptions.push({ value: canonical, label: r.label || canonical });
      }
    }
    return baseOptions;
  }, [rolesList]);

  // User permissions map stored per user ID
  const [userPermissionsMap, setUserPermissionsMap] = useState<Record<string, string[]>>({});

  // Stopped sessions recovery queue
  const [stoppedQueue, setStoppedQueue] = useState<StoppedSessionQueueRow[]>([]);
  const [revokingRegId, setRevokingRegId] = useState<number | null>(null);

  // Create new user inline form (legacy it_dashboard.php lines 519-556)
  const [newUserName, setNewUserName] = useState('');
  const [newUserEmail, setNewUserEmail] = useState('');
  const [newUserRole, setNewUserRole] = useState('Specialist');
  const [newUserBranchId, setNewUserBranchId] = useState<number>(branchesList[0]?.id || 1);
  const [newUserPassword, setNewUserPassword] = useState('');
  const [newUserPerms, setNewUserPerms] = useState<string[]>([]);
  const [newUserDepts, setNewUserDepts] = useState(EMPTY_DEPARTMENT_SELECTION);
  const [isCreatingUser, setIsCreatingUser] = useState(false);
  // Shown beside the Create user button: the page banner is far above this form.
  const [createResult, setCreateResult] = useState<{ ok: boolean; text: string } | null>(null);

  // All users filter & search (legacy lines 558-616 & 856-884)
  const [roleFilter, setRoleFilter] = useState('');
  const [userSearch, setUserSearch] = useState('');
  const [updatingRoleUserId, setUpdatingRoleUserId] = useState<string | null>(null);

  // Modals: Reset password, Edit permissions, Package Add/Edit
  const [resetPwdModal, setResetPwdModal] = useState<{ userId: string; username: string } | null>(null);
  const [resetPwdValue, setResetPwdValue] = useState('');
  const { staffList, mappings, loaded: staffLoaded, failed: staffFailed, reload: reloadStaff } = useSpecialistStaff();
  const staffByAccount = useMemo(() => new Map(staffList.map((s) => [s.account_id, s])), [staffList]);
  const [editDeptModal, setEditDeptModal] = useState<{
    staff: SpecialistStaff;
    label: string;
    role: string;
    value: DepartmentSelection;
  } | null>(null);
  const [savingDepts, setSavingDepts] = useState(false);
  const [editDeptError, setEditDeptError] = useState('');
  const [editPermModal, setEditPermModal] = useState<{ userId: string; label: string; perms: string[] } | null>(null);

  // Master Data (Packages) state
  const [packagesList, setPackagesList] = useState<PackageRecord[]>([]);
  const [packageModal, setPackageModal] = useState<{
    id: number;
    name: string;
    display_name: string;
    price: string;
    duration_info: string;
    category: string;
  } | null>(null);

  // Diagnostic Logs & Active Login state
  const [auditLogs, setAuditLogs] = useState<SystemAuditLog[]>([]);
  const [usageDateFilter, setUsageDateFilter] = useState(() => new Date().toISOString().slice(0, 10));
  const [appliedUsageDate, setAppliedUsageDate] = useState(() => new Date().toISOString().slice(0, 10));
  const [attendanceRows, setAttendanceRows] = useState<any[]>([]);

  const clearFeedback = () => {
    setSuccessMsg('');
    setErrorMsg('');
  };

  const getEffectivePermsForUser = (u: { id: string; centre_head_permission?: boolean }): string[] => {
    const stored = userPermissionsMap[u.id];
    if (Array.isArray(stored)) return stored;
    const derived: string[] = [];
    if (u.centre_head_permission) derived.push('centre_head');
    return derived;
  };

  const persistUserPerms = async (userId: string, perms: string[]) => {
    const res = await savePermissionsFor(userId, perms);
    if (res.success) setUserPermissionsMap((prev) => ({ ...prev, [userId]: perms }));
    return res;
  };

  const loadRevokeQueue = async () => {
    const [rqRes, regRes] = await Promise.all([
      apiGetTableResult<any>('reschedule_queue', { orderBy: 'created_at', ascending: true }),
      apiGetTableResult<any>('registrations'),
    ]);
    if (!rqRes.success) return;
    const regMap = new Map<number, any>((regRes.data || []).map((r: any) => [Number(r.id), r]));
    const rows: StoppedSessionQueueRow[] = (rqRes.data || [])
      .filter((rq: any) => String(rq.status || '').toLowerCase() === 'pending' && rq.reason === 'session_stopped')
      .map((rq: any) => {
        const reg = regMap.get(Number(rq.registration_id));
        return {
          id: Number(rq.id),
          registration_id: Number(rq.registration_id),
          athlete_name: reg?.full_name || rq.athlete_name || 'Athlete',
          original_appointment_date: String(rq.original_appointment_date || ''),
          original_appointment_time: String(rq.original_appointment_time || ''),
          flagged_by_staff_id: Number(rq.flagged_by_staff_id || 0),
          appointment_status: String(reg?.appointment_status || ''),
          created_at: String(rq.created_at || '—'),
        };
      });
    setStoppedQueue(rows);
  };

  const loadPackages = async () => {
    const pkgRes = await apiGetTableResult<any>('packages', { orderBy: 'id', ascending: true });
    if (pkgRes.success) {
      setPackagesList(
        (pkgRes.data || []).map((p: any) => ({
          id: Number(p.id),
          name: p.name || '',
          display_name: p.display_name || p.name || 'Package',
          price: Number(p.price || 0),
          duration_info: p.duration_info || '',
          category: p.category || '',
          is_active: p.is_active !== false,
        }))
      );
    }
  };

  useEffect(() => {
    let active = true;
    const bootstrap = async () => {
      const [permsSetting, logs, attRes] = await Promise.all([
        fetchPermissionMap(),
        loadAuditLogs(50),
        apiGetTableResult<any>('staff_attendance', { orderBy: 'created_at', ascending: false }),
      ]);
      if (!active) return;
      if (permsSetting) setUserPermissionsMap(permsSetting);
      setAuditLogs(logs);
      if (attRes.success) setAttendanceRows(attRes.data || []);
      await Promise.all([loadRevokeQueue(), loadPackages()]);
    };
    void bootstrap();
    return () => {
      active = false;
    };
  }, []);

  // Legacy revoke_stopped_session.php logic
  const handleRevokeStoppedSession = async (row: StoppedSessionQueueRow) => {
    clearFeedback();
    if (!confirm('Revoke this stopped session and restore the original slot?')) return;

    setRevokingRegId(row.registration_id);
    try {
      if (row.appointment_status.toLowerCase() !== 'stopped') {
        setErrorMsg('Session is no longer in stopped state.');
        return;
      }
      const origDate = row.original_appointment_date.trim();
      const origTime = row.original_appointment_time.trim();
      if (row.flagged_by_staff_id <= 0 || !origDate || origDate === '0000-00-00' || !origTime || origTime === '00:00:00') {
        setErrorMsg('Missing original slot details; cannot restore automatically.');
        return;
      }

      const regRes = await apiGetTableResult<any>('registrations');
      if (regRes.success) {
        const conflict = (regRes.data || []).find(
          (r: any) =>
            Number(r.id) !== row.registration_id &&
            Number(r.allotted_staff_id) === row.flagged_by_staff_id &&
            String(r.appointment_date || '').slice(0, 10) === origDate.slice(0, 10) &&
            String(r.appointment_time || '').slice(0, 5) === origTime.slice(0, 5) &&
            String(r.appointment_status || '').toLowerCase() === 'allotted'
        );
        if (conflict) {
          setErrorMsg('Original slot is now occupied. Please reschedule manually.');
          return;
        }
      }

      const updReg = await apiUpdateRecord('registrations', row.registration_id, {
        appointment_status: 'Allotted',
        appointment_date: origDate,
        appointment_time: origTime,
        allotted_staff_id: row.flagged_by_staff_id,
      });
      if (!updReg.success) {
        setErrorMsg(updReg.error || 'Could not restore session.');
        return;
      }

      await apiUpdateRecord('reschedule_queue', row.id, {
        status: 'resolved',
        resolved_at: new Date().toISOString(),
      });

      setStoppedQueue((prev) => prev.filter((item) => item.id !== row.id));
      setSuccessMsg(`Stopped session revoked and original slot restored for ${row.athlete_name}.`);
    } finally {
      setRevokingRegId(null);
    }
  };

  // Create new user (legacy lines 519-556 + Supabase persistence)
  const handleCreateUserSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    clearFeedback();
    setCreateResult(null);
    const showError = (text: string) => setCreateResult({ ok: false, text });
    const showSuccess = (text: string) => setCreateResult({ ok: true, text });

    const fullName = newUserName.trim();
    const emailInput = newUserEmail.trim();
    if (!fullName || !emailInput || !newUserRole || !newUserPassword) {
      showError('Fill Name, Email, Role, and Password.');
      return;
    }
    // A plain username (no @) gets our own domain; either way the result must be a real address.
    const email = (emailInput.includes('@') ? emailInput : `${emailInput}@sixscss.com`).toLowerCase();
    if (!/^[a-z0-9._%+-]+@[a-z0-9-]+(\.[a-z0-9-]+)+$/.test(email)) {
      showError(`"${emailInput}" is not a valid email. Type a full email with no spaces, like name@gmail.com.`);
      return;
    }
    if (newUserPassword.trim().length < 6) {
      showError('Password must be at least 6 characters long.');
      return;
    }
    const isClinical = isClinicalSpecialistRole(newUserRole);
    if (roleRequiresDepartment(newUserRole) && newUserDepts.ids.length === 0) {
      showError(`Choose at least one department for this ${newUserRole}.`);
      return;
    }

    setIsCreatingUser(true);
    try {
      const branch = branchesList.find((b) => b.id === Number(newUserBranchId)) || branchesList[0];
      const centreHeadEnabled = newUserPerms.includes('centre_head') || newUserRole === 'Centre Head';

      const res = await createUser({
        username: emailInput,
        email,
        full_name: fullName,
        role: newUserRole,
        password: newUserPassword.trim(),
        branch_id: branch?.id || 1,
        branch_name: branch?.name || 'Bengaluru - Main High Performance Centre',
        is_active: true,
        is_locked: false,
        centre_head_permission: centreHeadEnabled,
        department_ids: isClinical ? newUserDepts.ids : [],
        primary_department_id: isClinical ? newUserDepts.primaryId : undefined,
      });

      if (!res.success || !res.user) {
        showError(res.message || 'Could not create user.');
        return;
      }

      if (newUserPerms.length > 0) {
        const permRes = await persistUserPerms(res.user.id, newUserPerms);
        if (!permRes.success) {
          showError(`User created, but permissions were not saved: ${permRes.message || 'unknown error'}`);
          return;
        }
      }

      if (res.warning) showError(res.warning);
      else showSuccess(`User created: ${fullName} (${res.user.email || emailInput}) as ${newUserRole}.`);
      setNewUserDepts(EMPTY_DEPARTMENT_SELECTION);
      void reloadStaff();
      setNewUserName('');
      setNewUserEmail('');
      setNewUserRole('Specialist');
      setNewUserPassword('');
      setNewUserPerms([]);
    } finally {
      setIsCreatingUser(false);
    }
  };

  const handleRoleChange = async (userId: string, nextRole: string) => {
    clearFeedback();
    const targetUser = usersList.find((u) => u.id === userId);
    if (!targetUser || !nextRole || targetUser.role === nextRole) return;

    const prevRole = targetUser.role;
    setUpdatingRoleUserId(userId);
    try {
      const res = await updateUser(userId, {
        role: nextRole,
        ...(nextRole === 'Centre Head' ? { centre_head_permission: true } : {}),
      });
      if (!res.success) {
        setErrorMsg(res.message || `Failed to update ${targetUser.full_name}'s role.`);
        return;
      }

      const log = await logAuditEvent({
        actor_id: user?.id ?? null,
        actor_name: user?.full_name || 'IT Support',
        actor_role: role,
        action_type: 'specialist_profile_edited',
        affected_record_type: 'user_account',
        affected_record_id: userId,
        previous_value: { role: prevRole },
        new_value: { role: nextRole },
        reason: `System role changed for ${targetUser.full_name} (@${targetUser.username}) from ${prevRole} to ${nextRole}`,
      });
      setAuditLogs((prev) => [log, ...prev]);
      void reloadStaff();
      setSuccessMsg(`Role updated for ${targetUser.full_name}: ${prevRole} -> ${nextRole}.`);
    } finally {
      setUpdatingRoleUserId(null);
    }
  };

  const handleBranchChange = async (userId: string, branchId: number) => {
    clearFeedback();
    const targetBranch = branchesList.find((b) => b.id === branchId);
    const targetUser = usersList.find((u) => u.id === userId);
    if (!targetBranch || !targetUser) return;

    const res = await updateUser(userId, {
      branch_id: targetBranch.id,
      branch_name: targetBranch.name,
    });
    if (!res.success) {
      setErrorMsg(res.message || 'Could not update assigned branch.');
      return;
    }
    setSuccessMsg(`Assigned ${targetUser.full_name} to ${targetBranch.branch_code} - ${targetBranch.city}.`);
  };

  const handleResetPasswordSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!resetPwdModal) return;
    clearFeedback();

    if (resetPwdValue.trim().length < 6) {
      setErrorMsg('Provide a password of at least 6 characters.');
      return;
    }

    const res = await updateUser(resetPwdModal.userId, { password: resetPwdValue.trim() });
    if (!res.success) {
      setErrorMsg(res.message || 'Could not reset password.');
      return;
    }
    setSuccessMsg(`Password reset for user ${resetPwdModal.username}.`);
    setResetPwdModal(null);
    setResetPwdValue('');
  };

  const handleSuspendToggle = async (targetUser: { id: string; full_name: string; is_locked?: boolean }) => {
    clearFeedback();
    if (!confirm('Suspend or activate this user?')) return;
    const nextLocked = !targetUser.is_locked;
    const res = await updateUser(targetUser.id, { is_locked: nextLocked });
    if (!res.success) {
      setErrorMsg(res.message || 'Could not update suspension status.');
      return;
    }
    setSuccessMsg(nextLocked ? `User suspended: ${targetUser.full_name}.` : `User activated: ${targetUser.full_name}.`);
  };

  const handleSavePermissions = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!editPermModal) return;
    clearFeedback();

    const res = await persistUserPerms(editPermModal.userId, editPermModal.perms);
    if (res.success) {
      // Keep the in-memory user list in step (the database syncs the centre-head flag itself).
      await updateUser(editPermModal.userId, {
        centre_head_permission: editPermModal.perms.includes('centre_head'),
      });
    }

    if (!res.success) {
      setErrorMsg(res.message || 'Could not save permissions.');
      return;
    }

    setSuccessMsg(`Permissions saved for ${editPermModal.label}.`);
    setEditPermModal(null);
  };

  const handleSaveDepartments = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!editDeptModal || savingDepts) return;
    clearFeedback();
    setEditDeptError('');
    const { staff, label, value } = editDeptModal;
    if (roleRequiresDepartment(editDeptModal.role) && value.ids.length === 0) {
      setEditDeptError('Choose at least one department.');
      return;
    }

    setSavingDepts(true);
    try {
      // Needed to tell IT which bookings are left behind when a department is removed
      const removing = (staff.mapped_department_ids || []).some((id) => !value.ids.includes(id));
      const sessionsRes = removing ? await apiGetTableResult<any>('session_allocations') : null;
      const { affectedUpcomingCount } = await saveSpecialistDepartments({
        staff,
        department_ids: value.ids,
        primary_department_id: value.primaryId,
        hod_department_ids: value.hodIds,
        departments: departmentsList,
        allSessions: sessionsRes?.data || [],
        actor_name: user?.full_name || role,
        actor_role: role,
      });
      setEditDeptModal(null);
      setSuccessMsg(
        `Departments saved for ${label}.` +
          (affectedUpcomingCount > 0
            ? ` ${affectedUpcomingCount} upcoming appointment(s) in a removed department are still booked with them and may need reassigning.`
            : '') +
          (sessionsRes && !sessionsRes.success ? ' Upcoming appointments could not be checked.' : '')
      );
    } catch (err: any) {
      setEditDeptError(err?.message || 'Could not save the departments.');
    } finally {
      await reloadStaff().catch(() => undefined);
      setSavingDepts(false);
    }
  };

  const handleDeleteAccount = (userId: string, fullName: string) => {
    clearFeedback();
    if (!confirm(`Are you sure you want to remove user account "${fullName}"?`)) return;
    deleteUser(userId);
    setSuccessMsg(`Removed user account: ${fullName}.`);
  };

  const handleSavePackage = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!packageModal) return;
    clearFeedback();

    const displayName = packageModal.display_name.trim();
    if (!displayName) {
      setErrorMsg('Display name required.');
      return;
    }

    const slug =
      packageModal.name.trim() ||
      displayName
        .replace(/[^a-zA-Z0-9]+/g, '_')
        .replace(/^_|_$/g, '');

    const payload = {
      name: slug,
      display_name: displayName,
      price: Number(packageModal.price) || 0,
      duration_info: packageModal.duration_info.trim() || null,
      category: packageModal.category.trim() || null,
    };

    if (packageModal.id > 0) {
      const upd = await apiUpdateRecord('packages', packageModal.id, payload);
      if (!upd.success) {
        setErrorMsg(upd.error || 'Could not update package.');
        return;
      }
      setSuccessMsg('Package updated.');
    } else {
      const ins = await apiInsertRecord('packages', payload);
      if (!ins.success) {
        setErrorMsg(ins.error || 'Could not add package.');
        return;
      }
      setSuccessMsg('Package added.');
    }

    setPackageModal(null);
    await loadPackages();
  };

  const handleExportPackagesCsv = () => {
    const header = 'Display Name,Slug Name,Price,Duration,Category\n';
    const body = packagesList
      .map((p) =>
        [p.display_name, p.name, p.price, p.duration_info || '', p.category || '']
          .map((v) => `"${String(v).replace(/"/g, '""')}"`)
          .join(',')
      )
      .join('\n');
    const blob = new Blob([header + body], { type: 'text/csv;charset=utf-8;' });
    const link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = `Packages_Pricing_${new Date().toISOString().slice(0, 10)}.csv`;
    link.click();
  };

  // Filtered & sorted users list matching legacy lines 240 & 856-880
  const filteredUsers = useMemo(() => {
    const roleQ = roleFilter.trim().toLowerCase();
    const searchQ = userSearch.trim().toLowerCase();

    return [...usersList]
      .filter((u) => {
        const uRole = String(u.role || '').toLowerCase();
        let roleMatch = !roleQ || uRole === roleQ;
        if (!roleMatch && (roleQ === 'admin' || roleQ === 'frontdesk' || roleQ === 'admin/frontdesk')) {
          if (uRole === 'admin' || uRole === 'frontdesk' || uRole === 'admin/frontdesk' || uRole === 'admin / frontdesk') {
            roleMatch = true;
          }
        }
        const searchTarget = `${u.full_name || ''} ${u.username || ''} ${u.email || ''}`.toLowerCase();
        const searchMatch = !searchQ || searchTarget.includes(searchQ);
        return roleMatch && searchMatch;
      })
      .sort((a, b) => {
        const rCmp = String(a.role || '').localeCompare(String(b.role || ''));
        if (rCmp !== 0) return rCmp;
        return String(a.username || '').localeCompare(String(b.username || ''));
      });
  }, [usersList, roleFilter, userSearch]);

  // Active login rows matching legacy lines 329-347 & 657-691
  const activeLoginRows = useMemo<ActiveLoginRow[]>(() => {
    const allowedRoles = new Set([
      'super admin',
      'it support',
      'admin',
      'specialist',
      'admin/frontdesk',
      'department head',
      'frontdesk',
      'centre head',
    ]);
    return usersList
      .filter((u) => allowedRoles.has(normalizeSystemRole(u.role).toLowerCase()) || allowedRoles.has(String(u.role || '').toLowerCase()))
      .map((u) => {
        const dayRecords = attendanceRows.filter((att: any) => {
          const attDate = String(att.attendance_date || att.created_at || '').slice(0, 10);
          const sameUser =
            String(att.user_id || '') === String(u.id) ||
            String(att.staff_name || '').toLowerCase() === String(u.full_name || '').toLowerCase();
          return sameUser && attDate === appliedUsageDate;
        });

        let totalSecs = 0;
        let firstSeen = '';
        let lastSeen = '';
        if (dayRecords.length > 0) {
          const rec = dayRecords[0];
          const logs = Array.isArray(rec.logs) ? rec.logs : [];
          if (rec.clock_in || rec.created_at) {
            firstSeen = String(rec.clock_in || rec.created_at).replace('T', ' ').slice(0, 19);
          }
          if (rec.clock_out || rec.updated_at) {
            lastSeen = String(rec.clock_out || rec.updated_at).replace('T', ' ').slice(0, 19);
          }
          if (firstSeen && lastSeen) {
            const diff = Math.floor((new Date(lastSeen).getTime() - new Date(firstSeen).getTime()) / 1000);
            if (!isNaN(diff) && diff > 0) totalSecs = diff;
          } else if (logs.length > 0) {
            totalSecs = logs.length * 900;
          }
        }

        const roleDisp = u.role === 'Admin/Frontdesk' ? 'Admin / Frontdesk' : u.role;
        return {
          id: u.id,
          full_name: u.full_name || u.username,
          username: u.username || u.email,
          role: roleDisp,
          total_seconds: totalSecs,
          first_seen_at: firstSeen || '—',
          last_seen_at: lastSeen || '—',
        };
      });
  }, [usersList, attendanceRows, appliedUsageDate]);

  return (
    <div className="space-y-6">
      {/* Header matching legacy-php/it_dashboard.php Systems Hub */}
      <div className="bg-white/90 backdrop-blur-md border border-slate-200/80 rounded-2xl px-6 py-4 flex flex-wrap justify-between items-center gap-4 shadow-2xs">
        <div>
          <h1 className="text-xl md:text-2xl font-black text-slate-900 tracking-tight">Systems Hub</h1>
          <p className="text-xs md:text-sm font-medium text-slate-500 mt-0.5">
            Lifecycle distribution, permissions, and infrastructure metrics.
          </p>
        </div>

        <div className="flex flex-wrap gap-2 items-center">
          <button
            type="button"
            onClick={() => setMainTab('users')}
            className={`px-4 py-2 rounded-xl font-bold text-xs uppercase tracking-widest transition-all ${mainTab === 'users'
              ? 'bg-[#0a192f] text-white shadow-sm'
              : 'bg-white/80 text-slate-500 hover:bg-white border border-slate-200'
              }`}
          >
            User &amp; Access
          </button>
          <button
            type="button"
            onClick={() => setMainTab('packages')}
            className={`px-4 py-2 rounded-xl font-bold text-xs uppercase tracking-widest transition-all ${mainTab === 'packages'
              ? 'bg-[#0a192f] text-white shadow-sm'
              : 'bg-white/80 text-slate-500 hover:bg-white border border-slate-200'
              }`}
          >
            Master Data
          </button>
          <button
            type="button"
            onClick={() => setMainTab('logs')}
            className={`px-4 py-2 rounded-xl font-bold text-xs uppercase tracking-widest transition-all ${mainTab === 'logs'
              ? 'bg-[#0a192f] text-white shadow-sm'
              : 'bg-white/80 text-slate-500 hover:bg-white border border-slate-200'
              }`}
          >
            Diagnostic Logs
          </button>
        </div>
      </div>

      {successMsg && (
        <div className="p-4 bg-emerald-50 border border-emerald-300 text-emerald-900 rounded-xl text-sm font-medium flex items-center justify-between gap-3">
          <span className="flex items-center gap-2">
            <CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0" />
            {successMsg}
          </span>
          <button type="button" onClick={() => setSuccessMsg('')} className="text-emerald-700 hover:text-emerald-950">
            <X className="w-4 h-4" />
          </button>
        </div>
      )}

      {errorMsg && (
        <div className="p-4 bg-rose-50 border border-rose-300 text-rose-800 rounded-xl text-sm font-medium flex items-center justify-between gap-3">
          <span className="flex items-center gap-2">
            <AlertCircle className="w-4 h-4 text-rose-600 shrink-0" />
            {errorMsg}
          </span>
          <button type="button" onClick={() => setErrorMsg('')} className="text-rose-700 hover:text-rose-950">
            <X className="w-4 h-4" />
          </button>
        </div>
      )}

      {/* =================================================================== */}
      {/* TAB 1: USER ONBOARDING & ACCESS CONTROL (legacy ?tab=users)         */}
      {/* =================================================================== */}
      {mainTab === 'users' && (
        <div className="space-y-6">
          {/* 1. Revoke Stopped Sessions */}
          <div className="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
            <div className="p-6 border-b border-slate-100 flex items-center justify-between gap-3">
              <div>
                <h2 className="text-lg font-bold text-[#0a192f] flex items-center gap-2">
                  <RotateCcw className="w-4 h-4 text-slate-600" />
                  Revoke Stopped Sessions
                </h2>
                <p className="text-slate-500 text-sm mt-1">
                  IT-only recovery action for sessions incorrectly marked as stopped.
                </p>
              </div>
              <span className="text-xs font-bold text-slate-400">
                {stoppedQueue.length} pending
              </span>
            </div>
            <div className="overflow-x-auto">
              <table className="w-full text-left text-sm">
                <thead className="bg-slate-50/70 text-slate-500 uppercase tracking-wider text-xs">
                  <tr>
                    <th className="p-4 font-medium">Athlete</th>
                    <th className="p-4 font-medium">Original Slot</th>
                    <th className="p-4 font-medium">Queued At</th>
                    <th className="p-4 font-medium text-right">Action</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {stoppedQueue.length > 0 ? (
                    stoppedQueue.map((rr) => {
                      const slotDateLabel = formatSlotDateLabel(rr.original_appointment_date);
                      const slotTimeLabel = formatSlotTimeLabel(rr.original_appointment_date, rr.original_appointment_time);
                      return (
                        <tr key={rr.id} className="hover:bg-slate-50/70">
                          <td className="p-4">
                            <div className="font-semibold text-[#0a192f]">{rr.athlete_name}</div>
                            <div className="text-xs text-slate-400">ID: #{rr.registration_id}</div>
                          </td>
                          <td className="p-4 text-slate-600">
                            {slotDateLabel}
                            {slotTimeLabel && (
                              <>
                                <br />
                                <span className="text-xs">{slotTimeLabel}</span>
                              </>
                            )}
                          </td>
                          <td className="p-4 text-slate-500 whitespace-nowrap">{rr.created_at}</td>
                          <td className="p-4 text-right">
                            <button
                              type="button"
                              disabled={revokingRegId === rr.registration_id}
                              onClick={() => void handleRevokeStoppedSession(rr)}
                              className="bg-emerald-600 hover:bg-emerald-700 disabled:opacity-60 text-white px-4 py-2 rounded-lg text-xs font-bold shadow-sm transition"
                            >
                              {revokingRegId === rr.registration_id ? 'Revoking...' : 'Revoke Stop'}
                            </button>
                          </td>
                        </tr>
                      );
                    })
                  ) : (
                    <tr>
                      <td colSpan={4} className="p-8 text-center text-slate-500">
                        No pending stopped sessions to revoke.
                      </td>
                    </tr>
                  )}
                </tbody>
              </table>
            </div>
          </div>

          {/* Create new user (Full-width Card matching sibling panels) */}
          <div className="w-full bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl p-6">
            <h2 className="text-lg font-bold text-[#0a192f] border-b border-slate-100 pb-2 mb-4 flex items-center gap-2">
              <UserPlus className="w-4 h-4 text-[#005af5]" />
              Create new user
            </h2>
            <form onSubmit={handleCreateUserSubmit} className="space-y-4">
              <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                  <label className="block text-slate-500 text-sm mb-1">Name</label>
                  <input
                    type="text"
                    required
                    value={newUserName}
                    onChange={(e) => setNewUserName(e.target.value)}
                    className="w-full px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] focus:ring-2 focus:ring-blue-500 outline-none text-sm"
                    placeholder="Full name"
                  />
                </div>

                <div>
                  <label className="block text-slate-500 text-sm mb-1">Email (username)</label>
                  <input
                    type="text"
                    required
                    value={newUserEmail}
                    onChange={(e) => setNewUserEmail(e.target.value)}
                    className="w-full px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] focus:ring-2 focus:ring-blue-500 outline-none text-sm"
                    placeholder="user@example.com"
                  />
                </div>
              </div>

              <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                  <label className="block text-slate-500 text-sm mb-1">Role</label>
                  <select
                    required
                    value={newUserRole}
                    onChange={(e) => setNewUserRole(e.target.value)}
                    className="w-full px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] focus:ring-2 focus:ring-blue-500 outline-none text-sm"
                  >
                    {systemRoleOptions.map((opt) => (
                      <option key={opt.value} value={opt.value}>
                        {opt.label}
                      </option>
                    ))}
                  </select>
                </div>

                <div>
                  <label className="block text-slate-500 text-sm mb-1">Branch</label>
                  <select
                    value={newUserBranchId}
                    onChange={(e) => setNewUserBranchId(Number(e.target.value))}
                    className="w-full px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] focus:ring-2 focus:ring-blue-500 outline-none text-sm"
                  >
                    {branchesList.map((b) => (
                      <option key={b.id} value={b.id}>
                        {b.branch_code} - {b.city}
                      </option>
                    ))}
                  </select>
                </div>

                <div>
                  <label className="block text-slate-500 text-sm mb-1">Password</label>
                  <input
                    type="password"
                    required
                    minLength={6}
                    value={newUserPassword}
                    onChange={(e) => setNewUserPassword(e.target.value)}
                    className="w-full px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] focus:ring-2 focus:ring-blue-500 outline-none text-sm"
                    placeholder="••••••••"
                  />
                </div>
              </div>

              {isClinicalSpecialistRole(newUserRole) && (
                <DepartmentPicker
                  departments={departmentsList}
                  value={newUserDepts}
                  onChange={setNewUserDepts}
                  required={roleRequiresDepartment(newUserRole)}
                />
              )}

              <div>
                <label className="block text-slate-500 text-sm mb-2">Permissions</label>
                <div className="flex flex-wrap gap-3">
                  {LEGACY_IT_PERMISSIONS.map((perm) => {
                    const checked = newUserPerms.includes(perm.id);
                    return (
                      <label key={perm.id} className="flex items-center gap-2 text-sm text-slate-600 cursor-pointer">
                        <input
                          type="checkbox"
                          checked={checked}
                          onChange={(e) => {
                            if (e.target.checked) {
                              setNewUserPerms((prev) => [...prev, perm.id]);
                            } else {
                              setNewUserPerms((prev) => prev.filter((id) => id !== perm.id));
                            }
                          }}
                          className="rounded text-blue-500"
                        />
                        {perm.label}
                      </label>
                    );
                  })}
                </div>
              </div>

              <button
                type="submit"
                disabled={isCreatingUser}
                className="px-4 py-2 bg-[#005af5] hover:bg-blue-700 disabled:opacity-60 text-white font-medium rounded-lg transition text-sm"
              >
                {isCreatingUser ? 'Creating...' : 'Create user'}
              </button>
              {createResult && (
                <p
                  role={createResult.ok ? 'status' : 'alert'}
                  className={`px-4 py-3 rounded-lg border text-sm font-medium ${
                    createResult.ok
                      ? 'bg-emerald-50 border-emerald-200 text-emerald-800'
                      : 'bg-rose-50 border-rose-200 text-rose-800'
                  }`}
                >
                  {createResult.text}
                </p>
              )}
            </form>
          </div>

          {/* 4. All users (Filter by Role, Search, Inline Role Selector, Reset Password, Suspend/Activate, Edit Permissions) */}
          <div className="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
            <div className="p-4 border-b border-slate-100">
              <div className="flex items-center justify-between gap-2">
                <h2 className="text-lg font-bold text-[#0a192f]">All users</h2>
                <span className="text-xs font-semibold text-slate-400">
                  {filteredUsers.length} user{filteredUsers.length === 1 ? '' : 's'}
                </span>
              </div>
              <p className="text-slate-500 text-sm mt-1 mb-4">
                Set departments, reset password, suspend, or edit permissions.
              </p>
              <div className="flex flex-wrap items-center gap-4">
                <div className="flex items-center gap-2">
                  <label htmlFor="user-role-filter" className="text-slate-500 text-sm whitespace-nowrap">
                    Role
                  </label>
                  <select
                    id="user-role-filter"
                    value={roleFilter}
                    onChange={(e) => setRoleFilter(e.target.value)}
                    className="px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] focus:ring-2 focus:ring-blue-500 outline-none text-sm"
                  >
                    <option value="">All roles</option>
                    {systemRoleOptions.map((opt) => (
                      <option key={opt.value} value={opt.value}>
                        {opt.label}
                      </option>
                    ))}
                  </select>
                </div>

                <div className="flex items-center gap-2 flex-1 min-w-[200px] max-w-md">
                  <label htmlFor="user-search" className="text-slate-500 text-sm whitespace-nowrap">
                    Search
                  </label>
                  <input
                    id="user-search"
                    type="text"
                    value={userSearch}
                    onChange={(e) => setUserSearch(e.target.value)}
                    placeholder="Search by name or email…"
                    className="flex-1 px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] placeholder-slate-500 focus:ring-2 focus:ring-blue-500 outline-none text-sm"
                  />
                </div>
              </div>
            </div>

            <div className="overflow-x-auto max-h-[420px] overflow-y-auto">
              <table className="w-full text-left text-sm">
                <thead className="bg-slate-50/90 backdrop-blur-sm text-slate-500 uppercase tracking-wider text-xs sticky top-0 z-10 border-b border-slate-200">
                  <tr>
                    <th className="p-3 font-medium">User</th>
                    <th className="p-3 font-medium">Role</th>
                    <th className="p-3 font-medium">Departments</th>
                    <th className="p-3 font-medium">Branch</th>
                    <th className="p-3 font-medium text-right">Actions</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {filteredUsers.map((u) => {
                    const displayName = u.full_name || u.username;
                    const effectivePerms = getEffectivePermsForUser(u);
                    const staff = staffByAccount.get(String(u.id));
                    const staffDepts = departmentsList
                      .filter((d) => staff?.mapped_department_ids?.includes(Number(d.id)))
                      .sort((a, b) => Number(b.id === staff?.primary_department_id) - Number(a.id === staff?.primary_department_id));
                    return (
                      <tr key={u.id} className="hover:bg-slate-50/80">
                        <td className="p-3">
                          <div className="flex items-center gap-2 flex-wrap">
                            <span className="font-medium text-[#0a192f]">{displayName}</span>
                            {u.is_locked && (
                              <span className="text-xs bg-red-100 text-red-700 font-semibold px-2 py-0.5 rounded">
                                Suspended
                              </span>
                            )}
                          </div>
                          <span className="text-slate-500 text-xs">
                            {u.username}{u.email && u.email.toLowerCase() !== String(u.username || '').toLowerCase() ? ` • ${u.email}` : ''}
                          </span>
                        </td>
                        <td className="p-3">
                          <select
                            aria-label={`System role for ${displayName}`}
                            value={u.role}
                            disabled={updatingRoleUserId === u.id}
                            onChange={(e) => void handleRoleChange(u.id, e.target.value)}
                            className="px-2.5 py-1.5 bg-slate-50 border border-slate-300 rounded-lg text-xs font-semibold text-[#0a192f] focus:ring-2 focus:ring-blue-500 outline-none disabled:opacity-60"
                          >
                            {!systemRoleOptions.some((opt) => opt.value === u.role) && u.role && (
                              <option value={u.role}>{u.role}</option>
                            )}
                            {systemRoleOptions.map((opt) => (
                              <option key={opt.value} value={opt.value}>
                                {opt.label}
                              </option>
                            ))}
                          </select>
                        </td>
                        <td className="p-3">
                          {!isClinicalSpecialistRole(u.role) ? (
                            <span className="text-xs text-slate-400">Not needed</span>
                          ) : !staffLoaded ? (
                            <span className="text-xs text-slate-400">Loading…</span>
                          ) : staffFailed ? (
                            <span className="text-xs text-rose-600">Could not load</span>
                          ) : !staff ? (
                            <span className="text-xs text-slate-400">Inactive user</span>
                          ) : (
                            <div className="flex flex-wrap items-center gap-1.5 max-w-xs">
                              {staffDepts.map((d) => (
                                <span
                                  key={d.id}
                                  className="px-2 py-0.5 rounded bg-blue-50 border border-blue-200 text-blue-800 text-xs font-medium"
                                >
                                  {d.name}
                                  {staffDepts.length > 1 && d.id === staff.primary_department_id && ' (primary)'}
                                  {hodDepartmentIds(mappings, staff.id).includes(Number(d.id)) && (
                                    <b className="ml-1 text-amber-700">HOD</b>
                                  )}
                                </span>
                              ))}
                              {staffDepts.length === 0 && (
                                <span className="text-xs font-medium text-amber-700">None: cannot be booked</span>
                              )}
                              <button
                                type="button"
                                aria-label={`Edit departments for ${displayName}`}
                                onClick={() => {
                                  setEditDeptError('');
                                  setEditDeptModal({
                                    staff,
                                    label: displayName,
                                    role: u.role,
                                    value: {
                                      ids: staff.mapped_department_ids || [],
                                      primaryId: staff.primary_department_id,
                                      hodIds: hodDepartmentIds(mappings, staff.id),
                                    },
                                  });
                                }}
                                className="text-xs font-semibold text-blue-600 hover:underline"
                              >
                                {staffDepts.length > 0 ? 'Edit' : 'Add'}
                              </button>
                            </div>
                          )}
                        </td>
                        <td className="p-3">
                          <select
                            aria-label={`Assigned branch for ${displayName}`}
                            value={u.branch_id}
                            onChange={(e) => void handleBranchChange(u.id, Number(e.target.value))}
                            className="px-2.5 py-1.5 bg-slate-50 border border-slate-300 rounded-lg text-xs font-medium text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none"
                          >
                            {branchesList.map((b) => (
                              <option key={b.id} value={b.id}>
                                {b.branch_code} - {b.city}
                              </option>
                            ))}
                          </select>
                        </td>
                        <td className="p-3 text-right whitespace-nowrap space-x-1.5">
                          <button
                            type="button"
                            onClick={() => {
                              setResetPwdModal({ userId: u.id, username: u.username || u.email || displayName });
                              setResetPwdValue('');
                            }}
                            className="text-xs px-2.5 py-1 rounded bg-[#005af5] hover:bg-blue-700 text-white font-medium transition"
                          >
                            Reset password
                          </button>
                          <button
                            type="button"
                            onClick={() => void handleSuspendToggle(u)}
                            className={`text-xs px-2.5 py-1 rounded font-medium transition text-white ${u.is_locked
                              ? 'bg-emerald-600 hover:bg-emerald-700'
                              : 'bg-rose-600 hover:bg-rose-700'
                              }`}
                          >
                            {u.is_locked ? 'Activate' : 'Suspend'}
                          </button>
                          <button
                            type="button"
                            onClick={() =>
                              setEditPermModal({
                                userId: u.id,
                                label: displayName,
                                perms: effectivePerms,
                              })
                            }
                            className="text-xs px-2.5 py-1 rounded bg-blue-600 hover:bg-blue-700 text-white font-medium transition"
                          >
                            Edit permissions
                          </button>
                          {u.id !== '1' && (
                            <button
                              type="button"
                              onClick={() => handleDeleteAccount(u.id, displayName)}
                              title="Delete User Account"
                              className="p-1.5 text-slate-400 hover:text-rose-600 rounded hover:bg-rose-50 transition align-middle"
                            >
                              <Trash2 className="w-3.5 h-3.5" />
                            </button>
                          )}
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
              {filteredUsers.length === 0 && (
                <p className="p-6 text-slate-500 text-sm text-center">No users match the filter.</p>
              )}
            </div>
          </div>
        </div>
      )}

      {/* =================================================================== */}
      {/* TAB 2: MASTER DATA (PACKAGES) (legacy ?tab=packages)                */}
      {/* =================================================================== */}
      {mainTab === 'packages' && (
        <div className="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
          <div className="p-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-4">
            <h2 className="text-lg font-bold text-[#0a192f]">Packages &amp; Pricing</h2>
            <div className="flex items-center gap-2">
              <button
                type="button"
                onClick={handleExportPackagesCsv}
                className="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg font-medium transition inline-flex items-center gap-2 text-sm"
              >
                <Download className="w-4 h-4" />
                Export to Excel
              </button>
              <button
                type="button"
                onClick={() =>
                  setPackageModal({
                    id: 0,
                    name: '',
                    display_name: '',
                    price: '0',
                    duration_info: '',
                    category: '',
                  })
                }
                className="px-4 py-2 bg-[#005af5] hover:bg-blue-700 text-white rounded-lg font-medium transition inline-flex items-center gap-1.5 text-sm"
              >
                <Plus className="w-4 h-4" /> Add package
              </button>
            </div>
          </div>
          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm">
              <thead className="bg-slate-50/70 text-slate-500 uppercase tracking-wider text-xs border-b border-slate-200">
                <tr>
                  <th className="p-3 font-medium">Display name</th>
                  <th className="p-3 font-medium">Name (slug)</th>
                  <th className="p-3 font-medium">Price</th>
                  <th className="p-3 font-medium">Duration</th>
                  <th className="p-3 font-medium">Category</th>
                  <th className="p-3 font-medium text-right">Action</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {packagesList.map((pkg) => (
                  <tr key={pkg.id} className="hover:bg-slate-50/70">
                    <td className="p-3 font-medium text-[#0a192f]">{pkg.display_name}</td>
                    <td className="p-3 text-slate-500">{pkg.name}</td>
                    <td className="p-3 text-slate-700">₹{pkg.price.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</td>
                    <td className="p-3 text-slate-500">{pkg.duration_info || '—'}</td>
                    <td className="p-3 text-slate-500">{pkg.category || '—'}</td>
                    <td className="p-3 text-right">
                      <button
                        type="button"
                        onClick={() =>
                          setPackageModal({
                            id: pkg.id,
                            name: pkg.name,
                            display_name: pkg.display_name,
                            price: String(pkg.price),
                            duration_info: pkg.duration_info || '',
                            category: pkg.category || '',
                          })
                        }
                        className="text-xs px-3 py-1 rounded bg-slate-200 hover:bg-slate-300 text-[#0a192f] font-medium"
                      >
                        Edit
                      </button>
                    </td>
                  </tr>
                ))}
                {packagesList.length === 0 && (
                  <tr>
                    <td colSpan={6} className="p-8 text-center text-slate-500">
                      No packages yet. Add one above.
                    </td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {/* =================================================================== */}
      {/* TAB 3: DIAGNOSTIC LOGS & ACTIVE LOGIN (legacy ?tab=logs)            */}
      {/* =================================================================== */}
      {mainTab === 'logs' && (
        <div className="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
          <div className="p-4 border-b border-slate-100 flex flex-wrap gap-2 items-center">
            <button
              type="button"
              onClick={() => setLogSubTab('diagnostic')}
              className={`px-4 py-2 rounded-xl text-xs font-bold uppercase tracking-wider transition-all ${logSubTab === 'diagnostic'
                ? 'bg-[#0a192f] text-white shadow'
                : 'bg-slate-100 text-slate-600 hover:bg-slate-200'
                }`}
            >
              System Logs &amp; Troubleshooting
            </button>
            <button
              type="button"
              onClick={() => setLogSubTab('active_login')}
              className={`px-4 py-2 rounded-xl text-xs font-bold uppercase tracking-wider transition-all ${logSubTab === 'active_login'
                ? 'bg-[#0a192f] text-white shadow'
                : 'bg-slate-100 text-slate-600 hover:bg-slate-200'
                }`}
            >
              Active Login
            </button>
          </div>

          {logSubTab === 'diagnostic' ? (
            <>
              <div className="p-4 border-b border-slate-100 flex items-center justify-between flex-wrap gap-2">
                <h2 className="text-lg font-bold text-[#0a192f] flex items-center gap-2">
                  <Terminal className="w-4 h-4 text-slate-600" />
                  System audit &amp; diagnostic log (last 50 entries)
                </h2>
                <span className="text-slate-500 text-xs">
                  {isSupabaseConfigured ? 'Supabase Connected' : 'Local Storage Mode'} • {auditLogs.length} entries
                </span>
              </div>
              <div className="bg-slate-50 border-t border-slate-200 font-mono text-xs text-slate-700 p-4 min-h-[360px] max-h-[65vh] overflow-auto">
                {auditLogs.length === 0 ? (
                  <p className="text-slate-500">No diagnostic or audit entries recorded yet.</p>
                ) : (
                  <pre className="whitespace-pre-wrap break-all m-0 leading-relaxed">
                    {auditLogs
                      .slice(0, 50)
                      .map(
                        (l) =>
                          `[${l.created_at}] (${l.actor_role}) ${l.actor_name} -> ${l.action_type} on ${l.affected_record_type}#${l.affected_record_id}${l.reason ? ` :: ${l.reason}` : ''
                          }`
                      )
                      .join('\n')}
                  </pre>
                )}
              </div>
            </>
          ) : (
            <>
              <div className="p-4 md:p-6 border-b border-slate-100">
                <h2 className="text-lg font-bold text-[#0a192f] mb-1 flex items-center gap-2">
                  <ShieldCheck className="w-4 h-4 text-[#005af5]" />
                  Active Login
                </h2>
                <p className="text-slate-500 text-sm mb-4">
                  Estimated time in the application per day for staff accounts. Data accumulates as users punch in and use the system.
                </p>
                <div className="flex flex-wrap items-end gap-3">
                  <div>
                    <label htmlFor="usage_date" className="block text-xs font-bold text-slate-500 uppercase tracking-wide mb-1">
                      Date
                    </label>
                    <input
                      type="date"
                      id="usage_date"
                      value={usageDateFilter}
                      onChange={(e) => setUsageDateFilter(e.target.value)}
                      className="px-3 py-2 border border-slate-300 rounded-lg text-[#0a192f] text-sm"
                    />
                  </div>
                  <button
                    type="button"
                    onClick={() => setAppliedUsageDate(usageDateFilter)}
                    className="px-4 py-2 bg-[#005af5] hover:bg-blue-700 text-white rounded-lg text-sm font-semibold"
                  >
                    Apply
                  </button>
                </div>
              </div>
              <div className="overflow-x-auto">
                <table className="w-full text-left text-sm">
                  <thead className="bg-slate-50/70 text-slate-500 uppercase tracking-wider text-xs border-b border-slate-200">
                    <tr>
                      <th className="p-3 md:p-4 font-medium">User</th>
                      <th className="p-3 md:p-4 font-medium">Role</th>
                      <th className="p-3 md:p-4 font-medium">Usage time</th>
                      <th className="p-3 md:p-4 font-medium">First activity</th>
                      <th className="p-3 md:p-4 font-medium">Last activity</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {activeLoginRows.map((alr) => (
                      <tr key={alr.id} className="hover:bg-slate-50/80">
                        <td className="p-3 md:p-4 text-[#0a192f] font-medium">
                          {alr.full_name}
                          <br />
                          <span className="text-xs text-slate-400 font-normal">{alr.username}</span>
                        </td>
                        <td className="p-3 md:p-4 text-slate-700">{alr.role}</td>
                        <td className="p-3 md:p-4 font-mono text-slate-800">{formatUsageHms(alr.total_seconds)}</td>
                        <td className="p-3 md:p-4 text-slate-600 whitespace-nowrap">{alr.first_seen_at}</td>
                        <td className="p-3 md:p-4 text-slate-600 whitespace-nowrap">{alr.last_seen_at}</td>
                      </tr>
                    ))}
                    {activeLoginRows.length === 0 && (
                      <tr>
                        <td colSpan={5} className="p-8 text-center text-slate-500">
                          No matching users found.
                        </td>
                      </tr>
                    )}
                  </tbody>
                </table>
              </div>
            </>
          )}
        </div>
      )}

      {/* =================================================================== */}
      {/* MODAL 1: RESET PASSWORD                                             */}
      {/* =================================================================== */}
      {resetPwdModal && (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/40 backdrop-blur-sm">
          <div className="bg-white border border-slate-200 rounded-2xl shadow-xl w-full max-w-md p-6">
            <h3 className="text-lg font-bold text-[#0a192f] mb-1">Reset password</h3>
            <p className="text-slate-500 text-sm mb-4">User: {resetPwdModal.username}</p>
            <form onSubmit={handleResetPasswordSubmit}>
              <input
                type="password"
                required
                minLength={6}
                value={resetPwdValue}
                onChange={(e) => setResetPwdValue(e.target.value)}
                placeholder="New password (min 6 characters)"
                className="w-full px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] mb-4 focus:ring-2 focus:ring-blue-500 outline-none text-sm"
              />
              <div className="flex justify-end gap-2">
                <button
                  type="button"
                  onClick={() => setResetPwdModal(null)}
                  className="px-4 py-2 rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-50 text-sm font-medium"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="px-4 py-2 bg-[#005af5] hover:bg-blue-700 text-white rounded-lg text-sm font-medium"
                >
                  Reset
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* =================================================================== */}
      {/* MODAL 2: EDIT PERMISSIONS                                           */}
      {/* =================================================================== */}
      {editDeptModal && (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/40 backdrop-blur-sm">
          <div
            role="dialog"
            aria-modal="true"
            aria-labelledby="edit-departments-title"
            className="bg-white border border-slate-200 rounded-2xl shadow-xl w-full max-w-lg max-h-[90vh] overflow-y-auto p-6"
          >
            <h3 id="edit-departments-title" className="text-lg font-bold text-[#0a192f] mb-1">Edit departments</h3>
            <p className="text-slate-500 text-sm mb-4">User: {editDeptModal.label}</p>
            <form onSubmit={handleSaveDepartments} className="space-y-5">
              <DepartmentPicker
                departments={departmentsList}
                value={editDeptModal.value}
                onChange={(value) => setEditDeptModal((cur) => (cur ? { ...cur, value } : null))}
                required={roleRequiresDepartment(editDeptModal.role)}
              />
              {editDeptError && <p role="alert" className="text-sm text-rose-700">{editDeptError}</p>}
              <div className="flex justify-end gap-2">
                <button
                  type="button"
                  disabled={savingDepts}
                  onClick={() => setEditDeptModal(null)}
                  className="px-4 py-2 rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-50 text-sm font-medium"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  disabled={savingDepts}
                  className="px-4 py-2 bg-[#005af5] hover:bg-blue-700 disabled:opacity-60 text-white rounded-lg text-sm font-medium"
                >
                  {savingDepts ? 'Saving...' : 'Save'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {editPermModal && (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/40 backdrop-blur-sm">
          <div className="bg-white border border-slate-200 rounded-2xl shadow-xl w-full max-w-md p-6">
            <h3 className="text-lg font-bold text-[#0a192f] mb-1">Edit permissions</h3>
            <p className="text-slate-500 text-sm mb-4">User: {editPermModal.label}</p>
            <form onSubmit={handleSavePermissions}>
              <div className="flex flex-wrap gap-3 mb-5">
                {LEGACY_IT_PERMISSIONS.map((perm) => {
                  const checked = editPermModal.perms.includes(perm.id);
                  return (
                    <label key={perm.id} className="flex items-center gap-2 text-sm text-slate-700 cursor-pointer">
                      <input
                        type="checkbox"
                        checked={checked}
                        onChange={(e) => {
                          setEditPermModal((cur) => {
                            if (!cur) return null;
                            const nextPerms = e.target.checked
                              ? [...cur.perms, perm.id]
                              : cur.perms.filter((id) => id !== perm.id);
                            return { ...cur, perms: nextPerms };
                          });
                        }}
                        className="rounded text-blue-500"
                      />
                      {perm.label}
                    </label>
                  );
                })}
              </div>
              <div className="flex justify-end gap-2">
                <button
                  type="button"
                  onClick={() => setEditPermModal(null)}
                  className="px-4 py-2 rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-50 text-sm font-medium"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="px-4 py-2 bg-[#005af5] hover:bg-blue-700 text-white rounded-lg text-sm font-medium"
                >
                  Save
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* =================================================================== */}
      {/* MODAL 3: ADD / EDIT PACKAGE                                         */}
      {/* =================================================================== */}
      {packageModal && (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/40 backdrop-blur-sm">
          <div className="bg-white border border-slate-200 rounded-2xl shadow-xl w-full max-w-md p-6">
            <h3 className="text-lg font-bold text-[#0a192f] mb-4">
              {packageModal.id > 0 ? 'Edit package' : 'Add package'}
            </h3>
            <form onSubmit={handleSavePackage} className="space-y-4">
              <div>
                <label className="block text-slate-500 text-sm mb-1">Display name</label>
                <input
                  type="text"
                  required
                  value={packageModal.display_name}
                  onChange={(e) => setPackageModal({ ...packageModal, display_name: e.target.value })}
                  className="w-full px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] focus:ring-2 focus:ring-blue-500 outline-none text-sm"
                />
              </div>
              <div>
                <label className="block text-slate-500 text-sm mb-1">Name (slug)</label>
                <input
                  type="text"
                  value={packageModal.name}
                  onChange={(e) => setPackageModal({ ...packageModal, name: e.target.value })}
                  placeholder="e.g. rehab_1week"
                  className="w-full px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] focus:ring-2 focus:ring-blue-500 outline-none text-sm"
                />
              </div>
              <div>
                <label className="block text-slate-500 text-sm mb-1">Price (₹)</label>
                <input
                  type="number"
                  step="0.01"
                  min="0"
                  value={packageModal.price}
                  onChange={(e) => setPackageModal({ ...packageModal, price: e.target.value })}
                  className="w-full px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] focus:ring-2 focus:ring-blue-500 outline-none text-sm"
                />
              </div>
              <div>
                <label className="block text-slate-500 text-sm mb-1">Duration info</label>
                <input
                  type="text"
                  value={packageModal.duration_info}
                  onChange={(e) => setPackageModal({ ...packageModal, duration_info: e.target.value })}
                  placeholder="e.g. 7 sessions"
                  className="w-full px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] focus:ring-2 focus:ring-blue-500 outline-none text-sm"
                />
              </div>
              <div>
                <label className="block text-slate-500 text-sm mb-1">Category</label>
                <input
                  type="text"
                  value={packageModal.category}
                  onChange={(e) => setPackageModal({ ...packageModal, category: e.target.value })}
                  placeholder="physio, snc, psych"
                  className="w-full px-4 py-2 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] focus:ring-2 focus:ring-blue-500 outline-none text-sm"
                />
              </div>
              <div className="flex justify-end gap-2 pt-2">
                <button
                  type="button"
                  onClick={() => setPackageModal(null)}
                  className="px-4 py-2 rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-50 text-sm font-medium"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="px-4 py-2 bg-[#005af5] hover:bg-blue-700 text-white rounded-lg text-sm font-medium"
                >
                  Save
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
};
