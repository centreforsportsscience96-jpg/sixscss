/**
 * Comprehensive Automated Tests for Department-Based Specialist Management,
 * Multi-Department Scheduling Availability, Leave Conflict Detection,
 * Appointment Reassignment, and Replacement Report Access Immutability.
 */

// In-memory mock of localStorage for Node.js test environment
const mockStorage = new Map<string, string>();
(globalThis as any).localStorage = {
  getItem: (k: string) => mockStorage.get(k) ?? null,
  setItem: (k: string, v: string) => mockStorage.set(k, String(v)),
  removeItem: (k: string) => mockStorage.delete(k),
  clear: () => mockStorage.clear()
};

import {
  assignSpecialistToDepartment,
  deactivateDepartmentMapping,
  loadSpecialistDepartmentMappings,
  createAthleteProgramme,
  loadAthleteProgrammes,
  incrementProgrammeCompletedSession,
  detectLeaveAppointmentConflicts,
  findEligibleReplacementSpecialists,
  reassignAppointment,
  waitlistAppointment
} from '../src/lib/departmentManagement';
import {
  grantReportAccess,
  loadReportAccessGrants,
  evaluateSpecialistReportAccess
} from '../src/lib/reportAccessGrants';
import { loadAuditLogs } from '../src/lib/auditLogger';
import { SessionAllocation, SpecialistStaff, LeaveRequest } from '../src/types';

function assert(condition: boolean, msg: string) {
  if (!condition) {
    console.error(`❌ FAILED: ${msg}`);
    throw new Error(msg);
  }
  console.log(`✅ PASSED: ${msg}`);
}

