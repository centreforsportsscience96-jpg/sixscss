import React, { useEffect, useMemo, useState } from 'react';
import {
  Activity,
  AlertTriangle,
  ArrowLeft,
  Calendar,
  CheckCircle2,
  Clock,
  FileText,
  GraduationCap,
  HeartHandshake,
  Lock,
  Play,
  Plus,
  Square,
  Stethoscope,
  UserCheck,
  Users,
  Video,
  X
} from 'lucide-react';
import {
  AppointmentRequestRecord,
  Department,
  DepartmentKind,
  ExtendedRegistration,
  LeaveRequest,
  RescheduleQueueRecord,
  SessionAllocation,
  SessionExtensionRecord,
  SpecialistStaff,
  StaffAttendanceRecord,
  StaffHoliday,
  SpecialistDepartmentMapping,
  AthleteProgramme,
  ReportAccessGrant
} from '../types';
import {
  loadSpecialistDepartmentMappings,
  loadAthleteProgrammes
} from '../lib/departmentManagement';
import { loadReportAccessGrants } from '../lib/reportAccessGrants';
import { evaluateSpecialistBookingEligibility } from '../lib/attendanceService';
import {
  DEPARTMENT_KIND_BADGES,
  DEPARTMENT_KIND_LABELS,
  deptSessionDefaultDurationMinutes,
  readLocalRecords,
  resolveDepartmentKindFromName,
  STORAGE_KEYS,
  writeLocalRecords
} from '../lib/departmentHelpers';
import {
  buildSessionExtension,
  canStopSession,
  generateAvailableSlots,
  validateSlotBooking
} from '../lib/schedulingRules';
import {
  DEMO_DEPARTMENTS,
  filterStaffByExistingUsers,
  isSupabaseConfigured,
  supabase,
  usersToStaffList
} from '../lib/supabase';
import { useAuth } from '../context/AuthContext';
import { PhysioClinicalModule } from '../components/clinical/PhysioClinicalModule';
import { SncClinicalModule } from '../components/clinical/SncClinicalModule';
import { BiomechClinicalModule } from '../components/clinical/BiomechClinicalModule';
import { PsychologyClinicalModule } from '../components/clinical/PsychologyClinicalModule';
import { NutritionClinicalModule } from '../components/clinical/NutritionClinicalModule';

interface SpecialistWorkspaceViewProps {
  onNavigate?: (tab: string) => void;
}

