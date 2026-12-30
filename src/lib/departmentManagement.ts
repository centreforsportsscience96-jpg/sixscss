import {
  AppointmentReassignmentRecord,
  AthleteProgramme,
  LeaveRequest,
  SessionAllocation,
  SpecialistDepartmentMapping,
  SpecialistStaff,
  SystemNotification
} from '../types';
import { persistReassignment, persistWaitlist } from './appointmentPersistence';
import { logAuditEvent } from './auditLogger';
import {
  deptSessionDefaultDurationMinutes,
  readLocalRecords,
  resolveDepartmentKindFromName,
  STORAGE_KEYS,
  writeLocalRecords
} from './departmentHelpers';
import { grantReportAccess } from './reportAccessGrants';
import { getBookingBufferMinutesForDepartment, parseTimeToMinutes } from './schedulingRules';
import { resolveStaffDepartments } from './staffDepartments';
import { isSupabaseConfigured, supabase } from './supabase';

const DEFAULT_MAPPINGS: SpecialistDepartmentMapping[] = [
  {
    id: 1,
    staff_id: 2,
    department_id: 1,
    department_name: 'Physiotherapy & Rehabilitation',
    department_kind: 'physio',
    is_primary: true,
    is_active: true,
    assigned_at: '2026-01-01T00:00:00Z',
    can_create_reports: true,
    can_view_department_analytics: true,
    is_department_hod: false
  },
  {
    id: 2,
    staff_id: 2,
    department_id: 3,
    department_name: 'Strength & Conditioning',
    department_kind: 'snc',
    is_primary: false,
    is_active: true,
    assigned_at: '2026-02-01T00:00:00Z',
    can_create_reports: true,
    can_view_department_analytics: true,
    is_department_hod: false
  },
  {
    id: 3,
    staff_id: 3,
    department_id: 1,
    department_name: 'Physiotherapy & Rehabilitation',
    department_kind: 'physio',
    is_primary: true,
    is_active: true,
    assigned_at: '2026-01-01T00:00:00Z',
    can_create_reports: true,
    can_view_department_analytics: true,
    is_department_hod: false
  }
];

// ==============================================================================
// 1. SPECIALIST-TO-DEPARTMENT MAPPINGS (M:N)
// ==============================================================================

export async function loadSpecialistDepartmentMappings(
  staffId?: number,
  onlyActive?: boolean
): Promise<SpecialistDepartmentMapping[]> {
  const local = readLocalRecords<SpecialistDepartmentMapping>(
    STORAGE_KEYS.SPECIALIST_DEPARTMENTS,
    isSupabaseConfigured ? [] : DEFAULT_MAPPINGS
  );
  let res = local;
  if (!isSupabaseConfigured) {
    if (typeof staffId === 'number') {
      return res.filter((m) => m.staff_id === staffId && (onlyActive === false ? true : m.is_active));
    }
    return onlyActive ? res.filter((m) => m.is_active) : res;
  }

  try {
    const { data, error } = await supabase.from('specialist_departments').select('*');
    if (!error && Array.isArray(data)) {
      // Supabase is the system of record; the local list is only an offline fallback.
      res = data as SpecialistDepartmentMapping[];
      writeLocalRecords(STORAGE_KEYS.SPECIALIST_DEPARTMENTS, res);
    }
  } catch {
    // Fallback below
  }
  if (typeof staffId === 'number') {
    return res.filter((m) => m.staff_id === staffId && (onlyActive === false ? true : m.is_active));
  }
  return onlyActive ? res.filter((m) => m.is_active) : res;
}

/** Saves an existing mapping's flags to Supabase. */
async function persistMappingState(mapping: SpecialistDepartmentMapping): Promise<void> {
  if (!isSupabaseConfigured) return;
  const { error } = await supabase
    .from('specialist_departments')
    .update({
      is_active: mapping.is_active,
      deactivated_at: mapping.deactivated_at ?? null,
      can_create_reports: mapping.can_create_reports,
      can_view_department_analytics: mapping.can_view_department_analytics,
      is_department_hod: mapping.is_department_hod
    })
    .eq('staff_id', mapping.staff_id)
    .eq('department_id', mapping.department_id);
  if (error) throw new Error(`Could not save the department assignment: ${error.message}`);
}

