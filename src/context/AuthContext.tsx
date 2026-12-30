import React, { createContext, useContext, useState, useEffect, useCallback } from 'react';
import { UserRole, UserProfile, Branch, UserAccount, JoiningSubmission, Department, AppRole } from '../types';
import { supabase, isSupabaseConfigured, DEMO_BRANCHES, DEMO_USERS, DEMO_DEPARTMENTS } from '../lib/supabase';
import { apiGetTable, apiGetTableResult, apiInsertRecord, apiUpdateRecord, apiDeleteRecord, authFetch } from '../lib/db';
import { prepareSignOut } from '../lib/recordSync';

const DUMMY_JOINING_IDS = new Set([
  'sub-blr-2026-001',
  'sub-blr-2026-002',
  'sub-mys-2026-003',
  'join-test-1',
  'join-test-anon',
  'join-api-test-1',
  'join-date-test',
  'join-uuid-test',
  'join-created-test',
]);

function readCleanLocalJoiningSubmissions(): JoiningSubmission[] {
  try {
    const saved = localStorage.getItem('sixs_joining_submissions');
    if (!saved) return [];
    const parsed = JSON.parse(saved);
    return Array.isArray(parsed) ? parsed.filter((s) => s && !DUMMY_JOINING_IDS.has(s.id)) : [];
  } catch (e) {
    console.warn('Error reading local joining submissions:', e);
    return [];
  }
}

function mergeJoiningSubmissionLists(
  rawDbSubs: JoiningSubmission[],
  localSubs: JoiningSubmission[]
): { merged: JoiningSubmission[]; missingInDb: JoiningSubmission[] } {
  const dbSubs = rawDbSubs.filter((s) => s && !DUMMY_JOINING_IDS.has(s.id));
  const cleanLocalSubs = localSubs.filter((s) => s && !DUMMY_JOINING_IDS.has(s.id));
  const dbMap = new Map<string, JoiningSubmission>();
  dbSubs.forEach((s) => dbMap.set(s.id, s));

  const merged: JoiningSubmission[] = [...dbSubs];
  const missingInDb: JoiningSubmission[] = [];

  for (const localSub of cleanLocalSubs) {
    if (!dbMap.has(localSub.id)) {
      missingInDb.push(localSub);
      merged.push(localSub);
      dbMap.set(localSub.id, localSub);
    }
  }

  return { merged, missingInDb };
}

/** Departments apply to clinical roles only. */
type NewUserAccount = Omit<UserAccount, 'id' | 'last_login'> & {
  password?: string;
  department_ids?: number[];
  primary_department_id?: number;
};

type OnboardAccountData = Pick<NewUserAccount, 'username' | 'role' | 'branch_id' | 'department_ids' | 'primary_department_id'> & {
  password: string;
};

interface AuthContextType {
  user: UserProfile | null;
  role: UserRole;
  canSwitchRole: boolean;
  setRole: (role: UserRole) => void;
  activeBranch: Branch;
  setActiveBranch: (branch: Branch) => void;
  branchesList: Branch[];
  branches: Branch[];
  addBranch: (branch: Branch) => { success: boolean; message?: string };
  updateBranch: (id: number, updates: Partial<Branch>) => { success: boolean; message?: string };
  deleteBranch: (id: number) => { success: boolean; message?: string };
  departmentsList: Department[];
  addDepartment: (dept: Partial<Department>) => { success: boolean; message?: string };
  updateDepartment: (id: number, updates: Partial<Department>) => { success: boolean; message?: string };
  deleteDepartment: (id: number) => { success: boolean; message?: string };
  isSupabaseConnected: boolean;
  rolesList: AppRole[];
  addRole: (role: Partial<AppRole>) => { success: boolean; message?: string };
  updateRole: (id: string, updates: Partial<AppRole>) => { success: boolean; message?: string };
  deleteRole: (id: string) => { success: boolean; message?: string };
  usersList: UserAccount[];
  /** Re-read the account list from the server (e.g. after provisioning portal logins). */
  refreshUsers: () => Promise<void>;
  createUser: (account: NewUserAccount) => Promise<{ success: boolean; message?: string; warning?: string; user?: UserAccount }>;
  updateUser: (id: string, updates: Partial<UserAccount>) => Promise<{ success: boolean; message?: string }>;
  deleteUser: (id: string) => void;
  loginWithCredentials: (
    username: string,
    password: string,
    selectedRole: string,
    extraCollege?: string
  ) => Promise<{ success: boolean; message?: string }>;
  joiningSubmissions: JoiningSubmission[];
  addJoiningSubmission: (submission: JoiningSubmission) => void;
  deleteJoiningSubmission: (submissionId: string) => Promise<{ success: boolean; message?: string }>;
  onboardCandidateSubmission: (
    submissionId: string,
    accountData: OnboardAccountData
  ) => Promise<{ success: boolean; message?: string; warning?: string }>;
  syncSubmissionsToDatabase: () => Promise<{ success: boolean; count: number; message: string }>;
  /** True until the persisted Supabase Auth session (if any) has been checked. */
  authLoading: boolean;
  changePassword: (currentPassword: string, newPassword: string) => Promise<{ success: boolean; message: string }>;
  logout: () => void;
}

export const INITIAL_APP_ROLES: AppRole[] = [
  {
    id: 'Super Admin',
    label: 'Super Admin',
    icon: '⚡',
    iconBg: 'bg-purple-100/80',
    iconColor: 'text-purple-600',
    description: 'Full System Control',
    department_name: 'Management & Administration',
    is_system: true,
    is_active: true,
    show_in_login: true
  },
  {
    id: 'Director',
    label: 'Director',
    icon: '🏛️',
    iconBg: 'bg-indigo-100/80',
    iconColor: 'text-indigo-700',
    description: 'Executive oversight',
    department_name: 'Management & Administration',
    is_system: true,
    is_active: true,
    show_in_login: true
  },
  {
    id: 'IT Support',
    label: 'IT Support',
    icon: '⚙',
    iconBg: 'bg-slate-100/80',
    iconColor: 'text-slate-600',
    description: 'IT Control Panel & Joining Form',
    department_name: 'IT Infrastructure & Security',
    is_system: true,
    is_active: true,
    show_in_login: true
  },
  {
    id: 'Admin/Frontdesk',
    label: 'Admin/Frontdesk',
    icon: '🛡️',
    iconBg: 'bg-blue-100/80',
    iconColor: 'text-blue-600',
    description: 'Management Dashboard',
    department_name: 'Management & Administration',
    is_system: true,
    is_active: true,
    show_in_login: true
  },
  {
    id: 'Accountant',
    label: 'Accountant',
    icon: '💰',
    iconBg: 'bg-emerald-100/80',
    iconColor: 'text-emerald-600',
    description: 'Financial Dashboard',
    department_name: 'Accounts & Finance',
    is_system: true,
    is_active: true,
    show_in_login: true
  },
  {
    id: 'Specialist',
    label: 'Specialist',
    icon: '🩺',
    iconBg: 'bg-green-100/80',
    iconColor: 'text-green-600',
    description: 'Physio, Nutrition & Science',
    department_name: 'Physiotherapy & Rehabilitation',
    is_system: true,
    is_active: true,
    show_in_login: true
  },
  {
    id: 'Centre Head',
    label: 'Centre Head',
    icon: '🏛️',
    iconBg: 'bg-violet-100/80',
    iconColor: 'text-violet-700',
    description: 'Multi-department oversight & approvals',
    department_name: 'Management & Administration',
    is_system: true,
    is_active: true,
    show_in_login: true
  },
  {
    id: 'Interns',
    label: 'Intern',
    icon: '🎓',
    iconBg: 'bg-yellow-100/80',
    iconColor: 'text-yellow-600',
    description: 'Learning & Reports',
    department_name: 'Academic & Intern Training',
    is_system: true,
    is_active: true,
    show_in_login: true
  },
  {
    id: 'Coach',
    label: 'Coach',
    icon: '🎯',
    iconBg: 'bg-sky-100/80',
    iconColor: 'text-sky-600',
    description: 'Coach / Trainer email & dashboard',
    department_name: 'Strength & Conditioning',
    is_system: true,
    is_active: true,
    show_in_login: true
  },
  {
    id: 'College/Company',
    label: 'College / Company',
    icon: '🏫',
    iconBg: 'bg-cyan-100/80',
    iconColor: 'text-cyan-600',
    description: 'Internship coordinator & organization',
    department_name: 'Academic & Intern Training',
    is_system: true,
    is_active: true,
    show_in_login: true
  },
  {
    id: 'Athlete',
    label: 'Athlete',
    icon: '🏃',
    iconBg: 'bg-rose-100/80',
    iconColor: 'text-rose-600',
    description: 'Appointments, reports & plans',
    department_name: 'High Performance Athletes',
    is_system: true,
    is_active: true,
    show_in_login: true
  }
];