export const SpecialistWorkspaceView: React.FC<SpecialistWorkspaceViewProps> = ({ onNavigate }) => {
  const { user, departmentsList, usersList } = useAuth();
  const departments: Department[] = departmentsList?.length ? departmentsList : DEMO_DEPARTMENTS;

  const [roleMode, setRoleMode] = useState<'Specialist' | 'Counsellor'>('Specialist');
  const [subTab, setSubTab] = useState<'clients' | 'reports' | 'dept_queue' | 'requests'>('clients');

  // Staff / HOD context
  const [staffList, setStaffList] = useState<SpecialistStaff[]>([]);
  const [activeHodDeptId, setActiveHodDeptId] = useState<number>(departments[0]?.id || 1);

  // Core data
  const [registrations, setRegistrations] = useState<ExtendedRegistration[]>([]);
  const [sessions, setSessions] = useState<SessionAllocation[]>([]);
  const [requests, setRequests] = useState<AppointmentRequestRecord[]>([]);
  const [extensions, setExtensions] = useState<SessionExtensionRecord[]>([]);
  const [rescheduleQueue, setRescheduleQueue] = useState<RescheduleQueueRecord[]>([]);
  const [leaves, setLeaves] = useState<LeaveRequest[]>([]);
  const [holidays, setHolidays] = useState<StaffHoliday[]>([]);
  const [attendance, setAttendance] = useState<StaffAttendanceRecord[]>([]);
  const [mappings, setMappings] = useState<SpecialistDepartmentMapping[]>([]);
  const [programmes, setProgrammes] = useState<AthleteProgramme[]>([]);
  const [accessGrants, setAccessGrants] = useState<ReportAccessGrant[]>([]);

  // Active Clinical Session View (when opening a patient into their department workspace)
  const [activeClinicalContext, setActiveClinicalContext] = useState<{
    athlete: ExtendedRegistration;
    kind: DepartmentKind;
    departmentId: number;
    sessionAllocationId?: number | null;
    initialReportId?: number | null;
  } | null>(null);

  // Live session timer state
  const [runningSessionId, setRunningSessionId] = useState<number | null>(null);
  const [elapsedSeconds, setElapsedSeconds] = useState<number>(0);

  // Modals
  const [showUpcomingModal, setShowUpcomingModal] = useState(false);
  const [assignTarget, setAssignTarget] = useState<{
    mode: 'queue' | 'request';
    registration: ExtendedRegistration;
    request?: AppointmentRequestRecord;
  } | null>(null);
  const [assignForm, setAssignForm] = useState({
    staff_id: 2,
    date: new Date().toISOString().slice(0, 10),
    time: '',
    overrideSameDay: false
  });
  // Resolve current specialist record
  const currentStaff = useMemo(() => {
    const email = (user?.email || '').toLowerCase();
    return (
      staffList.find((s) => s.email?.toLowerCase() === email) ||
      staffList.find((s) => s.full_name?.toLowerCase() === (user?.full_name || '').toLowerCase()) ||
      staffList[0] || {
        id: Number(user?.id) || 0,
        staff_id: `USR-${user?.id || '0'}`,
        full_name: user?.full_name || 'Attending Specialist',
        email: user?.email || '',
        phone: '',
        designation: user?.role || 'Specialist / HOD',
        primary_department_id: 1,
        department_name: departments[0]?.name || 'Physiotherapy & Rehabilitation',
        mapped_department_ids: [],
        is_active: true
      }
    );
  }, [staffList, user, departments]);

  const [attendanceEligibility, setAttendanceEligibility] = useState<{
    eligible: boolean;
    status: string;
    reason?: string;
    badge: { label: string; bg: string; text: string; dot: string };
  } | null>(null);

  useEffect(() => {
    evaluateSpecialistBookingEligibility({
      staffId: currentStaff.id,
      dateStr: new Date().toISOString().split('T')[0]
    }).then(setAttendanceEligibility);
  }, [currentStaff.id]);

  const [counsellingTarget, setCounsellingTarget] = useState<ExtendedRegistration | null>(null);
  const [counsellingForm, setCounsellingForm] = useState({
    note_date: new Date().toISOString().slice(0, 10),
    refer_to_department_id: '',
    note_text: '',
    mark_completed: false
  });
  const [toast, setToast] = useState<{ msg: string; tone: 'success' | 'info' | 'warning' } | null>(null);

  const notify = (msg: string, tone: 'success' | 'info' | 'warning' = 'info') => {
    setToast({ msg, tone });
    setTimeout(() => setToast((cur) => (cur?.msg === msg ? null : cur)), 4500);
  };

  // Load workspace data
  useEffect(() => {
    let mounted = true;
    const loadWorkspace = async () => {
      let loadedStaff = usersToStaffList(usersList);
      let loadedRegs: ExtendedRegistration[] = [];
      let loadedSessions: SessionAllocation[] = [];
      let loadedLeaves: LeaveRequest[] = [];
      let loadedHolidays: StaffHoliday[] = [];
      let loadedAtt: StaffAttendanceRecord[] = [];

      if (isSupabaseConfigured) {
        try {
          const [sRes, rRes, saRes, lRes, hRes, aRes] = await Promise.all([
            supabase.from('staff').select('*'),
            supabase.from('registrations').select('*').order('created_at', { ascending: false }),
            supabase.from('session_allocations').select('*').order('scheduled_date', { ascending: true }),
            supabase.from('leave_requests').select('*'),
            supabase.from('staff_holidays').select('*'),
            supabase.from('staff_attendance').select('*')
          ]);
          if (Array.isArray(sRes.data) && sRes.data.length > 0) {
            const filtered = filterStaffByExistingUsers(sRes.data as any, usersList);
            if (filtered.length > 0) loadedStaff = filtered;
          }
          if (Array.isArray(rRes.data)) loadedRegs = rRes.data as any;
          if (Array.isArray(saRes.data)) loadedSessions = saRes.data as any;
          if (Array.isArray(lRes.data)) loadedLeaves = lRes.data as any;
          if (Array.isArray(hRes.data)) loadedHolidays = hRes.data as any;
          if (Array.isArray(aRes.data)) loadedAtt = aRes.data as any;
        } catch {
          // Graceful fallback
        }
      }

      if (!mounted) return;
      if (loadedRegs.length === 0) {
        loadedRegs = [
          {
            id: 101,
            athlete_uid: 'ATH-2026-101',
            full_name: 'Aarav Sharma',
            dob: '2006-05-14',
            gender: 'Male',
            phone: '+91 98450 11223',
            email: 'aarav.sharma@css.org',
            category: 'Athlete',
            billing_category: 'Regular',
            sport_type: 'Athletics (400m Sprint)',
            allotted_department_id: activeHodDeptId,
            allotted_staff_id: currentStaff.id,
            appointment_date: new Date().toISOString().slice(0, 10),
            appointment_time: '10:30 AM',
            appointment_status: 'Allotted',
            counselling_completed: false,
            visit_purpose: 'Patellar tendon load management & return to sprint clearance',
            created_at: new Date().toISOString()
          }
        ];
      }

      if (loadedSessions.length === 0) {
        const today = new Date().toISOString().slice(0, 10);
        loadedSessions = loadedRegs.slice(0, 3).map((reg, idx) => {
          const dept = departments.find((d) => d.id === (reg.allotted_department_id || activeHodDeptId)) || departments[0];
          return {
            id: 500 + idx,
            registration_id: reg.id,
            athlete_name: reg.full_name,
            athlete_uid: reg.athlete_uid,
            sport_type: reg.sport_type,
            staff_id: currentStaff.id,
            specialist_name: currentStaff.full_name,
            department_id: dept.id,
            department_name: dept.name,
            scheduled_date: reg.appointment_date || today,
            scheduled_time: reg.appointment_time || '11:00 AM',
            session_type: 'Clinical Consultation',
            appointment_type: 'In-Person',
            status: 'scheduled'
          };
        });
      }

      setStaffList(loadedStaff);
      setRegistrations(loadedRegs);
      setSessions(loadedSessions);
      setLeaves(loadedLeaves);
      setHolidays(loadedHolidays);
      setAttendance(loadedAtt);
      setRequests(readLocalRecords<AppointmentRequestRecord>(STORAGE_KEYS.APPT_REQUESTS, []));
      setExtensions(readLocalRecords<SessionExtensionRecord>(STORAGE_KEYS.SESSION_EXTENSIONS, []));
      setRescheduleQueue(readLocalRecords<RescheduleQueueRecord>(STORAGE_KEYS.RESCHEDULE_QUEUE, []));

      loadSpecialistDepartmentMappings().then((m) => { if (mounted) setMappings(m); });
      loadAthleteProgrammes().then((p) => { if (mounted) setProgrammes(p); });
    };
    loadWorkspace();
    return () => {
      mounted = false;
    };
  }, [activeHodDeptId]);

  useEffect(() => {
    if (currentStaff?.id) {
      loadReportAccessGrants(currentStaff.id).then(setAccessGrants);
    }
  }, [currentStaff?.id]);

  useEffect(() => {
    if (!runningSessionId) return;
    const timer = setInterval(() => setElapsedSeconds((s) => s + 1), 1000);
    return () => clearInterval(timer);
  }, [runningSessionId]);

  const todayStr = new Date().toISOString().slice(0, 10);

  const specialistActiveDepts = useMemo(() => {
    const staffMappings = mappings.filter(
      (m) => Number(m.staff_id) === Number(currentStaff.id) && m.is_active
    );
    if (staffMappings.length === 0) {
      return departments.filter(
        (d) => d.id === currentStaff.primary_department_id || d.id === 1
      );
    }
    const deptIds = new Set(staffMappings.map((m) => Number(m.department_id)));
    return departments.filter((d) => deptIds.has(Number(d.id)));
  }, [mappings, currentStaff, departments]);

  const reassignmentAlertSessions = useMemo(() => {
    return sessions.filter(
      (s) =>
        s.status === 'reassignment_required' &&
        (Number(s.staff_id) === Number(currentStaff.id) ||
          Number(s.reassigned_from_staff_id) === Number(currentStaff.id) ||
          Number(s.department_id) === Number(activeHodDeptId))
    );
  }, [sessions, currentStaff, activeHodDeptId]);

  const todaysQueue = useMemo(
    () =>
      sessions.filter((s) => {
        const isDate = s.scheduled_date === todayStr;
        const isNotDone = s.status !== 'completed' && s.status !== 'cancelled';
        const isDept = Number(s.department_id) === Number(activeHodDeptId);
        const isMine = Number(s.staff_id) === Number(currentStaff.id);
        return isDate && isNotDone && (isDept || isMine);
      }),
    [sessions, todayStr, activeHodDeptId, currentStaff]
  );

  const upcomingAndPast = useMemo(
    () => sessions.filter((s) => s.scheduled_date !== todayStr || s.status === 'completed'),
    [sessions, todayStr]
  );

  const completedCount = useMemo(
    () => sessions.filter((s) => s.status === 'completed').length,
    [sessions]
  );

  const activeHodDept = useMemo(
    () => departments.find((d) => d.id === activeHodDeptId) || departments[0],
    [departments, activeHodDeptId]
  );

  const deptQueueRegistrations = useMemo(
    () =>
      registrations.filter(
        (r) =>
          Number(r.allotted_department_id) === activeHodDeptId ||
          Number(r.referred_to_department_id) === activeHodDeptId
      ),
    [registrations, activeHodDeptId]
  );

  // Unified My Reports union across ALL 5 departments (fixing legacy omission of Nutrition!)
  const unifiedMyReports = useMemo(() => {
    const items: {
      id: number;
      kind: DepartmentKind;
      athleteId: number;
      athleteName: string;
      title: string;
      date: string;
    }[] = [];

    const nameFor = (athId: number) =>
      registrations.find((r) => r.id === athId)?.full_name || `Athlete #${athId}`;

    readLocalRecords<any>(STORAGE_KEYS.PHYSIO_REPORTS, []).forEach((r) =>
      items.push({
        id: r.id,
        kind: 'physio',
        athleteId: r.athlete_id,
        athleteName: nameFor(r.athlete_id),
        title: `Phase ${r.phase_step || 1} — ${r.provisional_diagnosis || 'Physio SOAP'}`,
        date: r.report_date || r.created_at || ''
      })
    );
    readLocalRecords<any>(STORAGE_KEYS.SNC_REPORTS, []).forEach((r) =>
      items.push({
        id: r.id,
        kind: 'snc',
        athleteId: r.athlete_id,
        athleteName: nameFor(r.athlete_id),
        title: `${r.training_type || 'S&C'} (Load ${r.session_load || 0})`,
        date: r.session_date || r.created_at || ''
      })
    );
    readLocalRecords<any>(STORAGE_KEYS.BIOMECH_CASES, []).forEach((c) =>
      items.push({
        id: c.id,
        kind: 'biomech',
        athleteId: c.athlete_id,
        athleteName: c.athlete_name || nameFor(c.athlete_id),
        title: `${c.test_type || 'Biomech Case'} (${c.status})`,
        date: c.test_date || c.created_at || ''
      })
    );
    readLocalRecords<any>(STORAGE_KEYS.PSYCH_REPORTS, []).forEach((p) =>
      items.push({
        id: p.id,
        kind: 'psych',
        athleteId: p.athlete_id,
        athleteName: nameFor(p.athlete_id),
        title: `Psychology (${p.report_payload?.assessment_phase || 'Session Report'})`,
        date: p.report_payload?.report_date || p.created_at || ''
      })
    );
    readLocalRecords<any>(STORAGE_KEYS.NUTRITION_REPORTS, []).forEach((n) =>
      items.push({
        id: n.id,
        kind: 'nutrition',
        athleteId: n.athlete_id,
        athleteName: nameFor(n.athlete_id),
        title: `Nutrition Assessment (HEI ${n.hei_score ?? '-'}/100)`,
        date: n.report_payload?.date_of_assessment || n.created_at || ''
      })
    );
    return items.sort((a, b) => String(b.date).localeCompare(String(a.date)));
  }, [registrations, activeClinicalContext]);

  // Open Patient in matching Department Module
  const openClinicalSession = (
    athleteId: number,
    deptNameOrId: string | number,
    sessionAllocationId?: number | null,
    initialReportId?: number | null,
    explicitKind?: DepartmentKind
  ) => {
    const reg = registrations.find((r) => r.id === athleteId) || {
      id: athleteId,
      athlete_uid: `ATH-${athleteId}`,
      full_name: 'Registered Athlete',
      dob: '',
      gender: 'Male',
      phone: '',
      email: '',
      category: 'Athlete',
      billing_category: 'Regular',
      sport_type: 'Athletics',
      created_at: new Date().toISOString()
    };
    const dept =
      typeof deptNameOrId === 'number'
        ? departments.find((d) => d.id === deptNameOrId) || departments[0]
        : departments.find((d) => d.name === deptNameOrId) || departments[0];
    const resolvedKind = explicitKind || resolveDepartmentKindFromName(dept.name);
    const kind: DepartmentKind = resolvedKind === 'other' ? 'physio' : resolvedKind;
    setActiveClinicalContext({
      athlete: reg,
      kind,
      departmentId: dept.id,
      sessionAllocationId,
      initialReportId
    });
  };

  // Stop session (only first 15 minutes allowed -> reschedule_queue)
  const handleStopSession = async (sess: SessionAllocation) => {
    const check = canStopSession(sess.scheduled_date, sess.scheduled_time, sess.status);
    if (!check.allowed) {
      notify(check.reason || 'Stop Session unavailable.', 'warning');
      return;
    }
    const queueItem: RescheduleQueueRecord = {
      id: Date.now(),
      registration_id: sess.registration_id,
      athlete_name: sess.athlete_name,
      original_appointment_date: sess.scheduled_date,
      original_appointment_time: sess.scheduled_time,
      reason: 'session_stopped',
      status: 'pending',
      flagged_by_staff_id: sess.staff_id,
      created_at: new Date().toISOString()
    };
    if (isSupabaseConfigured) {
      // The Front Desk / IT reschedule queue reads this table, so the row must reach Supabase.
      // id comes from the sequence (Date.now() overflows INTEGER); athlete_name is derived from registration_id.
      const { error: cancelErr } = await supabase
        .from('session_allocations')
        .update({ status: 'cancelled' })
        .eq('id', sess.id);
      if (cancelErr) {
        notify(`Could not stop the session: ${cancelErr.message}`, 'warning');
        return;
      }
      const { id: _tempId, athlete_name: _an, ...row } = queueItem;
      const { data: queued, error: queueErr } = await supabase
        .from('reschedule_queue')
        .insert(row)
        .select('id')
        .single();
      if (queueErr) {
        notify(`Session stopped, but it could not be added to the reschedule queue: ${queueErr.message}`, 'warning');
      } else if (queued?.id) {
        queueItem.id = Number(queued.id);
      }
    }
    const nextQueue = [queueItem, ...rescheduleQueue];
    setRescheduleQueue(nextQueue);
    writeLocalRecords(STORAGE_KEYS.RESCHEDULE_QUEUE, nextQueue);
    setSessions((prev) => prev.map((s) => (s.id === sess.id ? { ...s, status: 'cancelled' } : s)));
    if (runningSessionId === sess.id) setRunningSessionId(null);
    notify(`${sess.athlete_name}'s session stopped & sent to Front Desk Reschedule Queue.`, 'info');
  };

  // Extend session (+15m / +30m physio or dept duration, checked against next booking)
  const handleExtendSession = async (sess: SessionAllocation) => {
    const dur = deptSessionDefaultDurationMinutes(sess.department_name);
    // Legacy extend_specialist_session.php: chained after any earlier extension, pending athlete confirmation.
    const built = buildSessionExtension(sess, dur, extensions, sessions);
    if ('reason' in built) {
      notify(built.reason, 'warning');
      return;
    }
    const newExt = built.record;
    const nextExts = [newExt, ...extensions];
    setExtensions(nextExts);
    writeLocalRecords(STORAGE_KEYS.SESSION_EXTENSIONS, nextExts);
    notify(`Extension of +${dur} mins sent to ${sess.athlete_name} for confirmation.`, 'success');
  };

  const isAssignDateToday = useMemo(() => {
    return assignForm.date === new Date().toISOString().split('T')[0];
  }, [assignForm.date]);

  // Legacy PHP Allotment Rule:
  // For same-day: ONLY specialists mapped to activeHodDeptId who are marked 'in_office' (unless override is checked)
  // For future dates: specialists mapped to activeHodDeptId, excluding those on approved leave
  const eligibleSpecialistsForAssign = useMemo(() => {
    const deptId = activeHodDeptId;
    const deptStaff = staffList.filter((s) => {
      const isPrimary = Number(s.primary_department_id) === deptId;
      const isMapped = Array.isArray(s.mapped_department_ids) && s.mapped_department_ids.includes(deptId);
      return isPrimary || isMapped;
    });

    if (!isAssignDateToday || assignForm.overrideSameDay) {
      return deptStaff.filter((s) => {
        const onLeave = leaves.some(
          (l) =>
            Number(l.staff_id) === s.id &&
            l.status === 'Approved' &&
            assignForm.date >= l.start_date &&
            assignForm.date <= l.end_date
        );
        return !onLeave;
      });
    }

    // Same-day: strictly specialists marked in_office
    return deptStaff.filter((s) => {
      const att = attendance.find((a) => Number(a.staff_id) === s.id && a.date === assignForm.date);
      if (!att || !att.clock_in || att.clock_out) return false;
      const st = String(att.status || '').toLowerCase();
      const notes = String(att.notes || '').toLowerCase();
      if (st.includes('out') || notes.includes('lunch') || notes.includes('out of office')) return false;
      return true;
    });
  }, [staffList, activeHodDeptId, assignForm.date, isAssignDateToday, assignForm.overrideSameDay, leaves, attendance]);

  useEffect(() => {
    if (eligibleSpecialistsForAssign.length > 0) {
      const exists = eligibleSpecialistsForAssign.some((s) => s.id === assignForm.staff_id);
      if (!exists) {
        setAssignForm((prev) => ({ ...prev, staff_id: eligibleSpecialistsForAssign[0].id }));
      }
    }
  }, [eligibleSpecialistsForAssign]);

  // Slots for HOD Assign Modal
  const assignModalSlots = useMemo(() => {
    if (!assignTarget || !assignForm.staff_id) return { dateBlockedReason: null, slots: [] };
    return generateAvailableSlots({
      dateStr: assignForm.date,
      staffId: assignForm.staff_id,
      departmentName: activeHodDept?.name || 'Physiotherapy',
      sessions,
      extensions,
      holidays,
      leaves,
      attendance,
      overrideSameDayCutoff: assignForm.overrideSameDay,
      requireActiveAttendance: false
    });
  }, [assignTarget, assignForm, activeHodDept, sessions, extensions, holidays, leaves, attendance]);

  const handleConfirmHodAssign = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!assignTarget || !assignForm.time) return;

    const validation = validateSlotBooking(
      {
        dateStr: assignForm.date,
        staffId: assignForm.staff_id,
        departmentName: activeHodDept?.name || 'Physiotherapy',
        sessions,
        extensions,
        holidays,
        leaves,
        attendance,
        overrideSameDayCutoff: assignForm.overrideSameDay
      },
      assignForm.time
    );
    if (!validation.ok) {
      notify(validation.message || 'Slot blocked by scheduling buffer rules.', 'warning');
      return;
    }

    const assignedStaff = staffList.find((s) => s.id === assignForm.staff_id) || currentStaff;
    const newSession: SessionAllocation = {
      id: Date.now(),
      registration_id: assignTarget.registration.id,
      athlete_name: assignTarget.registration.full_name,
      athlete_uid: assignTarget.registration.athlete_uid,
      sport_type: assignTarget.registration.sport_type,
      staff_id: assignedStaff.id,
      specialist_name: assignedStaff.full_name,
      department_id: activeHodDept.id,
      department_name: activeHodDept.name,
      scheduled_date: assignForm.date,
      scheduled_time: assignForm.time,
      session_type: 'HOD Allotted Session',
      appointment_type: 'In-Person',
      status: 'scheduled'
    };

    setSessions((prev) => [newSession, ...prev]);
    setRegistrations((prev) =>
      prev.map((r) =>
        r.id === assignTarget.registration.id
          ? {
              ...r,
              allotted_staff_id: assignedStaff.id,
              appointment_date: assignForm.date,
              appointment_time: assignForm.time,
              appointment_status: 'Allotted'
            }
          : r
      )
    );

    if (assignTarget.request) {
      const nextReqs = requests.map((rq) =>
        rq.id === assignTarget.request?.id ? { ...rq, status: 'assigned', assigned_staff_id: assignedStaff.id } : rq
      );
      setRequests(nextReqs);
      writeLocalRecords(STORAGE_KEYS.APPT_REQUESTS, nextReqs);
    }

    if (isSupabaseConfigured) {
      try {
        await supabase.from('session_allocations').insert([
          {
            registration_id: newSession.registration_id,
            staff_id: newSession.staff_id,
            department_id: newSession.department_id,
            scheduled_date: newSession.scheduled_date,
            scheduled_time: newSession.scheduled_time,
            session_type: newSession.session_type,
            status: 'scheduled'
          }
        ]);
      } catch {
        // Ignore if local fallback mode
      }
    }

    setAssignTarget(null);
    notify(`Assigned ${assignTarget.registration.full_name} to ${assignedStaff.full_name} at ${assignForm.time}.`, 'success');
  };

  const handleSaveCounselling = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!counsellingTarget) return;
    const refDeptId = counsellingForm.refer_to_department_id
      ? Number(counsellingForm.refer_to_department_id)
      : null;

    setRegistrations((prev) =>
      prev.map((r) =>
        r.id === counsellingTarget.id
          ? {
              ...r,
              counselling_notes: counsellingForm.note_text,
              counselling_completed: counsellingForm.mark_completed,
              referred_to_department_id: refDeptId ?? r.referred_to_department_id
            }
          : r
      )
    );

    const existing = readLocalRecords<any>(STORAGE_KEYS.COUNSELLING_NOTES, []);
    writeLocalRecords(STORAGE_KEYS.COUNSELLING_NOTES, [
      {
        id: Date.now(),
        registration_id: counsellingTarget.id,
        counsellor_staff_id: currentStaff.id,
        ...counsellingForm
      },
      ...existing
    ]);

    if (isSupabaseConfigured) {
      try {
        await supabase
          .from('registrations')
          .update({
            counselling_notes: counsellingForm.note_text,
            counselling_completed: counsellingForm.mark_completed,
            ...(refDeptId ? { referred_to_department_id: refDeptId } : {})
          })
          .eq('id', counsellingTarget.id);
      } catch {
        // Local persistence succeeded
      }
    }

    setCounsellingTarget(null);
    notify(
      refDeptId
        ? `Counselling saved & athlete referred to Department #${refDeptId} HOD Queue.`
        : 'Counselling session notes saved.',
      'success'
    );
  };

  // If currently inside a specific department's clinical workspace, render that module cleanly
  if (activeClinicalContext) {
    const isReplacementReadOnly = accessGrants.some(
      (g) =>
        g.is_active &&
        Number(g.athlete_id) === Number(activeClinicalContext.athlete.id) &&
        Number(g.granted_to_specialist_id) === Number(currentStaff.id)
    );

    const modProps = {
      athlete: activeClinicalContext.athlete,
      specialistId: currentStaff.id,
      specialistName: currentStaff.full_name,
      departmentId: activeClinicalContext.departmentId,
      sessionAllocationId: activeClinicalContext.sessionAllocationId,
      initialReportId: activeClinicalContext.initialReportId,
      isReadOnly: isReplacementReadOnly,
      onNotify: notify,
      onSessionCompleted: () => {
        if (activeClinicalContext.sessionAllocationId) {
          setSessions((prev) =>
            prev.map((s) =>
              s.id === activeClinicalContext.sessionAllocationId ? { ...s, status: 'completed' } : s
            )
          );
        }
      }
    };

    return (
      <div className="space-y-4">
        {toast && (
          <div className="fixed bottom-5 right-5 z-50 px-4 py-3 rounded-xl bg-slate-900 text-white text-xs font-bold shadow-xl">
            {toast.msg}
          </div>
        )}

        {isReplacementReadOnly && (
          <div className="p-4 rounded-2xl bg-slate-900 text-white flex items-center justify-between shadow-md">
            <div className="flex items-center gap-3">
              <div className="w-9 h-9 rounded-xl bg-amber-500/20 text-amber-400 flex items-center justify-center font-bold">
                <Lock className="w-5 h-5" />
              </div>
              <div>
                <p className="text-xs font-black">
                  Historical Assessment Record (Read-Only Access)
                </p>
                <p className="text-3xs text-slate-300">
                  You have replacement specialist historical access for this athlete's programme. Form editing is locked to preserve original author clinical attribution.
                </p>
              </div>
            </div>
            <span className="px-3 py-1 rounded-full bg-amber-400 text-slate-950 text-[10px] font-black uppercase tracking-wider">
              Read-Only
            </span>
          </div>
        )}

        <div className="bg-white/95 border border-slate-200 rounded-2xl p-3 shadow-sm flex flex-wrap items-center justify-between gap-3 no-print">
          <button
            type="button"
            onClick={() => setActiveClinicalContext(null)}
            className="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 text-xs font-black flex items-center gap-1.5"
          >
            <ArrowLeft className="w-4 h-4" />
            Back to Specialist Queue
          </button>

          {/* Department Workspace Switcher */}
          <div className="flex flex-wrap items-center gap-1.5">
            {(['physio', 'snc', 'biomech', 'psych', 'nutrition'] as DepartmentKind[]).map((k) => {
              const active = activeClinicalContext.kind === k;
              const badge = DEPARTMENT_KIND_BADGES[k];
              return (
                <button
                  key={k}
                  type="button"
                  onClick={() => setActiveClinicalContext({ ...activeClinicalContext, kind: k })}
                  className={`px-3 py-1.5 rounded-xl text-xs font-black border transition ${
                    active
                      ? 'bg-[#0a192f] text-white border-[#0a192f] shadow-sm'
                      : `${badge.bg} ${badge.text} ${badge.border} opacity-80 hover:opacity-100`
                  }`}
                >
                  {DEPARTMENT_KIND_LABELS[k]}
                </button>
              );
            })}
          </div>
        </div>

        {activeClinicalContext.kind === 'physio' && <PhysioClinicalModule {...modProps} />}
        {activeClinicalContext.kind === 'snc' && <SncClinicalModule {...modProps} />}
        {activeClinicalContext.kind === 'biomech' && <BiomechClinicalModule {...modProps} />}
        {activeClinicalContext.kind === 'psych' && <PsychologyClinicalModule {...modProps} />}
        {activeClinicalContext.kind === 'nutrition' && <NutritionClinicalModule {...modProps} />}
      </div>
    );
  }

  return (
    <div className="space-y-6">
      {toast && (
        <div className="fixed bottom-5 right-5 z-50 px-4 py-3 rounded-xl bg-slate-900 text-white text-xs font-bold shadow-xl">
          {toast.msg}
        </div>
      )}

      {/* Top Role Tabs + HOD Department Switcher Banner */}
      <div className="bg-gradient-to-r from-[#0a192f] via-[#102a4e] to-[#005af5] rounded-3xl p-6 text-white shadow-xl flex flex-wrap items-center justify-between gap-4">
        <div>
          <p className="text-[10px] font-black uppercase tracking-widest text-blue-300">
            Legacy Specialist Command Center · {currentStaff.full_name}
          </p>
          <h2 className="text-2xl font-black tracking-tight mt-0.5">
            {roleMode === 'Specialist' ? 'Specialist Clinical Workspace' : 'Counsellor & Intake Desk'}
          </h2>
          <div className="flex flex-wrap items-center gap-2 mt-3">
            <button
              type="button"
              onClick={() => setRoleMode('Specialist')}
              className={`px-3.5 py-1.5 rounded-xl text-xs font-black flex items-center gap-1.5 transition ${
                roleMode === 'Specialist' ? 'bg-white text-[#0a192f]' : 'bg-white/10 text-white hover:bg-white/20'
              }`}
            >
              <Stethoscope className="w-3.5 h-3.5" /> Specialist
            </button>
            <button
              type="button"
              onClick={() => setRoleMode('Counsellor')}
              className={`px-3.5 py-1.5 rounded-xl text-xs font-black flex items-center gap-1.5 transition ${
                roleMode === 'Counsellor' ? 'bg-white text-[#0a192f]' : 'bg-white/10 text-white hover:bg-white/20'
              }`}
            >
              <HeartHandshake className="w-3.5 h-3.5" /> Counsellor
            </button>
            {onNavigate && (
              <button
                type="button"
                onClick={() => onNavigate('interns')}
                className="px-3.5 py-1.5 rounded-xl text-xs font-black bg-white/10 text-white hover:bg-white/20 flex items-center gap-1.5"
              >
                <GraduationCap className="w-3.5 h-3.5" /> Mentor (Interns)
              </button>
            )}
          </div>
        </div>

        {/* Department Switcher & Workspace Selector */}
        <div className="flex flex-col sm:items-end gap-2">
          {specialistActiveDepts.length > 1 ? (
            <div className="flex flex-wrap items-center gap-1.5 p-1 rounded-2xl bg-white/10 border border-white/20">
              <span className="text-[10px] font-black uppercase tracking-wider text-blue-200 px-2">Workspace:</span>
              {specialistActiveDepts.map((d) => (
                <button
                  key={d.id}
                  type="button"
                  onClick={() => setActiveHodDeptId(d.id)}
                  className={`px-3 py-1.5 rounded-xl text-xs font-black transition ${
                    activeHodDeptId === d.id
                      ? 'bg-white text-blue-900 shadow-sm'
                      : 'text-blue-100 hover:bg-white/20'
                  }`}
                >
                  {d.name.split('&')[0].trim()}
                </button>
              ))}
            </div>
          ) : (
            <div className="flex items-center gap-2 bg-white/10 border border-white/20 rounded-xl px-3 py-2">
              <span className="text-[10px] font-black uppercase tracking-wider text-blue-200">Department:</span>
              <span className="text-xs font-black text-white">{activeHodDept?.name || 'Physiotherapy'}</span>
            </div>
          )}

          {/* Live Specialist Attendance Indicator */}
          {attendanceEligibility && (
            <div className="flex items-center gap-2">
              <span className={`px-3 py-1 rounded-full text-xs font-black flex items-center gap-1.5 shadow-xs ${attendanceEligibility.badge.bg} ${attendanceEligibility.badge.text}`}>
                <span className={`w-2 h-2 rounded-full ${attendanceEligibility.badge.dot}`} />
                <span>{attendanceEligibility.badge.label}</span>
              </span>
              {attendanceEligibility.status === 'not_marked' && onNavigate && (
                <button
                  type="button"
                  onClick={() => onNavigate('my_attendance')}
                  className="px-2.5 py-1 rounded-xl bg-white/20 hover:bg-white/30 text-white text-[11px] font-black transition flex items-center gap-1 shadow-xs"
                  title="Mark In Office to become available for same-day bookings"
                >
                  <Clock className="w-3 h-3 text-amber-300" />
                  <span>Clock In</span>
                </button>
              )}
            </div>
          )}

          {onNavigate && (
            <button
              type="button"
              onClick={() => onNavigate('reports')}
              className="text-xs font-bold text-blue-200 hover:text-white underline"
            >
              Open Standalone Reports Hub →
            </button>
          )}
        </div>
      </div>

      {/* Reassignment Required Warning Banner */}
      {reassignmentAlertSessions.length > 0 && (
        <div className="p-4 rounded-2xl bg-amber-50 border border-amber-200 text-amber-900 flex items-center justify-between shadow-xs">
          <div className="flex items-center gap-3">
            <div className="w-9 h-9 rounded-xl bg-amber-100 text-amber-700 flex items-center justify-center font-black shrink-0">
              <AlertTriangle className="w-5 h-5" />
            </div>
            <div>
              <p className="text-xs font-black">
                {reassignmentAlertSessions.length} Appointment(s) Flagged for Reassignment
              </p>
              <p className="text-3xs text-amber-700 font-medium">
                Sessions flagged due to specialist leave or department reallocation. Contact Frontdesk/Admin for replacement assignment.
              </p>
            </div>
          </div>
          <button
            type="button"
            onClick={() => setShowUpcomingModal(true)}
            className="px-3.5 py-1.5 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold transition shrink-0"
          >
            Review Sessions
          </button>
        </div>
      )}

      {roleMode === 'Specialist' ? (
        <>
          {/* 3 KPI Cards */}
          <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div className="bg-white/95 border border-slate-200 rounded-2xl p-5 shadow-sm flex items-center justify-between">
              <div>
                <p className="text-[10px] font-black uppercase tracking-wider text-slate-400">Today's Queue</p>
                <p className="text-3xl font-black text-slate-900 mt-1">{todaysQueue.length}</p>
              </div>
              <div className="w-11 h-11 rounded-2xl bg-blue-50 text-blue-600 flex items-center justify-center">
                <Users className="w-5 h-5" />
              </div>
            </div>
            <div className="bg-white/95 border border-slate-200 rounded-2xl p-5 shadow-sm flex items-center justify-between">
              <div>
                <p className="text-[10px] font-black uppercase tracking-wider text-slate-400">Completed Sessions</p>
                <p className="text-3xl font-black text-emerald-600 mt-1">{completedCount}</p>
              </div>
              <div className="w-11 h-11 rounded-2xl bg-emerald-50 text-emerald-600 flex items-center justify-center">
                <CheckCircle2 className="w-5 h-5" />
              </div>
            </div>
            <button
              type="button"
              onClick={() => setShowUpcomingModal(true)}
              className="bg-white/95 border border-slate-200 hover:border-blue-400 rounded-2xl p-5 shadow-sm flex items-center justify-between text-left transition"
            >
              <div>
                <p className="text-[10px] font-black uppercase tracking-wider text-slate-400">Upcoming &amp; Reschedule</p>
                <p className="text-3xl font-black text-indigo-600 mt-1">{upcomingAndPast.length}</p>
              </div>
              <div className="w-11 h-11 rounded-2xl bg-indigo-50 text-indigo-600 flex items-center justify-center">
                <Calendar className="w-5 h-5" />
              </div>
            </button>
          </div>

          {/* 4 Legacy Subtabs */}
          <div className="bg-white/95 border border-slate-200 rounded-2xl p-2 flex flex-wrap gap-2 shadow-sm">
            {[
              { id: 'clients', label: `My Clients (${sessions.length})` },
              { id: 'reports', label: `My Reports (${unifiedMyReports.length})` },
              { id: 'dept_queue', label: `HOD Dept Queue (${deptQueueRegistrations.length})` },
              { id: 'requests', label: `Appointments Requests (${requests.length})` }
            ].map((t) => (
              <button
                key={t.id}
                type="button"
                onClick={() => setSubTab(t.id as any)}
                className={`px-4 py-2 rounded-xl text-xs font-black transition ${
                  subTab === t.id ? 'bg-[#005af5] text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100'
                }`}
              >
                {t.label}
              </button>
            ))}
          </div>

          {subTab === 'clients' && (
            <div className="space-y-5">
              {/* Today's Queue Table */}
              <div className="bg-white/95 border border-slate-200 rounded-2xl p-5 shadow-sm space-y-3">
                <div className="flex items-center justify-between">
                  <h3 className="text-sm font-black text-slate-900">Today's Queue ({todayStr})</h3>
                  {runningSessionId && (
                    <span className="px-3 py-1 rounded-full bg-rose-50 text-rose-700 border border-rose-200 text-xs font-black animate-pulse">
                      Live Session Timer: {Math.floor(elapsedSeconds / 60)}m {elapsedSeconds % 60}s
                    </span>
                  )}
                </div>

                {todaysQueue.length === 0 ? (
                  <p className="text-xs text-slate-400 py-6 text-center">No pending sessions in Today's Queue.</p>
                ) : (
                  <div className="space-y-2.5">
                    {todaysQueue.map((sess) => {
                      const deptKind = resolveDepartmentKindFromName(sess.department_name);
                      const isLive = runningSessionId === sess.id;
                      return (
                        <div key={sess.id} className="p-4 rounded-2xl border border-slate-200/90 bg-slate-50/70 flex flex-wrap items-center justify-between gap-3">
                          <div>
                            <div className="flex items-center gap-2">
                              <span className="font-black text-sm text-slate-900">{sess.athlete_name}</span>
                              <span className="px-2 py-0.5 rounded-full text-[10px] font-black bg-blue-100 text-blue-700">
                                {sess.department_name}
                              </span>
                              <span className="text-[11px] font-bold text-slate-500">
                                {sess.scheduled_time} ({deptSessionDefaultDurationMinutes(sess.department_name)} min)
                              </span>
                            </div>
                            <p className="text-xs text-slate-500 mt-0.5">
                              {sess.sport_type} · {sess.session_type}
                              {(() => {
                                const prog = programmes.find(
                                  (p) =>
                                    Number(p.athlete_id) === Number(sess.registration_id) &&
                                    Number(p.department_id) === Number(sess.department_id)
                                );
                                if (prog) {
                                  return (
                                    <span className="ml-2 font-mono font-bold text-indigo-600 bg-indigo-50 px-2 py-0.5 rounded-md text-[10px]">
                                      {prog.programme_code} (Session {sess.session_number || 1} of {prog.total_planned_sessions})
                                    </span>
                                  );
                                }
                                return null;
                              })()}
                            </p>
                          </div>

                          <div className="flex flex-wrap items-center gap-2">
                            <button
                              type="button"
                              onClick={() => {
                                if (isLive) {
                                  setRunningSessionId(null);
                                } else {
                                  setRunningSessionId(sess.id);
                                  setElapsedSeconds(0);
                                }
                              }}
                              className={`px-3 py-1.5 rounded-xl text-xs font-bold flex items-center gap-1 ${
                                isLive ? 'bg-slate-800 text-white' : 'bg-indigo-50 text-indigo-700 border border-indigo-200'
                              }`}
                            >
                              {isLive ? <Clock className="w-3.5 h-3.5" /> : <Play className="w-3.5 h-3.5" />}
                              {isLive ? 'Pause Timer' : 'Start Meeting (Host)'}
                            </button>

                            <button
                              type="button"
                              onClick={() => handleExtendSession(sess)}
                              className="px-3 py-1.5 rounded-xl bg-amber-50 text-amber-800 border border-amber-200 text-xs font-bold"
                            >
                              + Extend
                            </button>
                            <button
                              type="button"
                              onClick={() => handleStopSession(sess)}
                              className="px-3 py-1.5 rounded-xl bg-rose-50 text-rose-700 border border-rose-200 text-xs font-bold flex items-center gap-1"
                            >
                              <Square className="w-3 h-3" /> Stop (≤15m)
                            </button>
                            <button
                              type="button"
                              onClick={() =>
                                openClinicalSession(
                                  sess.registration_id,
                                  sess.department_name || sess.department_id,
                                  sess.id,
                                  null,
                                  deptKind === 'other' ? 'physio' : deptKind
                                )
                              }
                              className="px-4 py-1.5 rounded-xl bg-[#005af5] hover:bg-blue-700 text-white text-xs font-black shadow-sm"
                            >
                              Open Department Workspace →
                            </button>
                          </div>
                        </div>
                      );
                    })}
                  </div>
                )}
              </div>

              {/* Quick Launch All 5 Department Clinical Workspaces for Any Athlete */}
              <div className="bg-white/95 border border-slate-200 rounded-2xl p-5 shadow-sm space-y-3">
                <h3 className="text-sm font-black text-slate-900">Upcoming &amp; Past Sessions + Direct Clinical Launch</h3>
                <div className="overflow-x-auto">
                  <table className="w-full text-xs text-left">
                    <thead className="bg-slate-50 text-[10px] font-black uppercase text-slate-400">
                      <tr>
                        <th className="p-2.5">Athlete</th>
                        <th className="p-2.5">Department</th>
                        <th className="p-2.5">Schedule</th>
                        <th className="p-2.5">Status</th>
                        <th className="p-2.5 text-right">Action</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                      {(upcomingAndPast.length ? upcomingAndPast : sessions).map((s) => (
                        <tr key={s.id}>
                          <td className="p-2.5 font-bold text-slate-800">{s.athlete_name}</td>
                          <td className="p-2.5 text-slate-600">{s.department_name}</td>
                          <td className="p-2.5 text-slate-500">{s.scheduled_date} · {s.scheduled_time}</td>
                          <td className="p-2.5">
                            <span className={`px-2 py-0.5 rounded-full text-[10px] font-black uppercase ${
                              s.status === 'completed' ? 'bg-emerald-50 text-emerald-700' : 'bg-blue-50 text-blue-700'
                            }`}>
                              {s.status}
                            </span>
                          </td>
                          <td className="p-2.5 text-right">
                            <button
                              type="button"
                              onClick={() => openClinicalSession(s.registration_id, s.department_name, s.id)}
                              className="px-3 py-1 rounded-lg bg-slate-900 text-white text-[11px] font-bold"
                            >
                              Open Workspace / Report
                            </button>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              </div>
            </div>
          )}

          {subTab === 'reports' && (
            <div className="bg-white/95 border border-slate-200 rounded-2xl p-5 shadow-sm space-y-3">
              <h3 className="text-sm font-black text-slate-900">
                My Clinical Reports (All 5 Departments Unified)
              </h3>
              {unifiedMyReports.length === 0 ? (
                <p className="text-xs text-slate-400 py-8 text-center">No saved clinical reports yet. Open a patient session to create one.</p>
              ) : (
                <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
                  {unifiedMyReports.map((rep) => {
                    const badge = DEPARTMENT_KIND_BADGES[rep.kind];
                    return (
                      <div key={`${rep.kind}-${rep.id}`} className="p-4 rounded-xl border border-slate-200 flex items-center justify-between gap-3">
                        <div>
                          <span className={`px-2 py-0.5 rounded-full text-[10px] font-black uppercase border ${badge.bg} ${badge.text} ${badge.border}`}>
                            {DEPARTMENT_KIND_LABELS[rep.kind]}
                          </span>
                          <p className="text-xs font-black text-slate-900 mt-1">{rep.athleteName}</p>
                          <p className="text-[11px] text-slate-600">{rep.title}</p>
                          <p className="text-[10px] text-slate-400">{String(rep.date).slice(0, 10)}</p>
                        </div>
                        <button
                          type="button"
                          onClick={() => openClinicalSession(rep.athleteId, activeHodDept.id, null, rep.id, rep.kind)}
                          className="px-3 py-1.5 rounded-xl bg-blue-600 text-white text-xs font-bold"
                        >
                          View Report
                        </button>
                      </div>
                    );
                  })}
                </div>
              )}
            </div>
          )}

          {subTab === 'dept_queue' && (
            <div className="bg-white/95 border border-slate-200 rounded-2xl p-5 shadow-sm space-y-3">
              <div className="flex items-center justify-between">
                <div>
                  <h3 className="text-sm font-black text-slate-900">HOD Department Queue — {activeHodDept?.name}</h3>
                  <p className="text-xs text-slate-500">Assign department allocations &amp; Phase 4 / Counselling referrals to specialists</p>
                </div>
              </div>
              <div className="space-y-2.5">
                {deptQueueRegistrations.map((reg) => (
                  <div key={reg.id} className="p-4 rounded-xl border border-slate-200 bg-slate-50/70 flex flex-wrap items-center justify-between gap-3">
                    <div>
                      <p className="text-sm font-black text-slate-900">
                        {reg.full_name} <span className="text-xs font-semibold text-slate-500">({reg.athlete_uid})</span>
                      </p>
                      <p className="text-xs text-slate-500">{reg.sport_type} · {reg.visit_purpose || 'Consultation'}</p>
                    </div>
                    <div className="flex items-center gap-2">
                      <button
                        type="button"
                        onClick={() => {
                          setAssignTarget({ mode: 'queue', registration: reg });
                          setAssignForm({
                            staff_id: currentStaff.id,
                            date: new Date().toISOString().slice(0, 10),
                            time: '',
                            overrideSameDay: false
                          });
                        }}
                        className="px-3.5 py-1.5 rounded-xl bg-[#005af5] text-white text-xs font-black flex items-center gap-1.5"
                      >
                        <UserCheck className="w-3.5 h-3.5" /> Assign to Specialist
                      </button>
                      <button
                        type="button"
                        onClick={() => openClinicalSession(reg.id, activeHodDept.id)}
                        className="px-3.5 py-1.5 rounded-xl bg-white border border-slate-200 text-slate-700 text-xs font-bold"
                      >
                        Open Direct
                      </button>
                    </div>
                  </div>
                ))}
              </div>
            </div>
          )}

          {subTab === 'requests' && (
            <div className="bg-white/95 border border-slate-200 rounded-2xl p-5 shadow-sm space-y-3">
              <div className="flex items-center justify-between">
                <h3 className="text-sm font-black text-slate-900">Incoming Appointment Requests &amp; Stopped Queue</h3>
                <span className="text-xs font-bold text-rose-600">{rescheduleQueue.length} in Reschedule Queue</span>
              </div>
              {requests.length === 0 ? (
                <p className="text-xs text-slate-400 py-6 text-center">No pending incoming appointment requests.</p>
              ) : (
                requests.map((req) => (
                  <div key={req.id} className="p-3 rounded-xl border border-slate-200 flex items-center justify-between text-xs">
                    <div>
                      <p className="font-black">{req.athlete_name || `Registration #${req.registration_id}`}</p>
                      <p className="text-slate-500">{req.requested_date} · {req.slot_start_time} · Status: {req.status}</p>
                    </div>
                    <button
                      type="button"
                      onClick={() => {
                        const reg = registrations.find((r) => r.id === req.registration_id) || registrations[0];
                        if (reg) {
                          setAssignTarget({ mode: 'request', registration: reg, request: req });
                          setAssignForm({
                            staff_id: req.assigned_staff_id || currentStaff.id,
                            date: req.requested_date,
                            time: req.slot_start_time,
                            overrideSameDay: false
                          });
                        }
                      }}
                      className="px-3 py-1.5 rounded-lg bg-emerald-600 text-white font-bold"
                    >
                      Approve &amp; Assign
                    </button>
                  </div>
                ))
              )}
            </div>
          )}
        </>
      ) : (
        /* COUNSELLOR ROLE PANEL */
        <div className="bg-white/95 border border-slate-200 rounded-2xl p-5 shadow-sm space-y-4">
          <div>
            <h3 className="text-sm font-black text-slate-900">Intake Counselling &amp; Department Referral Queue</h3>
            <p className="text-xs text-slate-500">Record counselling notes and route athletes to specialized departments (Physio / S&amp;C / Biomech / Psych / Nutrition).</p>
          </div>
          <div className="space-y-2.5">
            {registrations.map((reg) => (
              <div key={reg.id} className="p-4 rounded-xl border border-slate-200 bg-slate-50/70 flex flex-wrap items-center justify-between gap-3">
                <div>
                  <div className="flex items-center gap-2">
                    <span className="text-sm font-black text-slate-900">{reg.full_name}</span>
                    <span className={`px-2 py-0.5 rounded-full text-[10px] font-black uppercase ${
                      reg.counselling_completed ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700'
                    }`}>
                      {reg.counselling_completed ? 'Counselling Completed' : 'Pending Counselling'}
                    </span>
                  </div>
                  <p className="text-xs text-slate-500 mt-0.5">{reg.sport_type} · {reg.counselling_notes || reg.visit_purpose}</p>
                </div>
                <button
                  type="button"
                  onClick={() => {
                    setCounsellingTarget(reg);
                    setCounsellingForm({
                      note_date: new Date().toISOString().slice(0, 10),
                      refer_to_department_id: String(reg.referred_to_department_id || ''),
                      note_text: reg.counselling_notes || '',
                      mark_completed: Boolean(reg.counselling_completed)
                    });
                  }}
                  className="px-4 py-2 rounded-xl bg-violet-600 hover:bg-violet-700 text-white text-xs font-black"
                >
                  Open Counselling Form
                </button>
              </div>
            ))}
          </div>
        </div>
      )}

      {/* HOD Assign Slot Picker Modal (41-min cutoff + override) */}
      {assignTarget && (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm">
          <form onSubmit={handleConfirmHodAssign} className="bg-white rounded-2xl max-w-lg w-full p-6 space-y-4 shadow-2xl text-xs">
            <div className="flex items-center justify-between border-b pb-2">
              <h4 className="font-black text-slate-900 text-sm">
                Assign {assignTarget.registration.full_name} to Specialist Slot
              </h4>
              <button type="button" onClick={() => setAssignTarget(null)}><X className="w-4 h-4 text-slate-400" /></button>
            </div>
            <div className="grid grid-cols-2 gap-3">
              <div>
                <label className="block text-[10px] font-bold uppercase text-slate-400 mb-1">
                  Specialist ({eligibleSpecialistsForAssign.length} In-Office)
                </label>
                <select
                  value={assignForm.staff_id}
                  onChange={(e) => setAssignForm({ ...assignForm, staff_id: Number(e.target.value) })}
                  className="w-full px-3 py-2 rounded-xl border border-slate-200 font-bold"
                  disabled={eligibleSpecialistsForAssign.length === 0}
                >
                  {eligibleSpecialistsForAssign.length === 0 ? (
                    <option value={0}>— No In-Office Specialists in Department —</option>
                  ) : (
                    eligibleSpecialistsForAssign.map((s) => (
                      <option key={s.id} value={s.id}>
                        {s.full_name} {isAssignDateToday && !assignForm.overrideSameDay ? '[🟢 In Office]' : ''}
                      </option>
                    ))
                  )}
                </select>
              </div>
              <div>
                <label className="block text-[10px] font-bold uppercase text-slate-400 mb-1">Appointment Date</label>
                <input
                  type="date"
                  value={assignForm.date}
                  onChange={(e) => setAssignForm({ ...assignForm, date: e.target.value, time: '' })}
                  className="w-full px-3 py-2 rounded-xl border border-slate-200 font-bold"
                />
              </div>
            </div>

            <label className="flex items-center gap-2 text-xs font-semibold text-amber-800 bg-amber-50 px-3 py-2 rounded-xl border border-amber-200">
              <input
                type="checkbox"
                checked={assignForm.overrideSameDay}
                onChange={(e) => setAssignForm({ ...assignForm, overrideSameDay: e.target.checked })}
              />
              HOD Override: Unlock closed / &lt;41-min same-day cutoff slots
            </label>

            <div>
              <label className="block text-[10px] font-bold uppercase text-slate-400 mb-1.5">
                Available Slots ({activeHodDept?.name} buffer rules applied)
              </label>
              {assignModalSlots.dateBlockedReason ? (
                <p className="p-3 rounded-xl bg-rose-50 text-rose-700 font-bold">{assignModalSlots.dateBlockedReason}</p>
              ) : (
                <div className="flex flex-wrap gap-1.5 max-h-44 overflow-y-auto p-1">
                  {assignModalSlots.slots.map((sl) => (
                    <button
                      key={sl.time24}
                      type="button"
                      disabled={!sl.available}
                      title={sl.blockedReason || 'Available'}
                      onClick={() => setAssignForm({ ...assignForm, time: sl.label })}
                      className={`px-2.5 py-1.5 rounded-lg border font-bold text-[11px] transition ${
                        assignForm.time === sl.label
                          ? 'bg-[#005af5] text-white border-[#005af5]'
                          : sl.available
                          ? 'bg-white text-slate-700 border-slate-200 hover:border-blue-400'
                          : 'bg-slate-100 text-slate-300 border-slate-100 line-through cursor-not-allowed'
                      }`}
                    >
                      {sl.label}
                    </button>
                  ))}
                </div>
              )}
            </div>

            <div className="flex justify-end gap-2 pt-2 border-t">
              <button type="button" onClick={() => setAssignTarget(null)} className="px-4 py-2 rounded-xl border font-bold">Cancel</button>
              <button type="submit" disabled={!assignForm.time || eligibleSpecialistsForAssign.length === 0} className="px-5 py-2 rounded-xl bg-[#005af5] text-white font-black disabled:opacity-50">
                Confirm Allocation
              </button>
            </div>
          </form>
        </div>
      )}

      {/* Counselling Form Modal */}
      {counsellingTarget && (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm">
          <form onSubmit={handleSaveCounselling} className="bg-white rounded-2xl max-w-md w-full p-6 space-y-3 shadow-2xl text-xs">
            <div className="flex items-center justify-between border-b pb-2">
              <h4 className="font-black text-slate-900 text-sm">Counselling Form — {counsellingTarget.full_name}</h4>
              <button type="button" onClick={() => setCounsellingTarget(null)}><X className="w-4 h-4 text-slate-400" /></button>
            </div>
            <div>
              <label className="block text-[10px] font-bold uppercase text-slate-400 mb-1">Note Date</label>
              <input type="date" value={counsellingForm.note_date} onChange={(e) => setCounsellingForm({ ...counsellingForm, note_date: e.target.value })} className="w-full px-3 py-2 rounded-xl border border-slate-200" />
            </div>
            <div>
              <label className="block text-[10px] font-bold uppercase text-slate-400 mb-1">Refer to Department</label>
              <select value={counsellingForm.refer_to_department_id} onChange={(e) => setCounsellingForm({ ...counsellingForm, refer_to_department_id: e.target.value })} className="w-full px-3 py-2 rounded-xl border border-slate-200">
                <option value="">— Keep in current department —</option>
                {departments.map((d) => (
                  <option key={d.id} value={d.id}>{d.name}</option>
                ))}
              </select>
            </div>
            <div>
              <label className="block text-[10px] font-bold uppercase text-slate-400 mb-1">Clinical Counselling Note</label>
              <textarea required rows={3} value={counsellingForm.note_text} onChange={(e) => setCounsellingForm({ ...counsellingForm, note_text: e.target.value })} className="w-full px-3 py-2 rounded-xl border border-slate-200" />
            </div>
            <label className="flex items-center gap-2 font-bold text-slate-700">
              <input type="checkbox" checked={counsellingForm.mark_completed} onChange={(e) => setCounsellingForm({ ...counsellingForm, mark_completed: e.target.checked })} />
              Mark Counselling Session as Completed
            </label>
            <div className="flex justify-end gap-2 pt-2">
              <button type="button" onClick={() => setCounsellingTarget(null)} className="px-4 py-2 rounded-xl border font-bold">Cancel</button>
              <button type="submit" className="px-5 py-2 rounded-xl bg-violet-600 text-white font-black">Save Counselling</button>
            </div>
          </form>
        </div>
      )}

      {/* Upcoming & Reschedule Modal */}
      {showUpcomingModal && (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm">
          <div className="bg-white rounded-2xl max-w-lg w-full p-6 space-y-3 shadow-2xl text-xs">
            <div className="flex items-center justify-between border-b pb-2">
              <h4 className="font-black text-slate-900 text-sm">Upcoming Sessions &amp; Front Desk Reschedule Queue</h4>
              <button type="button" onClick={() => setShowUpcomingModal(false)}><X className="w-4 h-4 text-slate-400" /></button>
            </div>
            <div className="space-y-2 max-h-72 overflow-y-auto">
              {rescheduleQueue.map((rq) => (
                <div key={rq.id} className="p-2.5 rounded-xl bg-amber-50 border border-amber-200 flex justify-between">
                  <span className="font-bold text-amber-900">{rq.athlete_name || `Reg #${rq.registration_id}`} — Stopped ({rq.original_appointment_date} {rq.original_appointment_time})</span>
                  <span className="text-[10px] font-black uppercase text-amber-700">{rq.status}</span>
                </div>
              ))}
              {upcomingAndPast.map((s) => (
                <div key={s.id} className="p-2.5 rounded-xl bg-slate-50 border border-slate-200 flex justify-between">
                  <span className="font-bold">{s.athlete_name} ({s.department_name})</span>
                  <span className="text-slate-500">{s.scheduled_date} {s.scheduled_time}</span>
                </div>
              ))}
            </div>
          </div>
        </div>
      )}
    </div>
  );
};