async function runTests() {
  console.log('\n--- STARTING SPECIALIST DEPARTMENT MANAGEMENT TEST SUITE ---\n');

  // =========================================================================
  // TEST 1: Specialist-to-Department M:N Mapping & Soft Deactivation
  // =========================================================================
  console.log('[TEST 1] Specialist-to-Department M:N Mapping & Soft Deactivation');
  mockStorage.clear();

  // Specialist 10 (Dr. Rajesh) mapped to Physiotherapy
  const map1 = await assignSpecialistToDepartment({
    staff_id: 10,
    department_id: 2,
    department_name: 'Physiotherapy',
    is_primary: true,
    actor_name: 'Admin User',
    actor_role: 'admin'
  });
  assert(map1.staff_id === 10 && map1.department_id === 2, 'Primary department assigned to specialist 10');
  assert(map1.department_kind === 'physio', 'Department kind correctly resolved to physio');

  // Specialist 10 also mapped to S&C (Dual Department Specialist D)
  const map2 = await assignSpecialistToDepartment({
    staff_id: 10,
    department_id: 3,
    department_name: 'Strength & Conditioning',
    is_primary: false,
    actor_name: 'Admin User',
    actor_role: 'admin'
  });
  assert(map2.department_kind === 'snc', 'Secondary department mapped to same specialist');

  const mappings = await loadSpecialistDepartmentMappings(10);
  assert(mappings.length === 2, 'Specialist has 2 active department workspaces');

  // Soft deactivation: Deactivating S&C mapping preserves historical record
  const deactivateRes = await deactivateDepartmentMapping({
    mapping_id: map2.id,
    staff_id: 10,
    department_id: 3,
    allSessions: [],
    actor_name: 'Admin User',
    actor_role: 'admin',
    reason: 'Temporary role consolidation'
  });
  assert(deactivateRes.success === true, 'Mapping successfully soft deactivated');

  const allMaps = await loadSpecialistDepartmentMappings(10, false);
  const deactivated = allMaps.find((m) => m.id === map2.id);
  assert(deactivated !== null && deactivated?.is_active === false, 'Historical mapping preserved as inactive');
  assert(Boolean(deactivated?.deactivated_at), 'Deactivated timestamp recorded');

  const activeMappings = await loadSpecialistDepartmentMappings(10);
  assert(activeMappings.length === 1 && activeMappings[0].department_kind === 'physio', 'Only active mapping returned for workspace navigation');

  // =========================================================================
  // TEST 2: Athlete Department Programmes & Multi-Session Tracking
  // =========================================================================
  console.log('\n[TEST 2] Athlete Multi-Department Programmes & Session Tracking');

  // Athlete A001 enrolled in 8-session Physio Programme
  const physioProg = await createAthleteProgramme({
    athlete_id: 101,
    athlete_name: 'Aarav Sharma',
    athlete_uid: 'ATH-2026-101',
    department_id: 2,
    department_name: 'Physiotherapy',
    total_planned_sessions: 8,
    primary_complaint: 'ACL Rehabilitation',
    created_by_staff_id: 10
  });
  assert(physioProg.total_planned_sessions === 8, 'Physio programme created with 8 planned sessions');
  assert(physioProg.remaining_sessions === 8 && physioProg.completed_sessions === 0, 'Initial session counts initialized');

  // Session 1 completed
  const updatedProg = await incrementProgrammeCompletedSession(physioProg.id);
  assert(updatedProg?.completed_sessions === 1, 'Programme completed session count incremented to 1');
  assert(updatedProg?.remaining_sessions === 7, 'Programme remaining session count decremented to 7');
  assert(updatedProg?.status === 'Active', 'Programme status remains Active');

  // Athlete A001 also enrolled in 12-session S&C Programme (Separate workspace & tracking)
  const sncProg = await createAthleteProgramme({
    athlete_id: 101,
    athlete_name: 'Aarav Sharma',
    athlete_uid: 'ATH-2026-101',
    department_id: 3,
    department_name: 'Strength & Conditioning',
    total_planned_sessions: 12,
    primary_complaint: 'Return-to-Play Hypertrophy'
  });
  assert(sncProg.total_planned_sessions === 12, 'Separate S&C programme created for same athlete');

  const aaravProgs = await loadAthleteProgrammes(101);
  assert(aaravProgs.length === 2, 'Athlete has distinct independent programmes across departments');

  // =========================================================================
  // TEST 3: Leave Impact Detection (Flags Overlapping Future Sessions)
  // =========================================================================
  console.log('\n[TEST 3] Leave Impact Detection & Conflict Tagging');

  let sampleAllocations: SessionAllocation[] = [
    // Completed past session - must NOT be affected
    {
      id: 501,
      registration_id: 101,
      athlete_name: 'Aarav Sharma',
      athlete_uid: 'ATH-2026-101',
      sport_type: 'Athletics',
      staff_id: 10,
      specialist_name: 'Dr. Rajesh',
      department_id: 2,
      department_name: 'Physiotherapy',
      programme_id: physioProg.id,
      session_number: 1,
      scheduled_date: '2026-11-15',
      scheduled_time: '10:00:00',
      end_time: '10:35:00',
      session_type: 'Standard',
      appointment_type: 'In-Person',
      status: 'completed'
    },
    // Future overlapping session - MUST be flagged
    {
      id: 502,
      registration_id: 101,
      athlete_name: 'Aarav Sharma',
      athlete_uid: 'ATH-2026-101',
      sport_type: 'Athletics',
      staff_id: 10,
      specialist_name: 'Dr. Rajesh',
      department_id: 2,
      department_name: 'Physiotherapy',
      programme_id: physioProg.id,
      session_number: 2,
      scheduled_date: '2026-11-21',
      scheduled_time: '10:00:00',
      end_time: '10:35:00',
      session_type: 'Standard',
      appointment_type: 'In-Person',
      status: 'scheduled'
    },
    // Future non-overlapping session - must NOT be affected
    {
      id: 503,
      registration_id: 101,
      athlete_name: 'Aarav Sharma',
      athlete_uid: 'ATH-2026-101',
      sport_type: 'Athletics',
      staff_id: 10,
      specialist_name: 'Dr. Rajesh',
      department_id: 2,
      department_name: 'Physiotherapy',
      programme_id: physioProg.id,
      session_number: 3,
      scheduled_date: '2026-11-28',
      scheduled_time: '10:00:00',
      end_time: '10:35:00',
      session_type: 'Standard',
      appointment_type: 'In-Person',
      status: 'scheduled'
    }
  ];

  const leaveDetection = detectLeaveAppointmentConflicts({
    staffId: 10,
    startDate: '2026-11-20',
    endDate: '2026-11-25',
    allSessions: sampleAllocations
  });

  assert(leaveDetection.affectedSessions.length === 1 && leaveDetection.affectedSessions[0].id === 502, 'Correctly flagged session 502 as requiring reassignment');
  assert(leaveDetection.affectedSessions[0].status === 'reassignment_required', 'Status updated to reassignment_required');
  sampleAllocations = leaveDetection.updatedSessions;

  // =========================================================================
  // TEST 4: Cross-Department Scheduling Availability & Replacement Eligibility
  // =========================================================================
  console.log('\n[TEST 4] Cross-Department Scheduling Availability & Replacement Eligibility');

  const mockStaffPool: SpecialistStaff[] = [
    {
      id: 10,
      full_name: 'Dr. Rajesh',
      department_id: 2,
      designation: 'Lead Physiotherapist',
      status: 'Active',
      is_active: true
    },
    {
      id: 20,
      full_name: 'Dr. Priya',
      department_id: 2,
      designation: 'Senior Physiotherapist',
      status: 'Active',
      is_active: true
    },
    {
      id: 30,
      full_name: 'Coach Vikram',
      department_id: 3,
      designation: 'S&C Specialist',
      status: 'Active',
      is_active: true
    }
  ];

  // Map Dr. Priya to Physiotherapy
  await assignSpecialistToDepartment({
    staff_id: 20,
    department_id: 2,
    department_name: 'Physiotherapy',
    is_primary: true
  });

  const activeDeptMappings = await loadSpecialistDepartmentMappings();

  // Candidate evaluation for session 502 on 2026-11-21 10:00-10:35
  const eligible = findEligibleReplacementSpecialists({
    appointment: sampleAllocations[1],
    allStaff: mockStaffPool,
    mappings: activeDeptMappings,
    allLeaves: [],
    allSessions: []
  });

  assert(eligible.length === 1, 'Only qualified Physio staff member found as eligible');
  assert(eligible[0].staff.id === 20 && eligible[0].isAvailable === true, 'Dr. Priya is available without schedule conflict');

  // Check Cross-Department Double Booking Prevention:
  // If Dr. Priya is booked in S&C at 10:00, she must NOT be available in Physio at 10:00!
  const crossDeptConflictAllocations: SessionAllocation[] = [
    {
      id: 888,
      registration_id: 102,
      athlete_name: 'Suresh Kumar',
      athlete_uid: 'ATH-2026-102',
      sport_type: 'Kabaddi',
      staff_id: 20,
      specialist_name: 'Dr. Priya',
      department_id: 3, // S&C session!
      department_name: 'Strength & Conditioning',
      scheduled_date: '2026-11-21',
      scheduled_time: '10:00:00',
      session_type: 'Standard',
      appointment_type: 'In-Person',
      status: 'scheduled'
    }
  ];

  const eligibleWithCrossConflict = findEligibleReplacementSpecialists({
    appointment: sampleAllocations[1],
    allStaff: mockStaffPool,
    mappings: activeDeptMappings,
    allLeaves: [],
    allSessions: crossDeptConflictAllocations
  });

  assert(
    eligibleWithCrossConflict.length === 1 && eligibleWithCrossConflict[0].isAvailable === false,
    'Cross-department double booking strictly detected across disciplines'
  );

  // =========================================================================
  // TEST 5: Appointment Reassignment & Replacement Read-Only Report Grant
  // =========================================================================
  console.log('\n[TEST 5] Appointment Reassignment & Read-Only Report Grant');

  let updatedSessionState: SessionAllocation[] = sampleAllocations;
  const reassignmentResult = await reassignAppointment({
    appointment: sampleAllocations[1], // session 502
    replacementSpecialist: mockStaffPool[1], // Dr. Priya
    reason: 'Specialist Annual Leave Coverage',
    reassigned_by_user_id: 1,
    reassigned_by_name: 'Admin User',
    reassigned_by_role: 'admin',
    allSessions: sampleAllocations,
    setSessions: (next) => {
      updatedSessionState = next;
    }
  });

  assert(reassignmentResult.success === true, 'Appointment successfully reassigned to replacement');
  const targetSession = updatedSessionState.find((s) => s.id === 502);
  assert(targetSession?.staff_id === 20, 'Session allocation updated with new specialist ID');
  assert(targetSession?.reassigned_from_staff_id === 10, 'Reassigned origin specialist recorded');
  assert(targetSession?.status === 'scheduled', 'Session returned from reassignment_required to scheduled');

  // Verify Read-Only Report Access Grant for Replacement Specialist
  const priyaGrants = await loadReportAccessGrants(20);
  assert(priyaGrants.length === 1, 'Read-only report access grant generated for replacement specialist');
  assert(priyaGrants[0].athlete_id === 101 && priyaGrants[0].access_level === 'read_only', 'Grant level is strictly read_only');
  assert(priyaGrants[0].reason === 'replacement_specialist', 'Grant reason is replacement_specialist');

  // Verify access evaluation
  const accessCheck = evaluateSpecialistReportAccess({
    currentStaffId: 20,
    reportSpecialistId: 10,
    athleteId: 101,
    departmentId: 2,
    programmeId: physioProg.id,
    reportId: 999,
    grants: priyaGrants
  });

  assert(accessCheck.canView === true, 'Replacement specialist granted historical viewing permission');
  assert(accessCheck.canEdit === false, 'Replacement specialist STRICTLY prohibited from editing historical report');
  assert(accessCheck.isReadOnlyReplacement === true, 'Flagged as replacement read-only access mode');

  // Verify Waitlist Option
  let waitlistSessionState: SessionAllocation[] = sampleAllocations;
  const waitlistResult = await waitlistAppointment({
    appointment: sampleAllocations[2],
    reason: 'No specialist available for emergency slot',
    actor_name: 'Admin User',
    actor_role: 'admin',
    allSessions: sampleAllocations,
    setSessions: (next) => {
      waitlistSessionState = next;
    }
  });
  assert(waitlistResult.success === true, 'Appointment waitlisted successfully');
  const waitlisted = waitlistSessionState.find((s) => s.id === 503);
  assert(waitlisted?.status === 'reassignment_required', 'Session marked reassignment_required in waitlist queue');

  // Verify Audit Logs
  const auditLogs = await loadAuditLogs();
  assert(auditLogs.length >= 4, 'All administrative and clinical reassignment actions persisted in audit ledger');

  console.log('\n🎉 ALL 5 TEST MODULES COMPLETED SUCCESSFULLY WITH 100% PASS RATE!\n');
}

runTests().catch((err) => {
  console.error('Test suite execution error:', err);
  process.exit(1);
});