/**
 * Makes one department the specialist's only primary (null when none is left) and keeps
 * `staff.primary_department_id`, which the portal, reports and internship screens read, in step.
 */
async function savePrimaryDepartment(
  staffId: number,
  departmentId: number | null,
  allMappings: SpecialistDepartmentMapping[]
): Promise<void> {
  if (isSupabaseConfigured) {
    const fail = (message: string) => new Error(`Could not save the primary department: ${message}`);
    let clear = supabase.from('specialist_departments').update({ is_primary: false }).eq('staff_id', staffId);
    if (departmentId) clear = clear.neq('department_id', departmentId);
    const cleared = await clear;
    if (cleared.error) throw fail(cleared.error.message);
    if (departmentId) {
      const marked = await supabase
        .from('specialist_departments')
        .update({ is_primary: true })
        .eq('staff_id', staffId)
        .eq('department_id', departmentId);
      if (marked.error) throw fail(marked.error.message);
    }
    const staffRes = await supabase
      .from('staff')
      .update({ primary_department_id: departmentId, updated_at: new Date().toISOString() })
      .eq('id', staffId)
      .select('id');
    if (staffRes.error) throw fail(staffRes.error.message);
    if (!staffRes.data?.length) throw fail('no staff record was found for this specialist.');
  }
  for (const m of allMappings) {
    if (Number(m.staff_id) === Number(staffId)) m.is_primary = Number(m.department_id) === Number(departmentId);
  }
}

/** The specialist's real `staff.id`, creating (or reactivating) their staff row when the login has none. */
export async function ensureStaffRecord(staff: SpecialistStaff): Promise<number> {
  if (!isSupabaseConfigured || staff.has_staff_record !== false) return Number(staff.id);
  const fail = (message: string) => new Error(`Could not create the specialist's staff record: ${message}`);
  if (!staff.account_id) throw fail('their login account was not found.');

  const existing = await supabase.from('staff').select('id').eq('user_id', staff.account_id).order('id').limit(1);
  if (existing.error) throw fail(existing.error.message);
  if (existing.data?.length) {
    const id = Number(existing.data[0].id);
    const { error } = await supabase.from('staff').update({ is_active: true }).eq('id', id);
    if (error) throw fail(error.message);
    return id;
  }

  const { data, error } = await supabase
    .from('staff')
    .insert({
      user_id: staff.account_id,
      staff_id: `CSS-STF-${Date.now().toString(36).toUpperCase()}`,
      full_name: staff.full_name,
      email: staff.email || null,
      designation: staff.designation,
      is_active: true
    })
    .select('id')
    .single();
  if (error || !data?.id) throw fail(error?.message || 'the new record was not returned.');
  return Number(data.id);
}