const ROLES_LIST: UserRole[] = [
  'Admin',
  'Specialist',
  'Centre Head',
  'Super Admin',
  'Director',
  'Accountant',
  'Intern Coordinator',
  'Interns',
  'College Coordinator',
  'Coach',
  'Athlete',
  'IT Support'
];

export function normalizeSystemRole(rawRole?: string | null): UserRole {
  const r = (rawRole || '').trim();
  const low = r.toLowerCase();
  if (low === 'admin/frontdesk' || low === 'admin / front desk' || low === 'frontdesk' || low === 'front desk' || low === 'admin') return 'Admin';
  if (low === 'intern' || low === 'interns') return 'Interns';
  // Legacy College/Company login = external college coordinator (sees only their interns), not the internal
  // Intern Coordinator staff role.
  if (low === 'college/company' || low === 'college coordinator') return 'College Coordinator';
  if (low === 'intern coordinator') return 'Intern Coordinator';
  if (low === 'visitor' || low === 'athlete') return 'Athlete';
  if (low === 'specialist' || low === 'physio' || low === 'physiotherapist') return 'Specialist';
  if (low === 'centre head' || low === 'center head') return 'Centre Head';
  if (low === 'super admin') return 'Super Admin';
  if (low === 'director') return 'Director';
  if (low === 'accountant') return 'Accountant';
  if (low === 'coach') return 'Coach';
  if (low === 'it support') return 'IT Support';
  return (r || 'Admin') as UserRole;
}

async function fetchUsersFromApiOrProfiles(): Promise<UserAccount[] | null> {
  try {
    const res = await authFetch('/api/users');
    const data = await res.json().catch(() => null);
    if (res.ok && data?.success && Array.isArray(data.users)) {
      return data.users as UserAccount[];
    }
  } catch {
    // Fall back to direct profiles table read (e.g. static deployments without Express /api/users)
  }

  const profRes = await apiGetTableResult<any>('profiles', { orderBy: 'created_at', ascending: false });
  if (!profRes.success) return null;
  return profRes.data.map((p: any) => ({
    id: p.id,
    username: p.username || (p.email ? String(p.email).split('@')[0] : p.full_name || 'user'),
    email: p.email || '',
    full_name: p.full_name || 'User',
    role: p.role || 'Specialist',
    password: '',
    branch_id: p.branch_id ?? 1,
    branch_name: p.branch_name || 'Bengaluru - Main High Performance Centre',
    is_active: p.is_active !== false,
    is_locked: Boolean(p.is_suspended),
    centre_head_permission: Boolean(p.centre_head_permission),
    last_login: p.updated_at ? String(p.updated_at).split('T')[0] : 'Never',
  }));
}

const AuthContext = createContext<AuthContextType | undefined>(undefined);

