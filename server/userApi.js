import { supabaseAdmin, isSupabaseConfigured } from './supabase.js';

/**
 * Keep the IT-issued password (shown to IT for hand-over, legacy staff credential mail)
 * in a table only IT Support / Super Admin can read — never in profiles or JWT metadata.
 */
async function storeInitialPassword(userId, password) {
  if (!userId || !password) return;
  const { error } = await supabaseAdmin
    .from('profile_credentials')
    .upsert({ user_id: userId, initial_password: password, updated_at: new Date().toISOString() }, { onConflict: 'user_id' });
  if (error) console.warn('profile_credentials upsert notice:', error.message);
}

/**
 * Fetch all users from Supabase (combining auth.users and public.profiles)
 */
export async function getUsersFromSupabase({ includeCredentials = false } = {}) {
  if (!isSupabaseConfigured() || !supabaseAdmin) {
    return { success: false, message: 'Supabase is not configured' };
  }

  try {
    const { data: authData, error: authErr } = await supabaseAdmin.auth.admin.listUsers({ perPage: 1000 });
    if (authErr) {
      return { success: false, message: authErr.message };
    }

    const { data: profData, error: profErr } = await supabaseAdmin.from('profiles').select('*');
    if (profErr) {
      console.warn('Warning reading profiles table:', profErr.message);
    }

    const profMap = new Map((profData || []).map((p) => [p.id, p]));
    // Initial (IT-issued) passwords are only disclosed to the IT console (legacy it_dashboard users tab).
    let credMap = new Map();
    if (includeCredentials) {
      const { data: creds } = await supabaseAdmin.from('profile_credentials').select('user_id, initial_password');
      credMap = new Map((creds || []).map((c) => [c.user_id, c.initial_password]));
    }

    const users = (authData?.users || []).map((u) => {
      const prof = profMap.get(u.id) || {};
      const meta = u.user_metadata || {};

      return {
        id: u.id,
        username: prof.username || meta.username || u.email?.split('@')[0] || 'user',
        email: u.email || '',
        full_name: prof.full_name || meta.full_name || u.email || 'User',
        role: prof.role || meta.role || 'Specialist',
        password: includeCredentials ? credMap.get(u.id) || '' : '',
        branch_id: prof.branch_id || meta.branch_id || 1,
        branch_name: prof.branch_name || meta.branch_name || 'Bengaluru - Main High Performance Centre',
        is_active: prof.is_active !== undefined ? prof.is_active : true,
        is_locked: prof.is_suspended || false,
        centre_head_permission: prof.centre_head_permission || false,
        registration_id: prof.registration_id ?? null,
        last_login: u.last_sign_in_at ? new Date(u.last_sign_in_at).toLocaleString() : 'Never',
        created_at: u.created_at
      };
    });

    return { success: true, users };
  } catch (err) {
    console.error('Error fetching users from Supabase:', err);
    return { success: false, message: err.message };
  }
}

/** Roles that appear as bookable specialists (same list as isClinicalSpecialistRole in src/lib/supabase.ts). */
const CLINICAL_ROLES = [
  'specialist', 'physio', 'doctor', 'coach', 'centre head', 'center head', 'department head',
  'nutrition', 'psychology', 'biomechan', 'counsellor',
];
const isClinicalRole = (role) => CLINICAL_ROLES.some((r) => String(role || '').toLowerCase().includes(r));

/**
 * Every internal staff member gets a public.staff row (attendance, leave and payroll link to it). Only clinical roles
 * are bookable: the booking lists filter by role (filterStaffByExistingUsers / isClinicalSpecialistRole).
 * Portal users (athletes, visitors, interns, college coordinators) are not staff.
 */
const NON_STAFF_ROLES = ['athlete', 'visitor', 'intern', 'college coordinator', 'college/company'];
const isInternalStaffRole = (role) => {
  const r = String(role || '').trim().toLowerCase();
  return Boolean(r) && !NON_STAFF_ROLES.some((x) => r === x || r === `${x}s`);
};

const newStaffCode = () => `CSS-STF-${Date.now().toString(36).toUpperCase()}`;

/**
 * Create the staff row of a new specialist together with every department they work in.
 * No department is guessed: without one, the specialist cannot be booked until it is assigned.
 * @returns {Promise<string | null>} an error message, or null when everything was saved
 */
export async function createStaffWithDepartments(db, { userId, fullName, email, designation, departmentIds, primaryDepartmentId }) {
  const ids = [...new Set((Array.isArray(departmentIds) ? departmentIds : []).map(Number).filter((n) => n > 0))];
  const primaryId = ids.includes(Number(primaryDepartmentId)) ? Number(primaryDepartmentId) : ids[0] ?? null;

  const { data: staff, error } = await db
    .from('staff')
    .insert([{
      user_id: userId,
      staff_id: newStaffCode(),
      full_name: fullName,
      email,
      designation,
      primary_department_id: primaryId,
      is_active: true,
    }])
    .select('id')
    .single();
  if (error || !staff?.id) return error?.message || 'The staff record was not created.';
  if (ids.length === 0) return null;

  const { error: mapError } = await db.from('specialist_departments').insert(
    ids.map((id) => ({ staff_id: staff.id, department_id: id, is_primary: id === primaryId, is_active: true }))
  );
  return mapError ? mapError.message : null;
}