/** Adds a specialist to a department, or updates the assignment they already have there. */
export async function assignSpecialistToDepartment(params: {
  staff_id: number;
  department_id: number;
  department_name?: string;
  is_primary?: boolean;
  can_create_reports?: boolean;
  can_view_department_analytics?: boolean;
  is_department_hod?: boolean;
  actor_name?: string;
  actor_role?: string;
}): Promise<SpecialistDepartmentMapping> {
  const allMappings = await loadSpecialistDepartmentMappings(undefined, false);
  const ownMappings = allMappings.filter((m) => Number(m.staff_id) === Number(params.staff_id));
  const existing = ownMappings.find((m) => Number(m.department_id) === Number(params.department_id));

  // A specialist whose only department is on their staff record keeps it when a second one is added.
  let recordPrimary = 0;
  if (isSupabaseConfigured && ownMappings.length === 0) {
    const { data, error } = await supabase
      .from('staff')
      .select('primary_department_id')
      .eq('id', params.staff_id)
      .maybeSingle();
    if (error) throw new Error(`Could not read the specialist's departments: ${error.message}`);
    recordPrimary = Number(data?.primary_department_id) || 0;
    if (recordPrimary > 0 && recordPrimary !== Number(params.department_id)) {
      const { data: kept, error: keepError } = await supabase
        .from('specialist_departments')
        .insert({ staff_id: params.staff_id, department_id: recordPrimary, is_primary: true, is_active: true })
        .select('*')
        .single();
      if (keepError) throw new Error(`Could not save the department assignment: ${keepError.message}`);
      allMappings.push(kept as SpecialistDepartmentMapping);
    }
  }

  const hasOtherActive = allMappings.some(
    (m) =>
      Number(m.staff_id) === Number(params.staff_id) &&
      Number(m.department_id) !== Number(params.department_id) &&
      m.is_active
  );
  // The first department is always the primary one.
  const makePrimary = Boolean(params.is_primary) || !hasOtherActive;

  if (existing) {
    const wasActive = existing.is_active;
    if (!wasActive) existing.is_primary = false;
    existing.is_active = true;
    existing.deactivated_at = null;
    existing.can_create_reports = params.can_create_reports ?? existing.can_create_reports;
    existing.can_view_department_analytics =
      params.can_view_department_analytics ?? existing.can_view_department_analytics;
    existing.is_department_hod = params.is_department_hod ?? existing.is_department_hod;
    await persistMappingState(existing);
    if (makePrimary) await savePrimaryDepartment(params.staff_id, params.department_id, allMappings);
    writeLocalRecords(STORAGE_KEYS.SPECIALIST_DEPARTMENTS, allMappings);
    await logAuditEvent({
      actor_name: params.actor_name,
      actor_role: params.actor_role,
      action_type: wasActive ? 'department_mapping_updated' : 'department_mapping_reactivated',
      affected_record_type: 'specialist_departments',
      affected_record_id: existing.id,
      new_value: existing
    });
    return existing;
  }

  const deptKind = resolveDepartmentKindFromName(params.department_name);
  const newMapping: SpecialistDepartmentMapping = {
    id: Date.now() + Math.floor(Math.random() * 1000),
    staff_id: params.staff_id,
    department_id: params.department_id,
    department_name: params.department_name,
    department_kind: deptKind,
    is_primary: false, // set by savePrimaryDepartment, so there is never a second primary
    is_active: true,
    assigned_at: new Date().toISOString(),
    can_create_reports: params.can_create_reports !== false,
    can_view_department_analytics: params.can_view_department_analytics !== false,
    is_department_hod: Boolean(params.is_department_hod)
  };

  if (isSupabaseConfigured) {
    // Only real columns: the id comes from the table's sequence (a Date.now() id overflows INTEGER) and
    // department_name / department_kind are derived from department_id, so PostgREST would reject the row.
    const { id: _tempId, department_name: _dn, department_kind: _dk, ...row } = newMapping;
    const { data, error } = await supabase.from('specialist_departments').insert(row).select('id').single();
    if (error) throw new Error(`Could not save the department assignment: ${error.message}`);
    if (data?.id) newMapping.id = Number(data.id);
  }

  const updated = [...allMappings, newMapping];
  if (makePrimary) await savePrimaryDepartment(params.staff_id, params.department_id, updated);
  writeLocalRecords(STORAGE_KEYS.SPECIALIST_DEPARTMENTS, updated);

  await logAuditEvent({
    actor_name: params.actor_name,
    actor_role: params.actor_role,
    action_type: 'department_mapping_added',
    affected_record_type: 'specialist_departments',
    affected_record_id: newMapping.id,
    new_value: newMapping
  });

  return newMapping;
}

/**
 * Soft-deactivates a mapping. Does NOT delete historical records.
 * Returns count of upcoming active appointments that require reassignment.
 */