export const AuthProvider: React.FC<{ children: React.ReactNode }> = ({ children }) => {
  // Session user: populated only from a verified Supabase Auth session (see restore effect below).
  // Legacy parity: PHP trusted only its server-side session, never client state.
  const [user, setUser] = useState<UserProfile | null>(null);
  const [authLoading, setAuthLoading] = useState<boolean>(isSupabaseConfigured);

  // User Accounts List: IT Support manages this registry
  const [usersList, setUsersList] = useState<UserAccount[]>(() => {
    try {
      const saved = localStorage.getItem('sixs_users_list');
      if (saved) {
        const parsed = JSON.parse(saved);
        if (Array.isArray(parsed) && parsed.length > 0) {
          const fakeUsernames = new Set(['superadmin', 'dr.arunkumar', 'coach.vikram', 'frontdesk', 'centre.head', 'accountant']);
          const cleaned = parsed.filter((u: any) => !fakeUsernames.has((u.username || '').toLowerCase()));
          if (cleaned.length > 0) return cleaned;
        }
      }
    } catch (e) {
      console.warn('Recovered from invalid cached users list:', e);
    }
    return DEMO_USERS;
  });

  // Fetch and synchronize user accounts directly from Supabase DB on startup
  useEffect(() => {
    let isMounted = true;
    fetchUsersFromApiOrProfiles()
      .then((users) => {
        if (users && isMounted) {
          setUsersList(users);
        }
      })
      .catch((err) => console.warn('Could not sync users from DB:', err));
    return () => { isMounted = false; };
  }, [user?.id]);

  const refreshUsers = React.useCallback(async () => {
    const users = await fetchUsersFromApiOrProfiles().catch(() => null);
    if (users) setUsersList(users);
  }, []);

  // Synchronize master data (departments, branches, roles, joining submissions) from Supabase DB on startup
  useEffect(() => {
    let isMounted = true;
    const fetchMasterData = async () => {
      // 1. Departments
      try {
        const dbDepts = await apiGetTable<Department>('departments');
        if (dbDepts && dbDepts.length > 0 && isMounted) {
          setDepartmentsList(dbDepts);
        }
      } catch (err) {
        console.warn('Could not sync departments from Supabase:', err);
      }

      // 2. Branches
      try {
        const dbBranches = await apiGetTable<Branch>('branches');
        if (dbBranches && dbBranches.length > 0 && isMounted) {
          setBranchesList(dbBranches);
        }
      } catch (err) {
        console.warn('Could not sync branches from Supabase:', err);
      }

      // 3. Roles (merge DB overrides/additions onto built-in INITIAL_APP_ROLES)
      try {
        const dbRoles = await apiGetTable<any>('app_roles');
        if (dbRoles && dbRoles.length > 0 && isMounted) {
          const formatted: AppRole[] = dbRoles.map((r: any) => ({
            id: r.id,
            label: r.label,
            icon: r.icon || '💼',
            iconBg: r.icon_bg || r.iconBg || 'bg-blue-100/80',
            iconColor: r.icon_color || r.iconColor || 'text-blue-600',
            description: r.description || '',
            department_name: r.department_name || '',
            department_id: r.department_id,
            is_system: r.is_system || false,
            is_active: r.is_active !== undefined ? r.is_active : true,
            show_in_login: r.show_in_login !== undefined ? r.show_in_login : true,
            created_at: r.created_at
          }));
          const byId = new Map<string, AppRole>(INITIAL_APP_ROLES.map((r) => [r.id, r]));
          formatted.forEach((r) => byId.set(r.id, r));
          setRolesList(Array.from(byId.values()));
        }
      } catch (err) {
        console.warn('Could not sync roles from Supabase:', err);
      }

      // 4. Joining Submissions & Auto-Migration from localStorage to Supabase
      try {
        const rawDbSubs = (await apiGetTable<JoiningSubmission>('joining_submissions')) || [];
        const localSubs = readCleanLocalJoiningSubmissions();
        const { merged, missingInDb } = mergeJoiningSubmissionLists(rawDbSubs, localSubs);

        // Auto-push any submissions previously saved only in localStorage up to Supabase
        if (missingInDb.length > 0) {
          console.log(`[Auto-Sync] Migrating ${missingInDb.length} existing local submissions to Supabase...`);
          for (const sub of missingInDb) {
            apiInsertRecord('joining_submissions', {
              id: sub.id,
              full_name: sub.full_name,
              email: sub.email,
              contact_number: sub.contact_number,
              department: sub.department,
              position_job_title: sub.position_job_title,
              joining_date: sub.joining_date || null,
              gender: sub.gender || null,
              dob: sub.dob || null,
              blood_group: sub.blood_group || null,
              permanent_address: sub.permanent_address || null,
              permanent_city: sub.permanent_city || null,
              permanent_state: sub.permanent_state || null,
              permanent_postal_code: sub.permanent_postal_code || null,
              bank_name: sub.bank_name || null,
              account_number: sub.account_number || null,
              ifsc_code: sub.ifsc_code || null,
              pan_number: sub.pan_number || null,
              emergency_contact_name: sub.emergency_contact_name || null,
              emergency_contact_phone: sub.emergency_contact_phone || null,
              emergency_contact_relation: sub.emergency_contact_relation || null,
              documents: sub.documents || [],
              onboarded_at: sub.onboarded_at || null,
              onboarded_username: sub.onboarded_username || null,
              initial_password: sub.initial_password || null,
              onboarded_role: sub.onboarded_role || null,
              onboarded_branch: sub.onboarded_branch || null,
              user_id: sub.user_id || null
            }).catch(e => console.warn('Auto-sync submission insert note:', e));
          }
        }

        if (isMounted) {
          setJoiningSubmissions(merged);
        }
      } catch (err) {
        console.warn('Could not sync joining submissions from Supabase:', err);
      }
    };

    fetchMasterData();
    return () => { isMounted = false; };
  }, [user?.id]);

  // Joining form submissions list (filled via public joining form, reviewed by IT Support)
  const [joiningSubmissions, setJoiningSubmissions] = useState<JoiningSubmission[]>(() =>
    readCleanLocalJoiningSubmissions()
  );

  const refreshJoiningSubmissions = useCallback(async () => {
    try {
      const rawDbSubs = (await apiGetTable<JoiningSubmission>('joining_submissions')) || [];
      const localSubs = readCleanLocalJoiningSubmissions();
      const { merged } = mergeJoiningSubmissionLists(rawDbSubs, localSubs);
      setJoiningSubmissions((prev) => {
        if (prev.length === merged.length) {
          const prevKey = prev
            .map((s) => `${s.id}:${s.onboarded_at || ''}:${s.onboarded_username || ''}`)
            .sort()
            .join('|');
          const nextKey = merged
            .map((s) => `${s.id}:${s.onboarded_at || ''}:${s.onboarded_username || ''}`)
            .sort()
            .join('|');
          if (prevKey === nextKey) return prev;
        }
        return merged;
      });
    } catch {
      // Non-fatal background sync error
    }
  }, []);

  // Keep joining submissions fresh across tabs, focus switches, background polling, and Supabase Realtime
  useEffect(() => {
    const handleStorage = (e: StorageEvent) => {
      if (e.key === 'sixs_joining_submissions') {
        setJoiningSubmissions(readCleanLocalJoiningSubmissions());
      }
    };
    const handleFocus = () => {
      void refreshJoiningSubmissions();
    };
    const handleVisibilityChange = () => {
      if (document.visibilityState === 'visible') {
        void refreshJoiningSubmissions();
      }
    };

    window.addEventListener('storage', handleStorage);
    window.addEventListener('focus', handleFocus);
    document.addEventListener('visibilitychange', handleVisibilityChange);

    const pollInterval = window.setInterval(() => {
      if (document.visibilityState === 'visible') {
        void refreshJoiningSubmissions();
      }
    }, 15000);

    let realtimeChannel: any = null;
    if (isSupabaseConfigured) {
      realtimeChannel = supabase
        .channel('joining-submissions-live')
        .on(
          'postgres_changes',
          { event: '*', schema: 'public', table: 'joining_submissions' },
          () => {
            void refreshJoiningSubmissions();
          }
        )
        .subscribe();
    }

    return () => {
      window.removeEventListener('storage', handleStorage);
      window.removeEventListener('focus', handleFocus);
      document.removeEventListener('visibilitychange', handleVisibilityChange);
      window.clearInterval(pollInterval);
      if (realtimeChannel) {
        void supabase.removeChannel(realtimeChannel);
      }
    };
  }, [refreshJoiningSubmissions]);

  // Branches list
  const [branchesList, setBranchesList] = useState<Branch[]>(() => {
    try {
      const saved = localStorage.getItem('sixs_branches_list');
      if (saved) {
        const parsed = JSON.parse(saved);
        if (Array.isArray(parsed) && parsed.length > 0) {
          return parsed;
        }
      }
    } catch (e) {
      console.warn('Error reading saved branches list from localStorage:', e);
    }
    return DEMO_BRANCHES;
  });

  const [activeBranch, setActiveBranch] = useState<Branch>(() => {
    try {
      const savedBranchId = localStorage.getItem('sixs_branch_id');
      const savedBranches = localStorage.getItem('sixs_branches_list');
      const list: Branch[] = savedBranches ? JSON.parse(savedBranches) : DEMO_BRANCHES;
      const found = list.find(b => b.id === Number(savedBranchId));
      return found || list[0] || DEMO_BRANCHES[0] || {
        id: 1,
        branch_code: 'BLR-CENTRAL',
        name: 'Bengaluru - Main High Performance Centre',
        city: 'Bengaluru',
        state: 'Karnataka',
        address: 'Kanteerava Sports Complex',
        is_active: true,
        created_at: '2026-01-01',
        contact_person: 'Admin',
        phone: '+91 80 1234 5678',
        email: 'blr@sixscss.com'
      };
    } catch (e) {
      console.warn('Recovered from invalid cached branch in localStorage:', e);
      return DEMO_BRANCHES[0];
    }
  });

  const addBranch = (branch: Branch): { success: boolean; message?: string } => {
    const codeToCheck = (branch.branch_code || branch.code || '').trim().toUpperCase();
    const exists = branchesList.some(b => (b.branch_code || b.code || '').trim().toUpperCase() === codeToCheck);
    if (exists) {
      return { success: false, message: `A branch with code "${codeToCheck}" already exists.` };
    }
    const tempId = branch.id || Date.now();
    const finalBranch: Branch = {
      ...branch,
      id: tempId,
      branch_code: codeToCheck,
      code: codeToCheck,
      is_active: branch.is_active !== undefined ? branch.is_active : true,
      created_at: branch.created_at || new Date().toISOString().split('T')[0],
      staff_count: branch.staff_count ?? 0,
      athlete_count: branch.athlete_count ?? 0
    };
    setBranchesList(prev => [finalBranch, ...prev]);

    // Persist to Supabase branches table and replace temp id with DB id
    apiInsertRecord<any>('branches', {
      branch_code: finalBranch.branch_code,
      name: finalBranch.name,
      city: finalBranch.city,
      state: finalBranch.state,
      address: finalBranch.address,
      contact_person: finalBranch.contact_person,
      phone: finalBranch.phone,
      email: finalBranch.email,
      is_active: finalBranch.is_active,
      staff_count: finalBranch.staff_count,
      athlete_count: finalBranch.athlete_count
    }).then((res) => {
      if (res.success && res.data?.id) {
        setBranchesList(prev => prev.map(b => b.id === tempId ? { ...b, id: Number(res.data.id) } : b));
      }
    }).catch(err => console.warn('Supabase branches insert note:', err));

    return { success: true };
  };

  const updateBranch = (id: number, updates: Partial<Branch>): { success: boolean; message?: string } => {
    const existing = branchesList.find(b => b.id === id);
    const merged = existing ? { ...existing, ...updates } : { ...updates };
    setBranchesList(prev =>
      prev.map(b => (b.id === id ? { ...b, ...updates } : b))
    );
    if (activeBranch.id === id) {
      setActiveBranch(prev => ({ ...prev, ...updates }));
    }

    const dbUpdates: Record<string, any> = {
      updated_at: new Date().toISOString(),
    };
    const nextCode = updates.branch_code ?? updates.code;
    if (nextCode !== undefined) dbUpdates.branch_code = nextCode;
    if (updates.name !== undefined) dbUpdates.name = updates.name;
    if (updates.city !== undefined) dbUpdates.city = updates.city;
    if (updates.state !== undefined) dbUpdates.state = updates.state;
    if (updates.address !== undefined) dbUpdates.address = updates.address;
    if (updates.contact_person !== undefined) dbUpdates.contact_person = updates.contact_person;
    if (updates.phone !== undefined) dbUpdates.phone = updates.phone;
    if (updates.email !== undefined) dbUpdates.email = updates.email;
    if (updates.is_active !== undefined) dbUpdates.is_active = updates.is_active;
    if (updates.staff_count !== undefined) dbUpdates.staff_count = updates.staff_count;
    if (updates.athlete_count !== undefined) dbUpdates.athlete_count = updates.athlete_count;

    // Persist to Supabase branches table; upsert if row wasn't yet in DB
    apiUpdateRecord<any>('branches', id, dbUpdates)
      .then(async (res) => {
        if (res.success && (res.updatedCount ?? 0) === 0 && (merged.branch_code || merged.code || merged.name)) {
          const ins = await apiInsertRecord<any>(
            'branches',
            {
              branch_code: merged.branch_code || merged.code || `BR-${id}`,
              name: merged.name || 'Branch',
              city: merged.city || '',
              state: merged.state || '',
              address: merged.address || '',
              contact_person: merged.contact_person || '',
              phone: merged.phone || '',
              email: merged.email || '',
              is_active: merged.is_active !== undefined ? merged.is_active : true,
              staff_count: merged.staff_count || 0,
              athlete_count: merged.athlete_count || 0,
              updated_at: new Date().toISOString(),
            },
            { onConflict: 'branch_code' }
          );
          if (ins.success && ins.data?.id) {
            setBranchesList(prev => prev.map(b => b.id === id ? { ...b, id: Number(ins.data.id) } : b));
          }
        }
      })
      .catch(err => console.warn('Supabase branches update note:', err));

    return { success: true };
  };

  const deleteBranch = (id: number): { success: boolean; message?: string } => {
    if (branchesList.length <= 1) {
      return { success: false, message: 'Cannot delete the only remaining active branch.' };
    }
    const target = branchesList.find(b => b.id === id);
    if (!target) {
      return { success: false, message: 'Branch not found.' };
    }
    setBranchesList(prev => prev.filter(b => b.id !== id));
    if (activeBranch.id === id) {
      const remaining = branchesList.filter(b => b.id !== id);
      if (remaining.length > 0) {
        setActiveBranch(remaining[0]);
      }
    }

    // Delete from Supabase branches table
    apiDeleteRecord('branches', id).catch(err => console.warn('Supabase branches delete note:', err));

    return { success: true };
  };

  // Departments list
  const [departmentsList, setDepartmentsList] = useState<Department[]>(() => {
    try {
      const saved = localStorage.getItem('sixs_departments_list');
      if (saved) {
        const parsed = JSON.parse(saved);
        if (Array.isArray(parsed) && parsed.length > 0) {
          return parsed;
        }
      }
    } catch (e) {
      console.warn('Error reading saved departments list from localStorage:', e);
    }
    return DEMO_DEPARTMENTS;
  });

  const addDepartment = (dept: Partial<Department>): { success: boolean; message?: string } => {
    const codeToCheck = (dept.code || '').trim().toUpperCase();
    const nameToCheck = (dept.name || '').trim();
    if (!codeToCheck || !nameToCheck) {
      return { success: false, message: 'Department code and name are required.' };
    }
    const exists = departmentsList.some(d => d.code.trim().toUpperCase() === codeToCheck);
    if (exists) {
      return { success: false, message: `A department with code "${codeToCheck}" already exists.` };
    }
    const tempDeptId = dept.id || Date.now();
    const newDept: Department = {
      id: tempDeptId,
      name: nameToCheck,
      code: codeToCheck,
      description: dept.description?.trim() || '',
      hod_name: dept.hod_name?.trim() || 'Unassigned',
      is_active: dept.is_active !== undefined ? dept.is_active : true,
      roles: dept.roles || []
    };
    setDepartmentsList(prev => [...prev, newDept]);

    apiInsertRecord<any>('departments', {
      name: newDept.name,
      code: newDept.code,
      description: newDept.description,
      hod_name: newDept.hod_name,
      is_active: newDept.is_active
    }).then((res) => {
      if (res.success && res.data?.id) {
        setDepartmentsList(prev => prev.map(d => d.id === tempDeptId ? { ...d, id: Number(res.data.id) } : d));
      }
    }).catch(err => console.warn('Supabase departments insert sync error:', err));

    return { success: true };
  };

  const updateDepartment = (id: number, updates: Partial<Department>): { success: boolean; message?: string } => {
    if (updates.code) {
      const codeToCheck = updates.code.trim().toUpperCase();
      const duplicate = departmentsList.some(d => d.id !== id && d.code.trim().toUpperCase() === codeToCheck);
      if (duplicate) {
        return { success: false, message: `Another department already uses code "${codeToCheck}".` };
      }
      updates.code = codeToCheck;
    }
    setDepartmentsList(prev =>
      prev.map(d => (d.id === id ? { ...d, ...updates } : d))
    );

    // If department roles were updated, sync department_name on those roles in rolesList
    if (updates.roles) {
      const targetDept = departmentsList.find(d => d.id === id);
      const deptName = updates.name || targetDept?.name;
      if (deptName) {
        setRolesList(prev => prev.map(r => {
          if (updates.roles?.includes(r.id) || updates.roles?.includes(r.label)) {
            return { ...r, department_name: deptName, department_id: id };
          }
          return r;
        }));
      }
    }

    const existingDept = departmentsList.find(d => d.id === id);
    const mergedDept = existingDept ? { ...existingDept, ...updates } : { ...updates };

    apiUpdateRecord<any>('departments', id, {
      ...(updates.name ? { name: updates.name } : {}),
      ...(updates.code ? { code: updates.code } : {}),
      ...(updates.description !== undefined ? { description: updates.description } : {}),
      ...(updates.hod_name ? { hod_name: updates.hod_name } : {}),
      ...(updates.is_active !== undefined ? { is_active: updates.is_active } : {}),
      updated_at: new Date().toISOString()
    })
      .then(async (res) => {
        if (res.success && (res.updatedCount ?? 0) === 0 && (mergedDept.code || mergedDept.name)) {
          const ins = await apiInsertRecord<any>(
            'departments',
            {
              name: mergedDept.name || 'Department',
              code: (mergedDept.code || mergedDept.name || `DEPT-${id}`).toString().trim().toUpperCase(),
              description: mergedDept.description || '',
              hod_name: mergedDept.hod_name || 'Unassigned',
              is_active: mergedDept.is_active !== undefined ? mergedDept.is_active : true,
              updated_at: new Date().toISOString(),
            },
            { onConflict: 'code' }
          );
          if (ins.success && ins.data?.id) {
            setDepartmentsList(prev => prev.map(d => d.id === id ? { ...d, id: Number(ins.data.id) } : d));
          }
        }
      })
      .catch(err => console.warn('Supabase departments update note:', err));

    return { success: true };
  };

  const deleteDepartment = (id: number): { success: boolean; message?: string } => {
    if (departmentsList.length <= 1) {
      return { success: false, message: 'Cannot delete the only remaining active department.' };
    }
    const target = departmentsList.find(d => d.id === id);
    if (!target) {
      return { success: false, message: 'Department not found.' };
    }
    setDepartmentsList(prev => prev.filter(d => d.id !== id));

    void apiDeleteRecord('departments', id);

    return { success: true };
  };

  // Roles list
  const [rolesList, setRolesList] = useState<AppRole[]>(() => {
    try {
      const saved = localStorage.getItem('sixs_roles_list');
      if (saved) {
        const parsed = JSON.parse(saved);
        if (Array.isArray(parsed) && parsed.length > 0) {
          const existingIds = new Set(parsed.map(r => r.id));
          const missing = INITIAL_APP_ROLES.filter(r => !existingIds.has(r.id));
          return [...parsed, ...missing];
        }
      }
    } catch (e) {
      console.warn('Error reading saved roles list from localStorage:', e);
    }
    return INITIAL_APP_ROLES;
  });

  const addRole = (roleData: Partial<AppRole>): { success: boolean; message?: string } => {
    const roleId = (roleData.id || roleData.label || '').trim();
    if (!roleId) {
      return { success: false, message: 'Role title is required.' };
    }
    const exists = rolesList.some(r => r.id.toLowerCase() === roleId.toLowerCase() || r.label.toLowerCase() === roleId.toLowerCase());
    if (exists) {
      return { success: false, message: `A role with name "${roleId}" already exists.` };
    }
    const newRole: AppRole = {
      id: roleId,
      label: roleData.label?.trim() || roleId,
      department_id: roleData.department_id,
      department_name: roleData.department_name?.trim() || 'General',
      description: roleData.description?.trim() || `Designated role under ${roleData.department_name || 'facility'}`,
      icon: roleData.icon || '💼',
      iconBg: roleData.iconBg || 'bg-blue-100/80',
      iconColor: roleData.iconColor || 'text-blue-600',
      is_system: false,
      is_active: roleData.is_active !== undefined ? roleData.is_active : true,
      show_in_login: roleData.show_in_login !== undefined ? roleData.show_in_login : true,
      created_at: new Date().toISOString().split('T')[0]
    };
    setRolesList(prev => [...prev, newRole]);

    // Also update department's roles list if department specified
    if (newRole.department_name) {
      setDepartmentsList(prev => prev.map(d => {
        if (d.name.toLowerCase() === newRole.department_name?.toLowerCase() || d.id === newRole.department_id) {
          const currentRoles = d.roles || [];
          if (!currentRoles.includes(newRole.id)) {
            return { ...d, roles: [...currentRoles, newRole.id] };
          }
        }
        return d;
      }));
    }

    // Persist to Supabase app_roles table
    apiInsertRecord('app_roles', {
      id: newRole.id,
      label: newRole.label,
      department_id: newRole.department_id || null,
      department_name: newRole.department_name || null,
      description: newRole.description || null,
      icon: newRole.icon || '💼',
      icon_bg: newRole.iconBg || 'bg-blue-100/80',
      icon_color: newRole.iconColor || 'text-blue-600',
      is_system: newRole.is_system || false,
      is_active: newRole.is_active !== undefined ? newRole.is_active : true,
      show_in_login: newRole.show_in_login !== undefined ? newRole.show_in_login : true
    }).catch(err => console.warn('Supabase app_roles insert note:', err));

    return { success: true };
  };

  const updateRole = (id: string, updates: Partial<AppRole>): { success: boolean; message?: string } => {
    setRolesList(prev => prev.map(r => {
      if (r.id === id) {
        return { ...r, ...updates };
      }
      return r;
    }));

    // If department changed, update in departmentsList
    if (updates.department_name) {
      const targetName = updates.label || id;
      setDepartmentsList(prev => prev.map(d => {
        let currentRoles = d.roles || [];
        if (d.name.toLowerCase() === updates.department_name?.toLowerCase()) {
          if (!currentRoles.includes(targetName)) {
            currentRoles = [...currentRoles, targetName];
          }
        } else {
          currentRoles = currentRoles.filter(rn => rn !== id && rn !== targetName);
        }
        return { ...d, roles: currentRoles };
      }));
    }

    const existingRole = rolesList.find(r => r.id === id);
    const mergedRole: Partial<AppRole> = existingRole ? { ...existingRole, ...updates } : { id, ...updates };

    // Persist to Supabase app_roles table (insert/upsert if default role isn't seeded yet)
    apiUpdateRecord('app_roles', id, {
      ...(updates.label ? { label: updates.label } : {}),
      ...(updates.department_name ? { department_name: updates.department_name } : {}),
      ...(updates.department_id !== undefined ? { department_id: updates.department_id } : {}),
      ...(updates.description !== undefined ? { description: updates.description } : {}),
      ...(updates.icon ? { icon: updates.icon } : {}),
      ...(updates.iconBg ? { icon_bg: updates.iconBg } : {}),
      ...(updates.iconColor ? { icon_color: updates.iconColor } : {}),
      ...(updates.is_active !== undefined ? { is_active: updates.is_active } : {}),
      ...(updates.show_in_login !== undefined ? { show_in_login: updates.show_in_login } : {}),
      updated_at: new Date().toISOString()
    })
      .then((res) => {
        if (res.success && (res.updatedCount ?? 0) === 0) {
          void apiInsertRecord(
            'app_roles',
            {
              id,
              label: mergedRole.label || id,
              department_id: mergedRole.department_id || null,
              department_name: mergedRole.department_name || null,
              description: mergedRole.description || null,
              icon: mergedRole.icon || '💼',
              icon_bg: mergedRole.iconBg || 'bg-blue-100/80',
              icon_color: mergedRole.iconColor || 'text-blue-600',
              is_system: mergedRole.is_system || false,
              is_active: mergedRole.is_active !== undefined ? mergedRole.is_active : true,
              show_in_login: mergedRole.show_in_login !== undefined ? mergedRole.show_in_login : true,
              updated_at: new Date().toISOString()
            },
            { onConflict: 'id' }
          );
        }
      })
      .catch(err => console.warn('Supabase app_roles update note:', err));

    return { success: true };
  };

  const deleteRole = (id: string): { success: boolean; message?: string } => {
    const target = rolesList.find(r => r.id === id);
    if (!target) {
      return { success: false, message: 'Role not found.' };
    }
    if (target.is_system) {
      return { success: false, message: `"${target.label}" is a protected core system role and cannot be deleted.` };
    }
    setRolesList(prev => prev.filter(r => r.id !== id));
    // Remove from any departments
    setDepartmentsList(prev => prev.map(d => ({
      ...d,
      roles: (d.roles || []).filter(rn => rn !== id)
    })));

    // Delete from Supabase app_roles table
    apiDeleteRecord('app_roles', id).catch(err => console.warn('Supabase app_roles delete note:', err));

    return { success: true };
  };

  const [role, setRoleState] = useState<UserRole>(() => {
    return normalizeSystemRole(user?.role);
  });

  const [isSupabaseConnected] = useState<boolean>(isSupabaseConfigured);

  // Restore the signed-in user from the persisted Supabase Auth session and keep it in sync.
  useEffect(() => {
    // Remove the pre-hardening client-side "session" so it can never be trusted again.
    try { localStorage.removeItem('sixs_user'); } catch { /* ignore */ }
    if (!isSupabaseConfigured) {
      setAuthLoading(false);
      return;
    }
    let cancelled = false;
    const restore = async () => {
      try {
        const { data } = await supabase.auth.getSession();
        if (!data?.session) return;
        const res = await authFetch('/api/auth/me');
        const body = await res.json().catch(() => null);
        let profile = res.ok && body?.success ? body.profile : null;
        if (!profile) {
          const { data: own } = await supabase
            .from('profiles')
            .select('id, email, full_name, role, username, is_active, is_suspended, branch_id, branch_name, centre_head_permission, registration_id')
            .eq('id', data.session.user.id)
            .maybeSingle();
          profile = own;
        }
        if (!profile || profile.is_active === false || profile.is_suspended) {
          await supabase.auth.signOut();
          return;
        }
        if (!cancelled) applySignedInProfile(profile);
      } catch (err) {
        console.warn('Session restore failed:', err);
      } finally {
        if (!cancelled) setAuthLoading(false);
      }
    };
    void restore();
    const { data: sub } = supabase.auth.onAuthStateChange((event) => {
      if (event === 'SIGNED_OUT') {
        setUser(null);
      }
    });
    return () => {
      cancelled = true;
      sub?.subscription?.unsubscribe();
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  // Sync branch to localStorage
  useEffect(() => {
    if (activeBranch) {
      localStorage.setItem('sixs_branch_id', String(activeBranch.id));
    }
  }, [activeBranch]);

  // Sync branchesList to localStorage
  useEffect(() => {
    try {
      localStorage.setItem('sixs_branches_list', JSON.stringify(branchesList));
    } catch (e) {
      console.error('Error saving branches to localStorage:', e);
    }
  }, [branchesList]);

  // Sync departmentsList to localStorage
  useEffect(() => {
    try {
      localStorage.setItem('sixs_departments_list', JSON.stringify(departmentsList));
    } catch (e) {
      console.error('Error saving departments to localStorage:', e);
    }
  }, [departmentsList]);

  // Sync rolesList to localStorage
  useEffect(() => {
    try {
      localStorage.setItem('sixs_roles_list', JSON.stringify(rolesList));
    } catch (e) {
      console.error('Error saving roles to localStorage:', e);
    }
  }, [rolesList]);

  // Sync usersList to localStorage
  useEffect(() => {
    localStorage.setItem('sixs_users_list', JSON.stringify(usersList));
  }, [usersList]);

  // Sync joining submissions to localStorage
  useEffect(() => {
    localStorage.setItem('sixs_joining_submissions', JSON.stringify(joiningSubmissions));
  }, [joiningSubmissions]);

  const addJoiningSubmission = (sub: JoiningSubmission) => {
    setJoiningSubmissions(prev => [sub, ...prev]);

    // Persist to Supabase joining_submissions table
    apiInsertRecord('joining_submissions', {
      id: sub.id,
      full_name: sub.full_name,
      email: sub.email,
      contact_number: sub.contact_number,
      department: sub.department,
      position_job_title: sub.position_job_title,
      joining_date: sub.joining_date || null,
      gender: sub.gender || null,
      dob: sub.dob || null,
      blood_group: sub.blood_group || null,
      permanent_address: sub.permanent_address || null,
      permanent_city: sub.permanent_city || null,
      permanent_state: sub.permanent_state || null,
      permanent_postal_code: sub.permanent_postal_code || null,
      bank_name: sub.bank_name || null,
      account_number: sub.account_number || null,
      ifsc_code: sub.ifsc_code || null,
      pan_number: sub.pan_number || null,
      emergency_contact_name: sub.emergency_contact_name || null,
      emergency_contact_phone: sub.emergency_contact_phone || null,
      emergency_contact_relation: sub.emergency_contact_relation || null,
      documents: sub.documents || []
    }).catch(err => console.warn('Supabase joining_submissions insert note:', err));
  };

  const deleteJoiningSubmission = async (
    submissionId: string
  ): Promise<{ success: boolean; message?: string }> => {
    if (isSupabaseConfigured) {
      const dbRes = await apiDeleteRecord('joining_submissions', submissionId);
      if (!dbRes.success) {
        return {
          success: false,
          message: dbRes.error || 'Failed to delete joining submission from database.',
        };
      }
    }

    setJoiningSubmissions((prev) => {
      const next = prev.filter((s) => s.id !== submissionId);
      try {
        localStorage.setItem('sixs_joining_submissions', JSON.stringify(next));
      } catch {
        // Ignore storage error
      }
      return next;
    });

    return { success: true };
  };

  const onboardCandidateSubmission = async (
    submissionId: string,
    accountData: OnboardAccountData
  ): Promise<{ success: boolean; message?: string; warning?: string }> => {
    const candidate = joiningSubmissions.find(s => s.id === submissionId);
    if (!candidate) {
      return { success: false, message: 'Candidate submission not found.' };
    }

    const branch = branchesList.find(b => b.id === accountData.branch_id) || activeBranch;

    // Create user account directly in Supabase first
    const createRes = await createUser({
      username: accountData.username.trim(),
      role: accountData.role,
      full_name: candidate.full_name,
      email: candidate.email,
      password: accountData.password.trim(),
      branch_id: branch.id,
      branch_name: branch.name,
      is_active: true,
      is_locked: false,
      centre_head_permission: accountData.role === 'Centre Head',
      department_ids: accountData.department_ids,
      primary_department_id: accountData.primary_department_id
    });

    if (!createRes.success) {
      return createRes;
    }

    // Mark submission as onboarded
    const nowStr = new Date().toLocaleString([], {
      year: 'numeric', month: 'short', day: 'numeric',
      hour: '2-digit', minute: '2-digit'
    });

    const onboardedRole = accountData.role;
    const onboardedBranch = branch.name;
    const initialPassword = accountData.password.trim();
    const onboardedUsername = accountData.username.trim();

    setJoiningSubmissions(prev => prev.map(s => {
      if (s.id === submissionId) {
        return {
          ...s,
          onboarded_at: nowStr,
          onboarded_username: onboardedUsername,
          initial_password: initialPassword,
          onboarded_role: onboardedRole,
          onboarded_branch: onboardedBranch
        };
      }
      return s;
    }));

    // Update Supabase joining_submissions record (with graceful fallback if columns are still being migrated)
    apiUpdateRecord('joining_submissions', submissionId, {
      onboarded_at: new Date().toISOString(),
      onboarded_username: onboardedUsername,
      initial_password: initialPassword,
      onboarded_role: onboardedRole,
      onboarded_branch: onboardedBranch,
      user_id: createRes.user?.id || null
    }).catch(err => {
      console.warn('Supabase joining_submissions extended update note, attempting base update:', err);
      apiUpdateRecord('joining_submissions', submissionId, {
        onboarded_at: new Date().toISOString(),
        onboarded_username: onboardedUsername
      }).catch(e => console.warn('Supabase joining_submissions fallback note:', e));
    });

    return { success: true };
  };

  // Synchronize all candidate submissions and credentials with Supabase database
  const syncSubmissionsToDatabase = async (): Promise<{ success: boolean; count: number; message: string }> => {
    try {
      const dbSubs = await apiGetTable<JoiningSubmission>('joining_submissions') || [];
      const dbMap = new Map<string, JoiningSubmission>();
      dbSubs.forEach(s => dbMap.set(s.id, s));

      let syncedCount = 0;
      const updatedList = [...joiningSubmissions];

      for (let i = 0; i < updatedList.length; i++) {
        const sub = updatedList[i];
        let subUpdated = false;
        let candidateToSave = { ...sub };

        // Backfill credentials from usersList if onboarded but missing details
        const isOnboarded = Boolean(candidateToSave.onboarded_at || candidateToSave.onboarded_username);
        if (isOnboarded && (!candidateToSave.initial_password || !candidateToSave.onboarded_role || !candidateToSave.onboarded_branch)) {
          const matched = usersList.find(u =>
            (candidateToSave.onboarded_username && u.username.toLowerCase() === candidateToSave.onboarded_username.toLowerCase()) ||
            (candidateToSave.email && u.email && u.email.toLowerCase() === candidateToSave.email.toLowerCase())
          );
          if (matched) {
            candidateToSave = {
              ...candidateToSave,
              initial_password: candidateToSave.initial_password || matched.password || 'password123',
              onboarded_role: candidateToSave.onboarded_role || matched.role,
              onboarded_branch: candidateToSave.onboarded_branch || matched.branch_name,
              user_id: candidateToSave.user_id || matched.id
            };
            subUpdated = true;
          }
        }

        // If missing in Supabase DB, insert it
        if (!dbMap.has(sub.id)) {
          await apiInsertRecord('joining_submissions', {
            id: candidateToSave.id,
            full_name: candidateToSave.full_name,
            email: candidateToSave.email,
            contact_number: candidateToSave.contact_number,
            department: candidateToSave.department,
            position_job_title: candidateToSave.position_job_title,
            joining_date: candidateToSave.joining_date || null,
            gender: candidateToSave.gender || null,
            dob: candidateToSave.dob || null,
            blood_group: candidateToSave.blood_group || null,
            permanent_address: candidateToSave.permanent_address || null,
            permanent_city: candidateToSave.permanent_city || null,
            permanent_state: candidateToSave.permanent_state || null,
            permanent_postal_code: candidateToSave.permanent_postal_code || null,
            bank_name: candidateToSave.bank_name || null,
            account_number: candidateToSave.account_number || null,
            ifsc_code: candidateToSave.ifsc_code || null,
            pan_number: candidateToSave.pan_number || null,
            emergency_contact_name: candidateToSave.emergency_contact_name || null,
            emergency_contact_phone: candidateToSave.emergency_contact_phone || null,
            emergency_contact_relation: candidateToSave.emergency_contact_relation || null,
            documents: candidateToSave.documents || [],
            onboarded_at: candidateToSave.onboarded_at || null,
            onboarded_username: candidateToSave.onboarded_username || null,
            initial_password: candidateToSave.initial_password || null,
            onboarded_role: candidateToSave.onboarded_role || null,
            onboarded_branch: candidateToSave.onboarded_branch || null,
            user_id: candidateToSave.user_id || null
          });
          syncedCount++;
        } else if (subUpdated) {
          // If already in DB but we backfilled credentials, update it
          await apiUpdateRecord('joining_submissions', candidateToSave.id, {
            initial_password: candidateToSave.initial_password,
            onboarded_role: candidateToSave.onboarded_role,
            onboarded_branch: candidateToSave.onboarded_branch,
            user_id: candidateToSave.user_id
          });
          syncedCount++;
        }

        updatedList[i] = candidateToSave;
      }

      setJoiningSubmissions(updatedList);
      return {
        success: true,
        count: syncedCount,
        message: `Successfully synchronized ${syncedCount} candidate submissions and credentials with Supabase.`
      };
    } catch (err: any) {
      console.error('Error synchronizing submissions to database:', err);
      return {
        success: false,
        count: 0,
        message: err?.message || 'Failed to sync submissions to database.'
      };
    }
  };

  // Automatically backfill existing onboarded submissions when user accounts load
  useEffect(() => {
    if (usersList.length === 0 || joiningSubmissions.length === 0) return;

    let hasUpdates = false;
    const updated = joiningSubmissions.map(sub => {
      const isOnboarded = Boolean(sub.onboarded_at || sub.onboarded_username);
      if (isOnboarded && (!sub.initial_password || !sub.onboarded_role || !sub.onboarded_branch)) {
        const matched = usersList.find(u =>
          (sub.onboarded_username && u.username.toLowerCase() === sub.onboarded_username.toLowerCase()) ||
          (sub.email && u.email && u.email.toLowerCase() === sub.email.toLowerCase())
        );
        if (matched) {
          hasUpdates = true;
          const patch = {
            initial_password: sub.initial_password || matched.password || 'password123',
            onboarded_role: sub.onboarded_role || matched.role,
            onboarded_branch: sub.onboarded_branch || matched.branch_name,
            user_id: sub.user_id || matched.id
          };
          apiUpdateRecord('joining_submissions', sub.id, patch).catch(e =>
            console.warn('Backfill update to joining_submissions note:', e)
          );
          return { ...sub, ...patch };
        }
      }
      return sub;
    });

    if (hasUpdates) {
      setJoiningSubmissions(updated);
    }
  }, [usersList]);

  // Workspace preview switching is limited to verified IT Support accounts (role comes from the server).
  const canSwitchRole = Boolean(user && user.primary_role === 'IT Support');

  const setRole = (newRole: UserRole) => {
    if (!canSwitchRole) {
      return;
    }
    const effectiveRole = normalizeSystemRole(newRole);
    setRoleState(effectiveRole);
    if (user) {
      const preservedPrimary = user.primary_role || user.role;
      const updated: UserProfile = {
        ...user,
        role: effectiveRole,
        primary_role: preservedPrimary,
      };
      // Match real existing user with this role when switching workspace preview
      const matchedPreviewUser = usersList.find(
        (u) =>
          u.is_active !== false &&
          !u.is_locked &&
          normalizeSystemRole(u.role) === effectiveRole
      );
      if (matchedPreviewUser) {
        updated.full_name = matchedPreviewUser.full_name || matchedPreviewUser.username;
      }
      if (effectiveRole === 'IT Support') {
        updated.department_name = 'IT Infrastructure & Security';
      } else {
        updated.department_name = `${effectiveRole} Workspace`;
      }
      setUser(updated);
    }
  };

  // Create user (called by IT Support in ITControlView or onboarding)
  const createUser = async (
    newUserData: NewUserAccount
  ): Promise<{ success: boolean; message?: string; warning?: string; user?: UserAccount }> => {
    const cleanUsername = newUserData.username.trim();
    const rawEmail = (newUserData.email || '').trim();
    const cleanEmail = rawEmail
      ? rawEmail.toLowerCase()
      : cleanUsername.includes('@')
        ? cleanUsername.toLowerCase()
        : `${cleanUsername.toLowerCase().replace(/[^a-z0-9._-]/g, '') || 'user'}@sixscss.com`;
    const cleanPassword = (newUserData.password || '').trim();

    if (!cleanUsername || !newUserData.full_name?.trim()) {
      return { success: false, message: 'Full name and username are required.' };
    }
    if (cleanPassword.length < 6) {
      return { success: false, message: 'Password must be at least 6 characters long.' };
    }

    // Check if username or email already exists
    const exists = usersList.some(u =>
      u.username.toLowerCase() === cleanUsername.toLowerCase() ||
      (cleanEmail && u.email && u.email.toLowerCase() === cleanEmail.toLowerCase())
    );

    if (exists) {
      return {
        success: false,
        message: `An account with username "${cleanUsername}" or email "${cleanEmail}" already exists.`
      };
    }

    const branch = branchesList.find(b => b.id === newUserData.branch_id) || branchesList[0] || activeBranch;
    const payload = {
      username: cleanUsername,
      email: cleanEmail,
      full_name: newUserData.full_name.trim(),
      role: newUserData.role,
      password: cleanPassword,
      branch_id: branch.id,
      branch_name: branch.name,
      is_active: newUserData.is_active !== undefined ? newUserData.is_active : true,
      is_locked: newUserData.is_locked || false,
      centre_head_permission: newUserData.centre_head_permission || false,
      department_ids: newUserData.department_ids || [],
      primary_department_id: newUserData.primary_department_id
    };

    try {
      const res = await authFetch('/api/users', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
      });
      const data = await res.json().catch(() => null);
      if (res.ok && data?.success && data.user) {
        const persistedUser: UserAccount = {
          ...data.user,
          password: cleanPassword
        };
        setUsersList(prev => [persistedUser, ...prev.filter(u => u.id !== persistedUser.id)]);
        return { success: true, user: persistedUser, warning: data.warning };
      }

      return {
        success: false,
        message: String(data?.message || `User creation failed (HTTP ${res.status}).`)
      };
    } catch {
      return {
        success: false,
        message: 'User management service is unreachable. Please check the server connection and try again.'
      };
    }
  };

  const updateUser = async (
    id: string,
    updates: Partial<UserAccount>
  ): Promise<{ success: boolean; message?: string }> => {
    const targetUser = usersList.find(u => u.id === id);
    setUsersList(prev => prev.map(u => (u.id === id ? { ...u, ...updates } : u)));

    if (updates.role !== undefined) {
      const nextRole = updates.role;
      setJoiningSubmissions(prev =>
        prev.map(s => {
          const matched =
            s.user_id === id ||
            (targetUser?.email && s.email?.toLowerCase() === targetUser.email.toLowerCase()) ||
            (targetUser?.username && s.onboarded_username?.toLowerCase() === targetUser.username.toLowerCase());
          if (!matched) return s;
          void apiUpdateRecord('joining_submissions', s.id, { onboarded_role: nextRole }).catch(() => {});
          return { ...s, onboarded_role: nextRole };
        })
      );
    }

    if (/^[0-9a-f]{8}-[0-9a-f]{4}-/i.test(id)) {
      const profileUpdates: Record<string, any> = {
        updated_at: new Date().toISOString(),
      };
      if (updates.full_name !== undefined) profileUpdates.full_name = updates.full_name;
      if (updates.username !== undefined) profileUpdates.username = updates.username;
      if (updates.email !== undefined) profileUpdates.email = String(updates.email).trim().toLowerCase();
      if (updates.role !== undefined) profileUpdates.role = updates.role;
      if (updates.branch_id !== undefined) profileUpdates.branch_id = updates.branch_id;
      if (updates.branch_name !== undefined) profileUpdates.branch_name = updates.branch_name;
      if (updates.is_active !== undefined) profileUpdates.is_active = updates.is_active;
      if (updates.is_locked !== undefined) profileUpdates.is_suspended = updates.is_locked;
      if (updates.centre_head_permission !== undefined) profileUpdates.centre_head_permission = updates.centre_head_permission;

      try {
        const res = await authFetch(`/api/users/${encodeURIComponent(id)}`, {
          method: 'PUT',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(updates)
        });
        const data = await res.json().catch(() => null);
        if (res.ok && data?.success) return { success: true };
        if (data && res.status !== 404) {
          if (targetUser) setUsersList(prev => prev.map(u => (u.id === id ? targetUser : u)));
          return { success: false, message: data.message || `Update failed (HTTP ${res.status}).` };
        }
      } catch {
        // Fallback to direct public.profiles update when /api/users backend is unavailable
      }

      const profRes = await apiUpdateRecord('profiles', id, profileUpdates);
      if (!profRes.success) {
        if (targetUser) {
          setUsersList(prev => prev.map(u => (u.id === id ? targetUser : u)));
        }
        return { success: false, message: profRes.error || 'Failed to update user in database.' };
      }

      if (updates.role !== undefined && isSupabaseConfigured) {
        const cleanRole = String(updates.role).trim();
        // Every internal staff member has a staff row (same rule as server/userApi.js); portal users do not.
        const isStaff = !/^(athletes?|visitors?|interns?|college coordinators?|college\/company)$/i.test(cleanRole);
        try {
          const { data: existingStaff } = await supabase
            .from('staff')
            .select('id')
            .eq('user_id', id)
            .limit(1);
          if (existingStaff && existingStaff.length > 0) {
            await supabase
              .from('staff')
              .update({ designation: cleanRole, is_active: isStaff, updated_at: new Date().toISOString() })
              .eq('user_id', id);
          } else if (isStaff && targetUser) {
            await supabase.from('staff').insert([
              {
                user_id: id,
                staff_id: `CSS-STF-${Date.now().toString(36).toUpperCase()}`,
                full_name: updates.full_name || targetUser.full_name,
                email: updates.email || targetUser.email,
                designation: cleanRole,
                is_active: true,
              },
            ]);
          }
        } catch {
          // Non-blocking staff sync
        }
      }
    }

    return { success: true };
  };

  const deleteUser = (id: string) => {
    setUsersList(prev => prev.filter(u => u.id !== id));
    if (/^[0-9a-f]{8}-[0-9a-f]{4}-/i.test(id)) {
      void (async () => {
        try {
          const res = await authFetch(`/api/users/${encodeURIComponent(id)}`, {
            method: 'DELETE'
          });
          const data = await res.json().catch(() => null);
          if (res.ok && data?.success) return;
        } catch {
          // Fallback to direct public.profiles delete when /api/users backend is unavailable
        }
        await apiDeleteRecord('profiles', id);
      })();
    }
  };

  /** Build the in-app user from a server-verified profile row. */
  const applySignedInProfile = (profile: any) => {
    const resolvedRole = normalizeSystemRole(profile.role);
    const matchedBranch =
      branchesList.find((b) => Number(b.id) === Number(profile.branch_id)) || activeBranch;
    const userProfile: UserProfile = {
      id: profile.id,
      email: profile.email,
      full_name: (profile.full_name || '').trim() || profile.username || profile.email,
      role: resolvedRole,
      primary_role: resolvedRole,
      branch_id: matchedBranch.id,
      branch_name: matchedBranch.name,
      department_name: resolvedRole === 'Specialist' ? 'Clinical Science' : undefined,
    };
    setUser(userProfile);
    setRoleState(resolvedRole);
    setActiveBranch(matchedBranch);
  };

  /**
   * Sign in through the server (legacy admin_login.php rules: username/e-mail + role,
   * deactivated / suspended refusal, 5-failure lockout). Passwords are verified by
   * Supabase Auth on the server; the browser only receives the resulting session.
   */
  const loginWithCredentials = async (
    username: string,
    password: string,
    selectedRole: string,
    extraCollege?: string
  ): Promise<{ success: boolean; message?: string }> => {
    if (!isSupabaseConfigured) {
      return { success: false, message: 'Supabase is not configured for this deployment.' };
    }
    let body: any = null;
    let status = 0;
    try {
      const res = await fetch('/api/auth/login', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          username: username.trim(),
          password,
          role: selectedRole,
          college: extraCollege || undefined,
        }),
      });
      status = res.status;
      body = await res.json().catch(() => null);
    } catch {
      return { success: false, message: 'Authentication service is unreachable. Please try again shortly.' };
    }

    if (!body?.success || !body.session) {
      return {
        success: false,
        message: body?.message || `Sign-in failed (HTTP ${status || 'n/a'}).`,
      };
    }

    const { error: sessionErr } = await supabase.auth.setSession({
      access_token: body.session.access_token,
      refresh_token: body.session.refresh_token,
    });
    if (sessionErr) {
      return { success: false, message: `Could not start session: ${sessionErr.message}` };
    }

    applySignedInProfile(body.profile);
    return { success: true };
  };

  /** Legacy change_my_password.php: verifies the current password before updating it. */
  const changePassword = async (
    currentPassword: string,
    newPassword: string
  ): Promise<{ success: boolean; message: string }> => {
    try {
      const res = await authFetch('/api/auth/change-password', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ currentPassword, newPassword }),
      });
      const data = await res.json().catch(() => null);
      if (res.ok && data?.success) {
        return { success: true, message: data.message || 'Password updated successfully.' };
      }
      return { success: false, message: data?.message || `Password change failed (HTTP ${res.status}).` };
    } catch {
      return { success: false, message: 'Password service is unreachable. Please try again.' };
    }
  };

  const logout = () => {
    try { localStorage.removeItem('sixs_user'); } catch { /* ignore */ }
    setUser(null);
    setRoleState('Admin');
    if (isSupabaseConfigured) {
      void (async () => {
        // Upload anything still queued before the session ends, then drop cached records.
        await prepareSignOut();
        await supabase.auth.signOut();
      })().catch((e) => console.warn('Supabase sign out error:', e));
    }
  };

  return (
    <AuthContext.Provider
      value={{
        user,
        role,
        canSwitchRole,
        setRole,
        activeBranch,
        setActiveBranch,
        branchesList,
        branches: branchesList,
        addBranch,
        updateBranch,
        deleteBranch,
        departmentsList,
        addDepartment,
        updateDepartment,
        deleteDepartment,
        isSupabaseConnected,
        rolesList,
        addRole,
        updateRole,
        deleteRole,
        usersList,
        refreshUsers,
        createUser,
        updateUser,
        deleteUser,
        joiningSubmissions,
        addJoiningSubmission,
        deleteJoiningSubmission,
        onboardCandidateSubmission,
        syncSubmissionsToDatabase,
        loginWithCredentials,
        authLoading,
        changePassword,
        logout
      }}
    >
      {children}
    </AuthContext.Provider>
  );
};

export const useAuth = () => {
  const context = useContext(AuthContext);
  if (!context) {
    throw new Error('useAuth must be used within an AuthProvider');
  }
  return context;
};