/**
 * Create a user in Supabase Auth & public.profiles
 */
export async function createUserInSupabase(userData) {
  if (!isSupabaseConfigured() || !supabaseAdmin) {
    return { success: false, message: 'Supabase is not configured' };
  }

  try {
    const cleanUsername = (userData.username || '').trim();
    const cleanFullName = (userData.full_name || '').trim();
    const cleanRole = (userData.role || 'Specialist').trim();
    const rawEmail = (userData.email || '').trim();
    const cleanEmail = rawEmail
      ? rawEmail.toLowerCase()
      : cleanUsername.includes('@')
      ? cleanUsername.toLowerCase()
      : `${cleanUsername.toLowerCase().replace(/[^a-z0-9._-]/g, '') || 'user'}@sixscss.com`;
    const cleanPassword = String(userData.password || '').trim();
    if (cleanPassword.length < 6) {
      return { success: false, message: 'Password must be at least 6 characters long.' };
    }
    const branchId = userData.branch_id || 1;
    const branchName = userData.branch_name || 'Bengaluru - Main High Performance Centre';

    // 1. Create user in Supabase Auth (use Admin API when service role key is set; else signUp fallback)
    const metadata = {
      username: cleanUsername,
      full_name: cleanFullName,
      role: cleanRole,
      branch_id: branchId,
      branch_name: branchName,
      centre_head_permission: userData.centre_head_permission || false
    };

    let newUser = null;
    if (process.env.SUPABASE_SERVICE_ROLE_KEY) {
      const authRes = await supabaseAdmin.auth.admin.createUser({
        email: cleanEmail,
        password: cleanPassword,
        email_confirm: true,
        user_metadata: metadata
      });
      if (!authRes.error && authRes.data?.user) {
        newUser = authRes.data.user;
      } else if (authRes.error && !/not allowed|not_admin/i.test(authRes.error.message || '')) {
        return { success: false, message: authRes.error.message };
      }
    }

    if (!newUser) {
      return {
        success: false,
        message: process.env.SUPABASE_SERVICE_ROLE_KEY
          ? 'Failed to create Auth user in Supabase.'
          : 'SUPABASE_SERVICE_ROLE_KEY is required on the server to create user accounts.'
      };
    }

    // 2. Upsert complete profile details into public.profiles table
    const baseProfile = {
      id: newUser.id,
      email: cleanEmail,
      full_name: cleanFullName,
      role: cleanRole,
      phone: userData.phone || null,
      is_active: userData.is_active !== undefined ? userData.is_active : true,
      is_suspended: userData.is_locked || false,
      centre_head_permission: userData.centre_head_permission || false,
      username: cleanUsername,
      branch_name: branchName,
      updated_at: new Date().toISOString()
    };

    const { error: extErr } = await supabaseAdmin
      .from('profiles')
      .upsert({ ...baseProfile, branch_id: branchId }, { onConflict: 'id' });
    if (extErr) {
      // Retry without branch_id in case selected branch is not yet in public.branches
      const { error: retryErr } = await supabaseAdmin
        .from('profiles')
        .upsert({ ...baseProfile, branch_id: null }, { onConflict: 'id' });
      if (retryErr) {
        console.warn('Profile upsert fallback notice:', retryErr.message);
      }
    }

    await storeInitialPassword(newUser.id, cleanPassword);

    // 3. Every internal staff member gets a staff record; clinicians also get their departments
    let warning;
    if (isInternalStaffRole(cleanRole)) {
      const staffError = await createStaffWithDepartments(supabaseAdmin, {
        userId: newUser.id,
        fullName: cleanFullName,
        email: cleanEmail,
        designation: cleanRole,
        departmentIds: userData.department_ids,
        primaryDepartmentId: userData.primary_department_id
      });
      if (staffError) {
        console.warn('Staff record / departments not saved:', staffError);
        warning = isClinicalRole(cleanRole)
          ? `The account was created, but the departments were not saved: ${staffError}. Set them in the Departments column of the user list (User & Access).`
          : `The account was created, but the staff record was not saved: ${staffError}.`;
      }
    }

    const formattedAccount = {
      id: newUser.id,
      username: cleanUsername,
      email: cleanEmail,
      full_name: cleanFullName,
      role: cleanRole,
      password: cleanPassword,
      branch_id: branchId,
      branch_name: branchName,
      is_active: userData.is_active !== undefined ? userData.is_active : true,
      is_locked: userData.is_locked || false,
      centre_head_permission: userData.centre_head_permission || false,
      last_login: 'Never'
    };

    return { success: true, user: formattedAccount, ...(warning ? { warning } : {}) };
  } catch (err) {
    console.error('Error creating user in Supabase:', err);
    return { success: false, message: err.message };
  }
}

/**
 * Update a user in Supabase
 */