export async function deactivateDepartmentMapping(params: {
  mapping_id: number;
  staff_id: number;
  department_id: number;
  allSessions: SessionAllocation[];
  actor_name: string;
  actor_role: string;
  reason?: string;
}): Promise<{ success: boolean; affectedUpcomingCount: number; message: string }> {
  const allMappings = await loadSpecialistDepartmentMappings(undefined, false);
  const target = allMappings.find((m) => m.id === params.mapping_id);
  if (!target) return { success: false, affectedUpcomingCount: 0, message: 'Mapping not found' };

  target.is_active = false;
  target.deactivated_at = new Date().toISOString();
  await persistMappingState(target);
  const remaining = allMappings.filter((m) => Number(m.staff_id) === Number(target.staff_id) && m.is_active);
  const nextPrimary = remaining.find((m) => m.is_primary) || remaining[0];
  await savePrimaryDepartment(target.staff_id, nextPrimary ? Number(nextPrimary.department_id) : null, allMappings);
  writeLocalRecords(STORAGE_KEYS.SPECIALIST_DEPARTMENTS, allMappings);

  // Check upcoming active sessions for this specialist in this department
  const today = new Date().toISOString().split('T')[0];
  const affected = params.allSessions.filter(
    (s) =>
      Number(s.staff_id) === Number(params.staff_id) &&
      Number(s.department_id) === Number(params.department_id) &&
      s.scheduled_date >= today &&
      s.status !== 'completed' &&
      s.status !== 'cancelled'
  );

  await logAuditEvent({
    actor_name: params.actor_name,
    actor_role: params.actor_role,
    action_type: 'department_mapping_deactivated',
    affected_record_type: 'specialist_departments',
    affected_record_id: params.mapping_id,
    previous_value: { is_active: true },
    new_value: { is_active: false, deactivated_at: target.deactivated_at },
    reason: params.reason || 'Admin removed department mapping'
  });

  return {
    success: true,
    affectedUpcomingCount: affected.length,
    message: `Mapping deactivated. ${affected.length} upcoming appointments may require reassignment.`
  };
}

/**
 * Saves the full set of departments chosen for a specialist: adds the new ones, sets the primary, and only
 * then removes the ones no longer ticked, so a failure part-way never leaves them without a department.
 */
export async function saveSpecialistDepartments(params: {
  staff: SpecialistStaff;
  department_ids: number[];
  primary_department_id: number;
  /** Departments they head; leave out to keep the current HOD settings. */
  hod_department_ids?: number[];
  departments: Array<{ id: number; name: string }>;
  allSessions: SessionAllocation[];
  actor_name: string;
  actor_role: string;
}): Promise<{ affectedUpcomingCount: number }> {
  const { actor_name, actor_role } = params;
  const staffId = await ensureStaffRecord(params.staff);
  const ids = [...new Set(params.department_ids.map(Number))];
  const primaryId = ids.includes(Number(params.primary_department_id)) ? Number(params.primary_department_id) : ids[0];
  const ownActive = async () => loadSpecialistDepartmentMappings(staffId, true);

  const before = await ownActive();
  const primaryFirst = [...ids].sort((a, b) => Number(b === primaryId) - Number(a === primaryId));
  for (const id of primaryFirst) {
    const current = before.find((m) => Number(m.department_id) === id);
    const isHod = params.hod_department_ids?.map(Number).includes(id);
    const hodUnchanged = isHod === undefined || isHod === Boolean(current?.is_department_hod);
    if (current && hodUnchanged && (id !== primaryId || current.is_primary)) continue;
    await assignSpecialistToDepartment({
      staff_id: staffId,
      department_id: id,
      department_name: params.departments.find((d) => Number(d.id) === id)?.name,
      is_primary: id === primaryId,
      is_department_hod: isHod,
      actor_name,
      actor_role
    });
  }

  let affectedUpcomingCount = 0;
  for (const m of await ownActive()) {
    if (ids.includes(Number(m.department_id))) continue;
    const res = await deactivateDepartmentMapping({
      mapping_id: m.id,
      staff_id: staffId,
      department_id: Number(m.department_id),
      allSessions: params.allSessions,
      actor_name,
      actor_role,
      reason: 'Department removed in User & Access'
    });
    affectedUpcomingCount += res.affectedUpcomingCount;
  }
  // Nothing ticked: also clear a department that exists only on the staff record
  if (ids.length === 0) await savePrimaryDepartment(staffId, null, []);
  return { affectedUpcomingCount };
}

export function getSpecialistActiveDepartmentIds(
  specialistId: number,
  mappings: SpecialistDepartmentMapping[]
): number[] {
  return mappings
    .filter((m) => Number(m.staff_id) === Number(specialistId) && m.is_active)
    .map((m) => Number(m.department_id));
}