export async function updateUserInSupabase(id, updates) {
  if (!isSupabaseConfigured() || !supabaseAdmin) {
    return { success: false, message: 'Supabase is not configured' };
  }

  try {
    // 1. Update Auth metadata & password if provided (requires service role key)
    const authUpdates = {};
    if (updates.password && String(updates.password).trim().length >= 6) {
      authUpdates.password = String(updates.password).trim();
    }
    if (updates.email) authUpdates.email = String(updates.email).trim().toLowerCase();

    const meta = {};
    if (updates.full_name) meta.full_name = updates.full_name;
    if (updates.username) meta.username = updates.username;
    if (updates.role) meta.role = updates.role;
    if (updates.branch_id !== undefined) meta.branch_id = updates.branch_id;
    if (updates.branch_name) meta.branch_name = updates.branch_name;
    if (updates.centre_head_permission !== undefined) meta.centre_head_permission = updates.centre_head_permission;

    if (Object.keys(meta).length > 0) {
      authUpdates.user_metadata = meta;
    }

    if (Object.keys(authUpdates).length > 0 && process.env.SUPABASE_SERVICE_ROLE_KEY) {
      const { error: authUpdErr } = await supabaseAdmin.auth.admin.updateUserById(id, authUpdates);
      if (authUpdErr && !/not allowed|not_admin/i.test(authUpdErr.message || '')) {
        return { success: false, message: authUpdErr.message };
      }
    }

    // 2. Update profiles table completely
    const profileUpdates = {};
    if (updates.full_name) profileUpdates.full_name = updates.full_name;
    if (updates.username) profileUpdates.username = updates.username;
    if (updates.email) profileUpdates.email = String(updates.email).trim().toLowerCase();
    if (updates.role) profileUpdates.role = updates.role;
    if (updates.branch_id !== undefined) profileUpdates.branch_id = updates.branch_id;
    if (updates.branch_name) profileUpdates.branch_name = updates.branch_name;
    if (updates.is_active !== undefined) profileUpdates.is_active = updates.is_active;
    if (updates.is_locked !== undefined) profileUpdates.is_suspended = updates.is_locked;
    if (updates.centre_head_permission !== undefined) profileUpdates.centre_head_permission = updates.centre_head_permission;

    if (Object.keys(profileUpdates).length > 0) {
      profileUpdates.updated_at = new Date().toISOString();
      const { error: profUpdErr } = await supabaseAdmin.from('profiles').update(profileUpdates).eq('id', id);
      if (profUpdErr && 'branch_id' in profileUpdates) {
        const { branch_id: _dropBranchId, ...restUpdates } = profileUpdates;
        await supabaseAdmin.from('profiles').update(restUpdates).eq('id', id);
      } else if (profUpdErr) {
        return { success: false, message: profUpdErr.message };
      }
    }

    if (authUpdates.password) {
      await storeInitialPassword(id, authUpdates.password);
    }

    // 3. Keep public.staff and joining_submissions aligned when role changes
    if (updates.role) {
      const cleanRole = String(updates.role).trim();
      const isStaff = isInternalStaffRole(cleanRole);

      try {
        const { data: existingStaff } = await supabaseAdmin
          .from('staff')
          .select('id')
          .eq('user_id', id)
          .limit(1);

        if (existingStaff && existingStaff.length > 0) {
          await supabaseAdmin
            .from('staff')
            .update({ designation: cleanRole, is_active: isStaff, updated_at: new Date().toISOString() })
            .eq('user_id', id);
        } else if (isStaff) {
          const { data: prof } = await supabaseAdmin
            .from('profiles')
            .select('full_name, email')
            .eq('id', id)
            .maybeSingle();
          if (prof?.full_name) {
            const staffError = await createStaffWithDepartments(supabaseAdmin, {
              userId: id,
              fullName: prof.full_name,
              email: prof.email || null,
              designation: cleanRole,
              departmentIds: [],
            });
            if (staffError) console.warn('Staff role sync notice:', staffError);
          }
        }
      } catch (staffSyncErr) {
        console.warn('Staff role sync notice:', staffSyncErr?.message || staffSyncErr);
      }

      try {
        await supabaseAdmin
          .from('joining_submissions')
          .update({ onboarded_role: cleanRole })
          .eq('user_id', id);
      } catch {
        // Ignore if submission is not linked by user_id
      }
    }

    return { success: true };
  } catch (err) {
    console.error('Error updating user in Supabase:', err);
    return { success: false, message: err.message };
  }
}

/**
 * Delete a user from Supabase
 */
export async function deleteUserFromSupabase(id) {
  if (!isSupabaseConfigured() || !supabaseAdmin) {
    return { success: false, message: 'Supabase is not configured' };
  }

  try {
    const { error } = await supabaseAdmin.auth.admin.deleteUser(id);
    if (error) {
      return { success: false, message: error.message };
    }
    // Profiles table will cascade delete or we clean it up
    await supabaseAdmin.from('profiles').delete().eq('id', id);
    return { success: true };
  } catch (err) {
    console.error('Error deleting user from Supabase:', err);
    return { success: false, message: err.message };
  }
}