// ==============================================================================
// 2. MULTI-SESSION ATHLETE PROGRAMMES
// ==============================================================================

const DEMO_PROGRAMMES: AthleteProgramme[] = [
  {
    id: 101,
    programme_code: 'PRG-PHY-2026-001',
    athlete_id: 1,
    athlete_name: 'Arjun Nair',
    athlete_uid: 'CSS-ATH-2041',
    department_id: 1,
    department_name: 'Physiotherapy & Rehabilitation',
    department_kind: 'physio',
    total_planned_sessions: 8,
    completed_sessions: 2,
    remaining_sessions: 6,
    status: 'Active',
    start_date: '2026-11-01',
    expected_completion_date: '2026-12-15',
    primary_complaint: 'ACL reconstruction rehab (Phase 2)',
    created_at: '2026-11-01T09:00:00Z',
    updated_at: '2026-11-10T10:00:00Z'
  },
  {
    id: 102,
    programme_code: 'PRG-SNC-2026-004',
    athlete_id: 1,
    athlete_name: 'Arjun Nair',
    athlete_uid: 'CSS-ATH-2041',
    department_id: 3,
    department_name: 'Strength & Conditioning',
    department_kind: 'snc',
    total_planned_sessions: 12,
    completed_sessions: 3,
    remaining_sessions: 9,
    status: 'Active',
    start_date: '2026-11-05',
    expected_completion_date: '2026-12-30',
    primary_complaint: 'Lower limb hypertrophy and jump mechanics',
    created_at: '2026-11-05T11:00:00Z',
    updated_at: '2026-11-11T16:00:00Z'
  }
];

export async function loadAthleteProgrammes(athleteId?: number): Promise<AthleteProgramme[]> {
  const local = readLocalRecords<AthleteProgramme>(STORAGE_KEYS.PROGRAMMES, DEMO_PROGRAMMES);
  if (!isSupabaseConfigured) {
    return athleteId ? local.filter((p) => p.athlete_id === athleteId) : local;
  }

  try {
    let q = supabase.from('programmes').select('*');
    if (athleteId) q = q.eq('athlete_id', athleteId);
    const { data, error } = await q;
    if (!error && Array.isArray(data)) {
      return data as AthleteProgramme[];
    }
  } catch {
    // Fallback
  }

  return athleteId ? local.filter((p) => p.athlete_id === athleteId) : local;
}

export async function createAthleteProgramme(params: {
  athlete_id: number;
  athlete_name?: string;
  athlete_uid?: string;
  department_id: number;
  department_name?: string;
  package_id?: number | null;
  total_planned_sessions: number;
  start_date?: string;
  expected_completion_date?: string;
  primary_complaint?: string;
  created_by_staff_id?: number | null;
  actor_name: string;
  actor_role: string;
}): Promise<AthleteProgramme> {
  const allProgs = await loadAthleteProgrammes();
  const deptKind = resolveDepartmentKindFromName(params.department_name);
  const codeSuffix = Math.floor(100 + Math.random() * 900);
  const progCode = `PRG-${(deptKind || 'GEN').toUpperCase()}-${new Date().getFullYear()}-${codeSuffix}`;

  const prog: AthleteProgramme = {
    id: Date.now() + Math.floor(Math.random() * 1000),
    programme_code: progCode,
    athlete_id: params.athlete_id,
    athlete_name: params.athlete_name,
    athlete_uid: params.athlete_uid,
    department_id: params.department_id,
    department_name: params.department_name,
    department_kind: deptKind,
    package_id: params.package_id ?? null,
    total_planned_sessions: Math.max(1, params.total_planned_sessions),
    completed_sessions: 0,
    remaining_sessions: Math.max(1, params.total_planned_sessions),
    status: 'Active',
    start_date: params.start_date || new Date().toISOString().split('T')[0],
    expected_completion_date: params.expected_completion_date,
    primary_complaint: params.primary_complaint,
    created_by_staff_id: params.created_by_staff_id ?? null,
    created_at: new Date().toISOString(),
    updated_at: new Date().toISOString()
  };

  if (isSupabaseConfigured) {
    // Only writable columns: id comes from the sequence, remaining_sessions is generated by the database, and
    // athlete/department names are derived from their ids.
    const {
      id: _tempId, athlete_name: _an, athlete_uid: _au, department_name: _dn, department_kind: _dk,
      remaining_sessions: _rs, ...row
    } = prog;
    const { data, error } = await supabase.from('programmes').insert(row).select('id').single();
    if (error) throw new Error(`Could not save the programme: ${error.message}`);
    if (data?.id) prog.id = Number(data.id);
  }

  const updated = [prog, ...allProgs];
  writeLocalRecords(STORAGE_KEYS.PROGRAMMES, updated);

  await logAuditEvent({
    actor_name: params.actor_name,
    actor_role: params.actor_role,
    action_type: 'specialist_profile_edited',
    affected_record_type: 'programmes',
    affected_record_id: prog.id,
    new_value: prog
  });

  return prog;
}

export async function incrementProgrammeCompletedSession(
  programmeId: number | string
): Promise<AthleteProgramme | null> {
  const all = await loadAthleteProgrammes();
  const target = all.find((p) => String(p.id) === String(programmeId));
  if (!target) return null;

  target.completed_sessions += 1;
  target.remaining_sessions = Math.max(0, target.total_planned_sessions - target.completed_sessions);
  if (target.remaining_sessions === 0) {
    target.status = 'Completed';
  }
  target.updated_at = new Date().toISOString();
  writeLocalRecords(STORAGE_KEYS.PROGRAMMES, all);
  if (isSupabaseConfigured) {
    const { error } = await supabase
      .from('programmes')
      .update({
        completed_sessions: target.completed_sessions,
        status: target.status,
        updated_at: target.updated_at,
      })
      .eq('id', Number(target.id));
    if (error) throw new Error(`Could not update the programme: ${error.message}`);
  }
  return target;
}

// ==============================================================================
// 3. SPECIALIST LEAVE CONFLICT DETECTION
// ==============================================================================

/**
 * Identify all future appointments overlapping the leave period and mark
 * them as 'reassignment_required'.
 */
export function detectLeaveAppointmentConflicts(params: {
  staffId: number;
  startDate: string;
  endDate: string;
  allSessions: SessionAllocation[];
}): { affectedSessions: SessionAllocation[]; updatedSessions: SessionAllocation[] } {
  const affected: SessionAllocation[] = [];
  const updated = params.allSessions.map((s) => {
    if (
      Number(s.staff_id) === Number(params.staffId) &&
      s.scheduled_date >= params.startDate &&
      s.scheduled_date <= params.endDate &&
      s.status !== 'completed' &&
      s.status !== 'cancelled'
    ) {
      const copy: SessionAllocation = {
        ...s,
        status: 'reassignment_required',
        reassignment_reason: `Specialist on approved leave (${params.startDate} to ${params.endDate})`
      };
      affected.push(copy);
      return copy;
    }
    return s;
  });

  return { affectedSessions: affected, updatedSessions: updated };
}

// ==============================================================================
// 4. ADMIN REASSIGNMENT ENGINE & ELIGIBILITY VALIDATION
// ==============================================================================

export interface EligibleReplacementCandidate {
  staff: SpecialistStaff;
  isAvailable: boolean;
  unavailabilityReason?: string;
}

/**
 * Filter and validate eligible replacement specialists for a session:
 * 1. Must be mapped to the appointment's department.
 * 2. Must not be the original specialist.
 * 3. Must not be on approved leave on that date.
 * 4. Must not have any overlapping booking in ANY department (unified cross-department calendar).
 */
export function findEligibleReplacementSpecialists(params: {
  appointment: SessionAllocation;
  allStaff: SpecialistStaff[];
  mappings: SpecialistDepartmentMapping[];
  allLeaves: LeaveRequest[];
  allSessions: SessionAllocation[];
}): EligibleReplacementCandidate[] {
  const { appointment, allStaff, mappings, allLeaves, allSessions } = params;
  const apptStartMins = parseTimeToMinutes(appointment.scheduled_time);
  const apptDuration = deptSessionDefaultDurationMinutes(appointment.department_name);
  const apptEndMins = apptStartMins + apptDuration;
  const apptBuffer = getBookingBufferMinutesForDepartment(appointment.department_name);

  // Eligible specialists are mapped to this department with is_active = true
  const candidates: EligibleReplacementCandidate[] = [];

  for (const staff of allStaff) {
    if (!staff.is_active) continue;
    if (Number(staff.id) === Number(appointment.staff_id)) continue; // Can't reassign to same person

    // 1. Department Mapping check
    if (!resolveStaffDepartments(staff, mappings).ids.includes(Number(appointment.department_id))) continue;

    // 2. Approved leave check on appointment date
    const onLeave = allLeaves.some(
      (l) =>
        Number(l.staff_id) === Number(staff.id) &&
        l.status === 'Approved' &&
        appointment.scheduled_date >= l.start_date &&
        appointment.scheduled_date <= l.end_date
    );
    if (onLeave) {
      candidates.push({
        staff,
        isAvailable: false,
        unavailabilityReason: 'On approved leave on this date'
      });
      continue;
    }

    // 3. Cross-Department schedule conflict check
    const conflict = allSessions.find((other) => {
      if (other.id === appointment.id) return false;
      if (Number(other.staff_id) !== Number(staff.id)) return false;
      if (other.scheduled_date !== appointment.scheduled_date) return false;
      if (other.status === 'cancelled') return false;

      const otherStart = parseTimeToMinutes(other.scheduled_time);
      const otherDur = deptSessionDefaultDurationMinutes(other.department_name);
      const otherBuf = getBookingBufferMinutesForDepartment(other.department_name);
      const otherEnd = otherStart + otherDur;

      // Overlap condition
      return apptStartMins < otherEnd + otherBuf && apptEndMins + apptBuffer > otherStart;
    });

    if (conflict) {
      candidates.push({
        staff,
        isAvailable: false,
        unavailabilityReason: `Busy in ${conflict.department_name} at ${conflict.scheduled_time}`
      });
      continue;
    }

    // Available!
    candidates.push({
      staff,
      isAvailable: true
    });
  }

  // Sort available first
  return candidates.sort((a, b) => (b.isAvailable ? 1 : 0) - (a.isAvailable ? 1 : 0));
}

/**
 * Reassign an appointment to a replacement specialist.
 * Automatically grants read-only access to previous reports in that programme.
 */
export async function reassignAppointment(params: {
  appointment: SessionAllocation;
  replacementSpecialist: SpecialistStaff;
  reason: string;
  reassigned_by_user_id?: string | number | null;
  reassigned_by_name: string;
  reassigned_by_role: string;
  allSessions: SessionAllocation[];
  setSessions: (sessions: SessionAllocation[]) => void;
}): Promise<{ success: boolean; message: string; reassignmentRecord?: AppointmentReassignmentRecord }> {
  const {
    appointment,
    replacementSpecialist,
    reason,
    reassigned_by_name,
    reassigned_by_role,
    allSessions,
    setSessions
  } = params;

  const previousSpecialistId = Number(appointment.staff_id);
  const previousSpecialistName = appointment.specialist_name;

  // The appointment decides who sees the patient, so it is saved first: no history without a real change.
  if (isSupabaseConfigured) {
    const saved = await persistReassignment(supabase, appointment, replacementSpecialist, reason);
    if (!saved.success) return { success: false, message: saved.message || 'The appointment could not be saved.' };
  }

  const updatedSession: SessionAllocation = {
    ...appointment,
    staff_id: replacementSpecialist.id,
    specialist_name: replacementSpecialist.full_name,
    status: 'scheduled',
    reassigned_from_staff_id: previousSpecialistId,
    reassignment_reason: reason
  };

  const updatedAll = allSessions.map((s) => (s.id === appointment.id ? updatedSession : s));
  setSessions(updatedAll);

  // 1. Create reassignment record
  const reassignmentRecord: AppointmentReassignmentRecord = {
    id: Date.now() + Math.floor(Math.random() * 1000),
    appointment_id: appointment.id,
    programme_id: appointment.programme_id ? Number(appointment.programme_id) : null,
    athlete_id: appointment.registration_id,
    athlete_name: appointment.athlete_name,
    department_id: appointment.department_id,
    department_name: appointment.department_name,
    previous_specialist_id: previousSpecialistId,
    previous_specialist_name: previousSpecialistName,
    replacement_specialist_id: replacementSpecialist.id,
    replacement_specialist_name: replacementSpecialist.full_name,
    reason,
    reassigned_by_user_id: params.reassigned_by_user_id ?? null,
    reassigned_by_name,
    created_at: new Date().toISOString()
  };

  const existingLogs = readLocalRecords<AppointmentReassignmentRecord>(
    STORAGE_KEYS.APPOINTMENT_REASSIGNMENTS,
    []
  );
  writeLocalRecords(STORAGE_KEYS.APPOINTMENT_REASSIGNMENTS, [reassignmentRecord, ...existingLogs]);

  // 2. Grant Read-Only Historical Report Access for previous sessions
  await grantReportAccess({
    athlete_id: appointment.registration_id,
    programme_id: appointment.programme_id ? Number(appointment.programme_id) : null,
    department_id: appointment.department_id,
    granted_to_specialist_id: replacementSpecialist.id,
    granted_by_user_id: params.reassigned_by_user_id ?? null,
    reason: 'replacement_specialist'
  });

  // 3. Log Audit Event
  await logAuditEvent({
    actor_id: params.reassigned_by_user_id,
    actor_name: reassigned_by_name,
    actor_role: reassigned_by_role,
    action_type: 'appointment_reassigned',
    affected_record_type: 'session_allocations',
    affected_record_id: appointment.id,
    previous_value: { staff_id: previousSpecialistId, specialist_name: previousSpecialistName },
    new_value: { staff_id: replacementSpecialist.id, specialist_name: replacementSpecialist.full_name },
    reason
  });

  // 4. Send Notification
  const notif: SystemNotification = {
    id: Date.now() + Math.floor(Math.random() * 1000),
    recipient_staff_id: replacementSpecialist.id,
    title: 'New Appointment Assigned',
    message: `You have been assigned Session with ${appointment.athlete_name} (${appointment.department_name}) on ${appointment.scheduled_date} at ${appointment.scheduled_time}. Read-only access granted for prior reports.`,
    notification_type: 'appointment_reassigned',
    metadata: { appointment_id: appointment.id, reason },
    is_read: false,
    created_at: new Date().toISOString()
  };
  // Delivered through public.system_notifications; only the recipient (and IT) can read it back, so the
  // insert must not ask for the row to be returned.
  if (isSupabaseConfigured) {
    const { id: _clientId, ...row } = notif;
    const { error: notifErr } = await supabase.from('system_notifications').insert(row);
    if (notifErr) console.warn('Reassignment notification could not be delivered:', notifErr.message);
  }

  return {
    success: true,
    message: `Appointment successfully transferred to ${replacementSpecialist.full_name}. Read-only historical access granted.`,
    reassignmentRecord
  };
}

/**
 * Move appointment to waitlist when no replacement specialist is available.
 */
export async function waitlistAppointment(params: {
  appointment: SessionAllocation;
  reason: string;
  actor_name: string;
  actor_role: string;
  allSessions: SessionAllocation[];
  setSessions: (sessions: SessionAllocation[]) => void;
}): Promise<{ success: boolean; message: string }> {
  if (isSupabaseConfigured) {
    const saved = await persistWaitlist(supabase, params.appointment, params.reason);
    if (!saved.success) return { success: false, message: saved.message || 'The appointment could not be saved.' };
  }
  const updated = params.allSessions.map((s) => {
    if (s.id === params.appointment.id) {
      return {
        ...s,
        status: 'reassignment_required' as const,
        reassignment_reason: `Waitlisted: ${params.reason}`
      };
    }
    return s;
  });
  params.setSessions(updated);

  await logAuditEvent({
    actor_name: params.actor_name,
    actor_role: params.actor_role,
    action_type: 'appointment_waitlisted',
    affected_record_type: 'session_allocations',
    affected_record_id: params.appointment.id,
    reason: params.reason
  });

  return {
    success: true,
    message: 'Appointment placed in Department Waitlist. Front Desk notified to reschedule.'
  };
}
