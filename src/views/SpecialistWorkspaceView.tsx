import React, { useEffect, useMemo, useRef, useState } from 'react';
import {
  Activity,
  AlertTriangle,
  Building2,
  Calendar,
  CheckCircle2,
  Clock,
  FileText,
  GraduationCap,
  HeartHandshake,
  Lock,
  Play,
  Plus,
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
  loadAthleteProgrammes
} from '../lib/departmentManagement';
import { resolveModuleDepartment, sessionReportAction } from '../lib/reportOwnership';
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
  SessionActionWindow,
  SCHEDULING_CONSTANTS,
  buildSessionExtension,
  canStopSession,
  generateAvailableSlots,
  getSessionActionWindow,
  isOnlineSession,
  sessionStatus,
  sessionStatusLabel,
  modifySessionExtension,
  extensionRoom,
  resolveMeetingHostUrl,
  validateSlotBooking
} from '../lib/schedulingRules';
import { apiGetTableResult, apiInsertRecord } from '../lib/db';
import { cacheRecords } from '../lib/recordSync';
import { openPatientRecord } from '../lib/patientAccess';
import { hydrateSessionAllocations } from '../lib/sessionHydration';
import {
  DEMO_DEPARTMENTS,
  isClinicalSpecialistRole,
  isSupabaseConfigured,
  supabase
} from '../lib/supabase';
import { findOwnStaff, hodDepartmentIds, ownReportKinds, ownSessions } from '../lib/specialistScope';
import { staffWorksInDepartment } from '../lib/staffDepartments';
import { useSpecialistStaff } from '../lib/useSpecialistStaff';
import { useClosedDays } from '../lib/useClosedDays';
import { useAuth } from '../context/AuthContext';
import { PhysioClinicalModule } from '../components/clinical/PhysioClinicalModule';
import { SncClinicalModule } from '../components/clinical/SncClinicalModule';
import { RecordTopBar } from '../components/clinical/RecordTopBar';
import { BiomechClinicalModule } from '../components/clinical/BiomechClinicalModule';
import { PsychologyClinicalModule } from '../components/clinical/PsychologyClinicalModule';
import { NutritionClinicalModule } from '../components/clinical/NutritionClinicalModule';

/** Selected department of a specialist who has none; matches no session or registration. */
const NO_DEPARTMENT = -1;

interface SpecialistWorkspaceViewProps {
  onNavigate?: (tab: string) => void;
}

export const SpecialistWorkspaceView: React.FC<SpecialistWorkspaceViewProps> = ({ onNavigate }) => {
  const { user, departmentsList } = useAuth();
  const departments: Department[] = departmentsList?.length ? departmentsList : DEMO_DEPARTMENTS;

  const [roleMode, setRoleMode] = useState<'Specialist' | 'Counsellor'>('Specialist');
  const [subTab, setSubTab] = useState<'clients' | 'reports' | 'dept_queue' | 'requests'>('clients');

  // Staff / HOD context
  const { staffList, staffRows: staffDirectory, mappings, loaded: staffLoaded } = useSpecialistStaff();
  const [activeHodDeptId, setActiveHodDeptId] = useState<number>(departments[0]?.id || 1);

  // Core data
  const [registrations, setRegistrations] = useState<ExtendedRegistration[]>([]);
  const [rawSessions, setSessions] = useState<SessionAllocation[]>([]);
  // staffDirectory holds every staff row, inactive ones too, so past sessions keep their specialist's name.
  // The table stores ids only: names drive the session length, buffer and which clinical module opens
  const sessions = useMemo<SessionAllocation[]>(
    () => hydrateSessionAllocations(rawSessions, { registrations, staff: staffDirectory, departments }),
    [rawSessions, registrations, staffDirectory, departments]
  );
  const [requests, setRequests] = useState<AppointmentRequestRecord[]>([]);
  const [extensions, setExtensions] = useState<SessionExtensionRecord[]>([]);
  const [rescheduleQueue, setRescheduleQueue] = useState<RescheduleQueueRecord[]>([]);
  const [leaves, setLeaves] = useState<LeaveRequest[]>([]);
  const [holidays, setHolidays] = useState<StaffHoliday[]>([]);
  const { openDates } = useClosedDays();
  const [attendance, setAttendance] = useState<StaffAttendanceRecord[]>([]);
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
  const [nowMs, setNowMs] = useState<number>(() => Date.now());

  // Extend session modal with customizable 1-30m, one-time policy & mandatory reason
  const [extendTarget, setExtendTarget] = useState<SessionAllocation | null>(null);
  const [extendMinutes, setExtendMinutes] = useState<number>(15);
  const [extendReason, setExtendReason] = useState('');
  const [extendError, setExtendError] = useState<string | null>(null);
  const [extendSubmitting, setExtendSubmitting] = useState(false);
  const [extendedDetailTarget, setExtendedDetailTarget] = useState<{
    session: SessionAllocation;
    actionWin: SessionActionWindow;
  } | null>(null);
  const [modifyMinutes, setModifyMinutes] = useState<number>(15);
  const [modifyReason, setModifyReason] = useState('');
  const [modifyError, setModifyError] = useState<string | null>(null);
  const [modifySubmitting, setModifySubmitting] = useState(false);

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
    overrideSameDay: false,
    appointment_type: 'In-Person' as 'In-Person' | 'Online',
    meeting_platform: 'Google Meet',
    meeting_link: ''
  });
  // Resolve the signed-in user's own specialist record; never someone else's
  const ownStaff = useMemo(() => findOwnStaff(staffList, user), [staffList, user]);
  const currentStaff = useMemo<SpecialistStaff>(() => {
    return (
      ownStaff || {
        id: Number(user?.id) || 0,
        staff_id: `USR-${user?.id || '0'}`,
        full_name: user?.full_name || 'Attending Specialist',
        email: user?.email || '',
        phone: '',
        designation: user?.role || 'Specialist / HOD',
        primary_department_id: 0,
        department_name: '',
        mapped_department_ids: [],
        is_active: true
      }
    );
  }, [ownStaff, user]);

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

  // A report the database refused was not saved: say so instead of leaving "saved" on screen
  useEffect(() => {
    const onRefused = () =>
      notify('Your last change was NOT saved: this patient is not booked with you in that department.', 'warning');
    window.addEventListener('sixs-record-refused', onRefused);
    return () => window.removeEventListener('sixs-record-refused', onRefused);
  }, []);

  // Load workspace data
  useEffect(() => {
    let mounted = true;
    const loadWorkspace = async () => {
      let loadedRegs: ExtendedRegistration[] = [];
      let loadedSessions: SessionAllocation[] = [];
      let loadedLeaves: LeaveRequest[] = [];
      let loadedHolidays: StaffHoliday[] = [];
      let loadedAtt: StaffAttendanceRecord[] = [];

      if (isSupabaseConfigured) {
        try {
          const [rRes, saRes, lRes, hRes, aRes] = await Promise.all([
            supabase.from('registrations').select('*').order('created_at', { ascending: false }),
            supabase.from('session_allocations').select('*').order('scheduled_date', { ascending: true }),
            supabase.from('leave_requests').select('*'),
            supabase.from('staff_holidays').select('*'),
            supabase.from('staff_attendance').select('*')
          ]);
          if (rRes.error || saRes.error) notify('Your sessions could not be loaded. Refresh to try again.', 'warning');
          if (Array.isArray(rRes.data)) loadedRegs = rRes.data as any;
          if (Array.isArray(saRes.data)) {
            loadedSessions = saRes.data as any;
          }
          if (Array.isArray(lRes.data)) loadedLeaves = lRes.data as any;
          if (Array.isArray(hRes.data)) loadedHolidays = hRes.data as any;
          if (Array.isArray(aRes.data)) loadedAtt = aRes.data as any;
        } catch {
          // Graceful fallback
        }
      }

      if (!mounted) return;
      setRegistrations(loadedRegs);
      setSessions(loadedSessions);
      setLeaves(loadedLeaves);
      setHolidays(loadedHolidays);
      setAttendance(loadedAtt);
      setRequests(readLocalRecords<AppointmentRequestRecord>(STORAGE_KEYS.APPT_REQUESTS, []));
      const localExts = readLocalRecords<SessionExtensionRecord>(STORAGE_KEYS.SESSION_EXTENSIONS, []);
      try {
        const extRes = await apiGetTableResult<any>('session_extensions', { orderBy: 'id', ascending: false });
        if (mounted && extRes.success && Array.isArray(extRes.data)) {
          const formattedDbExts: SessionExtensionRecord[] = extRes.data.map((row: any) => {
            const payload = row.record_payload && typeof row.record_payload === 'object' ? row.record_payload : {};
            const toWallLocal = (v: any, fallback: string) => {
              if (fallback) return fallback;
              if (!v) return '';
              const d = new Date(v);
              if (Number.isNaN(d.getTime())) return String(v).slice(0, 19);
              const pad = (n: number) => String(n).padStart(2, '0');
              return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}:00`;
            };
            return {
              // The record's client_key: saves and the synced cache identify it by this, not by the row id
              id: Number(row.client_key || payload.id || row.id),
              registration_id: Number(payload.registration_id ?? row.registration_id ?? 0),
              staff_id: Number(payload.staff_id ?? row.staff_id ?? 0),
              original_start: toWallLocal(row.original_start, payload.original_start || ''),
              original_end: toWallLocal(row.original_end, payload.original_end || ''),
              extended_start: toWallLocal(row.extended_start, payload.extended_start || ''),
              extended_end: toWallLocal(row.extended_end, payload.extended_end || ''),
              department_name: payload.department_name || row.department_name || '',
              extension_status: payload.extension_status || row.extension_status || 'pending',
              extension_reason: row.extension_reason || payload.extension_reason || undefined,
              athlete_response_reason: row.athlete_response_reason || payload.athlete_response_reason || undefined,
              active_block: row.active_block !== undefined ? Boolean(row.active_block) : payload.active_block !== false,
              created_at: row.created_at || payload.created_at,
            };
          });
          const seen = new Set(formattedDbExts.map((e) => String(e.id)));
          const mergedExts = [...formattedDbExts, ...localExts.filter((e) => !seen.has(String(e.id)))];
          setExtensions(mergedExts);
          cacheRecords(STORAGE_KEYS.SESSION_EXTENSIONS, mergedExts);
        } else {
          setExtensions(localExts);
        }
      } catch {
        setExtensions(localExts);
      }
      setRescheduleQueue(readLocalRecords<RescheduleQueueRecord>(STORAGE_KEYS.RESCHEDULE_QUEUE, []));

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
    const ticker = setInterval(() => setNowMs(Date.now()), 10000);
    return () => clearInterval(ticker);
  }, []);

  useEffect(() => {
    if (!runningSessionId) return;
    const timer = setInterval(() => setElapsedSeconds((s) => s + 1), 1000);
    return () => clearInterval(timer);
  }, [runningSessionId]);

  const todayStr = new Date().toISOString().slice(0, 10);

  const specialistActiveDepts = useMemo(() => {
    // Managers opening this page are not specialists themselves, so they can look at every department
    if (!ownStaff && !isClinicalSpecialistRole(user?.role)) return departments;
    return departments.filter((d) => staffWorksInDepartment(currentStaff, d.id));
  }, [ownStaff, currentStaff, departments, user]);

  // Open on the specialist's primary department, and leave a department they no longer work in
  const openedForStaffRef = useRef<number | null>(null);
  useEffect(() => {
    if (!staffLoaded) return;
    const isValid = specialistActiveDepts.some((d) => Number(d.id) === activeHodDeptId);
    if (openedForStaffRef.current === currentStaff.id && isValid) return;
    const start =
      specialistActiveDepts.find((d) => Number(d.id) === Number(currentStaff.primary_department_id)) ||
      specialistActiveDepts[0];
    openedForStaffRef.current = currentStaff.id;
    setActiveHodDeptId(start ? Number(start.id) : NO_DEPARTMENT);
  }, [staffLoaded, specialistActiveDepts, currentStaff, activeHodDeptId]);

  // Every list below shows only appointments booked with this specialist. A HOD also gets their own department's queue.
  const mySessions = useMemo(() => ownSessions(sessions, currentStaff.id), [sessions, currentStaff]);
  const myClientCount = useMemo(() => new Set(mySessions.map((s) => s.registration_id)).size, [mySessions]);
  const hodDeptIds = useMemo(() => hodDepartmentIds(mappings, currentStaff.id), [mappings, currentStaff]);
  const isHodOfActiveDept = hodDeptIds.includes(Number(activeHodDeptId));
  const visibleSubTab = subTab === 'dept_queue' && !isHodOfActiveDept ? 'clients' : subTab;
  const myRequests = useMemo(
    () =>
      requests.filter(
        (r) =>
          (currentStaff.id > 0 && Number(r.assigned_staff_id) === Number(currentStaff.id)) ||
          hodDeptIds.includes(Number(r.department_id))
      ),
    [requests, currentStaff, hodDeptIds]
  );
  const myRescheduleQueue = useMemo(
    () => rescheduleQueue.filter((r) => Number(r.flagged_by_staff_id) === Number(currentStaff.id)),
    [rescheduleQueue, currentStaff]
  );
  const myCounsellingClients = useMemo(
    () =>
      registrations.filter((r) => currentStaff.id > 0 && Number(r.counsellor_staff_id) === Number(currentStaff.id)),
    [registrations, currentStaff]
  );

  const reassignmentAlertSessions = useMemo(() => {
    return sessions.filter(
      (s) =>
        s.status === 'reassignment_required' &&
        (Number(s.staff_id) === Number(currentStaff.id) ||
          Number(s.reassigned_from_staff_id) === Number(currentStaff.id) ||
          hodDeptIds.includes(Number(s.department_id)))
    );
  }, [sessions, currentStaff, hodDeptIds]);

  const todaysQueue = useMemo(
    () =>
      mySessions.filter(
        (s) =>
          s.scheduled_date === todayStr &&
          s.status !== 'cancelled' &&
          // Stays while an extension is running
          !getSessionActionWindow(s, extensions, mySessions, new Date(nowMs)).ended
      ),
    [mySessions, todayStr, extensions, nowMs]
  );

  const upcomingAndPast = useMemo(
    () => mySessions.filter((s) => !todaysQueue.includes(s)),
    [mySessions, todaysQueue]
  );

  const sessionsOverCount = useMemo(
    () => upcomingAndPast.filter((s) => sessionStatus(s) === 'over').length,
    [upcomingAndPast]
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
    const readMine = (storageKey: string) =>
      readLocalRecords<any>(storageKey, []).filter(
        (r) => currentStaff.id > 0 && Number(r.specialist_id) === Number(currentStaff.id)
      );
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

    readMine(STORAGE_KEYS.PHYSIO_REPORTS).forEach((r) =>
      items.push({
        id: r.id,
        kind: 'physio',
        athleteId: r.athlete_id,
        athleteName: nameFor(r.athlete_id),
        title: `Phase ${r.phase_step || 1} — ${r.provisional_diagnosis || 'Physio SOAP'}`,
        date: r.report_date || r.created_at || ''
      })
    );
    readMine(STORAGE_KEYS.SNC_REPORTS).forEach((r) =>
      items.push({
        id: r.id,
        kind: 'snc',
        athleteId: r.athlete_id,
        athleteName: nameFor(r.athlete_id),
        title: `${r.training_type || 'S&C'} (Load ${r.session_load || 0})`,
        date: r.session_date || r.created_at || ''
      })
    );
    readMine(STORAGE_KEYS.BIOMECH_CASES).forEach((c) =>
      items.push({
        id: c.id,
        kind: 'biomech',
        athleteId: c.athlete_id,
        athleteName: c.athlete_name || nameFor(c.athlete_id),
        title: `${c.test_type || 'Biomech Case'} (${c.status})`,
        date: c.test_date || c.created_at || ''
      })
    );
    readMine(STORAGE_KEYS.PSYCH_REPORTS).forEach((p) =>
      items.push({
        id: p.id,
        kind: 'psych',
        athleteId: p.athlete_id,
        athleteName: nameFor(p.athlete_id),
        title: `Psychology (${p.report_payload?.assessment_phase || 'Session Report'})`,
        date: p.report_payload?.report_date || p.created_at || ''
      })
    );
    readMine(STORAGE_KEYS.NUTRITION_REPORTS).forEach((n) =>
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
  }, [registrations, activeClinicalContext, currentStaff]);

  // Reports are re-read when a clinical page is closed, so the buttons below follow what was just saved
  const reportStores = useMemo<Partial<Record<DepartmentKind, any[]>>>(
    () => ({
      physio: readLocalRecords<any>(STORAGE_KEYS.PHYSIO_REPORTS, []),
      snc: readLocalRecords<any>(STORAGE_KEYS.SNC_REPORTS, []),
      biomech: readLocalRecords<any>(STORAGE_KEYS.BIOMECH_CASES, []),
      psych: readLocalRecords<any>(STORAGE_KEYS.PSYCH_REPORTS, []),
      nutrition: readLocalRecords<any>(STORAGE_KEYS.NUTRITION_REPORTS, [])
    }),
    [activeClinicalContext, rawSessions]
  );
  const reportActionFor = (sess: SessionAllocation) => {
    const resolved = resolveDepartmentKindFromName(sess.department_name);
    const kind: DepartmentKind = resolved === 'other' ? 'physio' : resolved;
    return { kind, ...sessionReportAction(reportStores[kind] || [], sess.id, currentStaff.id, kind) };
  };

  // Open Patient in matching Department Module
  const openClinicalSession = async (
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
    const access = await openPatientRecord(athleteId, kind);
    if (!access.allowed) {
      notify(access.message, 'warning');
      return;
    }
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

  const extendMax = extendTarget ? extensionRoom(extendTarget, sessions).maxMinutes : 0;
  const modifyMax = extendedDetailTarget ? extensionRoom(extendedDetailTarget.session, sessions).maxMinutes : 0;

  // Open extend modal (one-time only, allowed in last 15 mins; validates next booking overlap & collects customizable 1-30m + reason)
  const handleOpenExtendModal = (sess: SessionAllocation) => {
    const defaultMins = Math.max(1, Math.min(15, extensionRoom(sess, sessions).maxMinutes));
    const preview = buildSessionExtension(sess, defaultMins, extensions, sessions, new Date(), '', {
      singleExtensionOnly: true,
      maxMinutes: SCHEDULING_CONSTANTS.MAX_EXTENSION_MINUTES,
    });
    if ('reason' in preview) {
      notify(preview.reason, 'warning');
      return;
    }
    setExtendMinutes(defaultMins);
    setExtendReason('');
    setExtendError(null);
    setExtendTarget(sess);
  };

  // Confirm one-time extend session (1-30 mins + mandatory reason) & persist to Supabase session_extensions table
  const handleConfirmExtendSession = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!extendTarget) return;
    const trimmedReason = extendReason.trim();
    if (!trimmedReason) {
      setExtendError('Please provide a clinical/session reason for extending.');
      return;
    }
    if (!Number.isFinite(extendMinutes) || extendMinutes < 1 || extendMinutes > SCHEDULING_CONSTANTS.MAX_EXTENSION_MINUTES) {
      setExtendError(`Extension duration must be between 1 and ${SCHEDULING_CONSTANTS.MAX_EXTENSION_MINUTES} minutes.`);
      return;
    }

    const built = buildSessionExtension(extendTarget, extendMinutes, extensions, sessions, new Date(), trimmedReason, {
      singleExtensionOnly: true,
      maxMinutes: SCHEDULING_CONSTANTS.MAX_EXTENSION_MINUTES,
    });
    if ('reason' in built) {
      setExtendError(built.reason);
      return;
    }

    setExtendSubmitting(true);
    setExtendError(null);
    const newExt = built.record;

    const dbPayload: Record<string, any> = {
      client_key: String(newExt.id),
      registration_id: newExt.registration_id > 0 ? newExt.registration_id : null,
      staff_id: newExt.staff_id > 0 ? newExt.staff_id : null,
      original_start: `${newExt.original_start}+05:30`,
      original_end: `${newExt.original_end}+05:30`,
      extended_start: `${newExt.extended_start}+05:30`,
      extended_end: `${newExt.extended_end}+05:30`,
      department_name: newExt.department_name || null,
      extension_status: 'pending',
      extension_reason: trimmedReason,
      active_block: true,
      record_payload: newExt,
    };

    const dbRes = await apiInsertRecord<any>('session_extensions', dbPayload);
    if (!dbRes.success && isSupabaseConfigured) {
      setExtendSubmitting(false);
      setExtendError(dbRes.error || 'Could not save session extension to database. Please try again.');
      return;
    }

    // It keeps its client_key as id: uploading it again under the row id used to create a second extension
    const nextExts = [newExt, ...extensions];
    setExtensions(nextExts);
    cacheRecords(STORAGE_KEYS.SESSION_EXTENSIONS, nextExts);
    setExtendSubmitting(false);
    setExtendTarget(null);
    setExtendReason('');
    notify(
      `Session extended once by +${extendMinutes} mins and saved to database (Reason: "${trimmedReason}").`,
      'success'
    );
  };

  // Open existing extension details / modification modal (1-30 mins + reason)
  const handleOpenModifyExtension = (sess: SessionAllocation, actionWin: SessionActionWindow) => {
    const curMins =
      actionWin.totalExtendedMinutes > 0
        ? Math.min(SCHEDULING_CONSTANTS.MAX_EXTENSION_MINUTES, actionWin.totalExtendedMinutes)
        : 15;
    setModifyMinutes(curMins);
    setModifyReason(actionWin.activeExtension?.extension_reason || '');
    setModifyError(null);
    setExtendedDetailTarget({ session: sess, actionWin });
  };

  // Save modified 1-time extension (updates existing row & deactivates extra legacy rows if any)
  const handleSaveModifiedExtension = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!extendedDetailTarget) return;
    const { session, actionWin } = extendedDetailTarget;
    const primaryExt = actionWin.matchedExtensions[0] || actionWin.activeExtension;
    if (!primaryExt) return;

    const modified = modifySessionExtension(session, primaryExt, modifyMinutes, sessions, modifyReason);
    if ('reason' in modified) {
      setModifyError(modified.reason);
      return;
    }

    setModifySubmitting(true);
    setModifyError(null);
    const updatedExt = modified.record;
    const extraIds = actionWin.matchedExtensions
      .filter((m) => String(m.id) !== String(primaryExt.id))
      .map((m) => m.id);

    if (isSupabaseConfigured) {
      let failure: string | null = null;
      try {
        // .select() returns the changed rows: a refused update changes none and reports no error
        const { data, error } = await supabase
          .from('session_extensions')
          .update({
            original_end: `${updatedExt.original_end}+05:30`,
            extended_start: `${updatedExt.extended_start}+05:30`,
            extended_end: `${updatedExt.extended_end}+05:30`,
            extension_reason: updatedExt.extension_reason,
            active_block: true,
            record_payload: updatedExt,
          })
          .eq('client_key', String(primaryExt.id))
          .eq('active_block', true) // not one the patient has declined meanwhile
          .select('id');
        if (error) failure = error.message;
        else if (!data?.length) failure = 'the patient may have declined this extension. Refresh the page';

        if (!failure && extraIds.length > 0) {
          const extra = await supabase
            .from('session_extensions')
            .update({ active_block: false })
            .in('client_key', extraIds.map(String));
          if (extra.error) failure = extra.error.message;
        }
      } catch {
        failure = 'the server could not be reached. Check your internet and try again';
      }
      if (failure) {
        setModifySubmitting(false);
        setModifyError(`The change was not saved: ${failure}.`);
        return;
      }
    }

    const extraSet = new Set(extraIds.map(String));
    const nextExts = extensions
      .filter((item) => !extraSet.has(String(item.id)))
      .map((item) => (String(item.id) === String(primaryExt.id) ? updatedExt : item));

    setExtensions(nextExts);
    cacheRecords(STORAGE_KEYS.SESSION_EXTENSIONS, nextExts);
    setModifySubmitting(false);
    setExtendedDetailTarget(null);
    notify(
      `Extension updated to +${modifyMinutes} mins (Reason: "${updatedExt.extension_reason}").`,
      'success'
    );
  };

  const isAssignDateToday = useMemo(() => {
    return assignForm.date === new Date().toISOString().split('T')[0];
  }, [assignForm.date]);

  // Legacy PHP Allotment Rule:
  // For same-day: ONLY specialists mapped to activeHodDeptId who are marked 'in_office' (unless override is checked)
  // For future dates: specialists mapped to activeHodDeptId, excluding those on approved leave
  const eligibleSpecialistsForAssign = useMemo(() => {
    const deptId = activeHodDeptId;
    const deptStaff = staffList.filter((s) => staffWorksInDepartment(s, deptId));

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
      openDates,
      leaves,
      attendance,
      overrideSameDayCutoff: assignForm.overrideSameDay,
      requireActiveAttendance: false
    });
  }, [assignTarget, assignForm, activeHodDept, sessions, extensions, holidays, openDates, leaves, attendance]);

  const handleConfirmHodAssign = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!assignTarget || !assignForm.time) return;
    const assignedStaff = eligibleSpecialistsForAssign.find((s) => s.id === Number(assignForm.staff_id));
    if (!assignedStaff) {
      notify(`Choose a specialist who works in ${activeHodDept?.name || 'this department'} and is available on this date.`, 'warning');
      return;
    }

    const validation = validateSlotBooking(
      {
        dateStr: assignForm.date,
        staffId: assignForm.staff_id,
        departmentName: activeHodDept?.name || 'Physiotherapy',
        sessions,
        extensions,
        holidays,
        openDates,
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

    const isOnline = assignForm.appointment_type === 'Online';
    const resolvedLink = isOnline
      ? assignForm.meeting_link.trim() || 'https://meet.google.com/sixs-telehealth'
      : undefined;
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
      appointment_type: assignForm.appointment_type,
      meeting_platform: isOnline ? assignForm.meeting_platform : undefined,
      meeting_link: resolvedLink,
      status: 'scheduled'
    };

    if (isSupabaseConfigured) {
      const { data: saved, error } = await supabase
        .from('session_allocations')
        .insert([
          {
            registration_id: newSession.registration_id,
            staff_id: newSession.staff_id,
            department_id: newSession.department_id,
            scheduled_date: newSession.scheduled_date,
            scheduled_time: newSession.scheduled_time,
            session_type: newSession.session_type,
            appointment_type: newSession.appointment_type,
            meeting_platform: isOnline ? assignForm.meeting_platform : 'Google Meet',
            meeting_link: resolvedLink || null,
            status: 'scheduled'
          }
        ])
        .select('id')
        .single();
      if (error) {
        notify(`The appointment was not saved: ${error.message}`, 'warning');
        return;
      }
      newSession.id = Number(saved.id);
    }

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
    const { departmentId: moduleDepartmentId, matchesSession } = resolveModuleDepartment(
      departments,
      activeClinicalContext.departmentId,
      activeClinicalContext.kind
    );
    const isReplacement = accessGrants.some(
      (g) =>
        g.is_active &&
        Number(g.athlete_id) === Number(activeClinicalContext.athlete.id) &&
        Number(g.department_id) === Number(moduleDepartmentId) &&
        Number(g.granted_to_specialist_id) === Number(currentStaff.id)
    );

    // Only the departments this specialist has seen this patient for, plus the one just opened
    const switchableKinds = [
      ...new Set([
        activeClinicalContext.kind,
        ...ownReportKinds(sessions, currentStaff.id, activeClinicalContext.athlete.id)
      ])
    ];

    const modProps = {
      athlete: activeClinicalContext.athlete,
      specialistId: currentStaff.id,
      specialistName: currentStaff.full_name,
      departmentId: moduleDepartmentId,
      sessionAllocationId: matchesSession ? activeClinicalContext.sessionAllocationId : null,
      initialReportId: matchesSession ? activeClinicalContext.initialReportId : null,
      onNotify: notify,
    };

    return (
      <div className="space-y-4">
        {toast && (
          <div className="fixed bottom-5 right-5 z-50 px-4 py-3 rounded-xl bg-slate-900 text-white text-xs font-bold shadow-xl">
            {toast.msg}
          </div>
        )}

        {isReplacement && (
          <div className="p-4 rounded-2xl bg-slate-900 text-white flex items-center justify-between shadow-md">
            <div className="flex items-center gap-3">
              <div className="w-9 h-9 rounded-xl bg-amber-500/20 text-amber-400 flex items-center justify-center font-bold">
                <Lock className="w-5 h-5" />
              </div>
              <div>
                <p className="text-xs font-black">
                  You are the replacement specialist
                </p>
                <p className="text-3xs text-slate-300">
                  You can read this department's earlier reports for this athlete. Write your own report for the session booked with you.
                </p>
              </div>
            </div>
            <span className="px-3 py-1 rounded-full bg-amber-400 text-slate-950 text-[10px] font-black uppercase tracking-wider">
              Earlier reports: read-only
            </span>
          </div>
        )}

        <RecordTopBar
          backLabel="Back to Specialist Queue"
          onBack={() => setActiveClinicalContext(null)}
          patientName={activeClinicalContext.athlete.full_name}
        >
          {switchableKinds.map((k) => {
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
        </RecordTopBar>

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
            {currentStaff.full_name}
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
              <span className="text-xs font-black text-white">
                {!staffLoaded
                  ? 'Loading…'
                  : activeHodDeptId === NO_DEPARTMENT
                    ? 'None assigned yet. Ask IT to add your department.'
                    : activeHodDept?.name}
              </span>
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
                <p className="text-[10px] font-black uppercase tracking-wider text-slate-400">Sessions Over</p>
                <p className="text-3xl font-black text-emerald-600 mt-1">{sessionsOverCount}</p>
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
              { id: 'clients', label: `My Clients (${myClientCount})` },
              { id: 'reports', label: `My Reports (${unifiedMyReports.length})` },
              ...(isHodOfActiveDept
                ? [{ id: 'dept_queue', label: `HOD Dept Queue (${deptQueueRegistrations.length})` }]
                : []),
              { id: 'requests', label: `Appointments Requests (${myRequests.length})` }
            ].map((t) => (
              <button
                key={t.id}
                type="button"
                onClick={() => setSubTab(t.id as any)}
                className={`px-4 py-2 rounded-xl text-xs font-black transition ${
                  visibleSubTab === t.id ? 'bg-[#005af5] text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100'
                }`}
              >
                {t.label}
              </button>
            ))}
          </div>

          {visibleSubTab === 'clients' && (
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
                      const reportAction = reportActionFor(sess);
                      const isLive = runningSessionId === sess.id;
                      const actionWin = getSessionActionWindow(sess, extensions, sessions, new Date(nowMs));
                      const isOnline = isOnlineSession(sess);
                      const hostUrl = resolveMeetingHostUrl(sess);
                      const remTotalSecs = Math.max(0, Math.floor((actionWin.effectiveRemainingMins || 0) * 60));
                      const remMinsPart = Math.floor(remTotalSecs / 60);
                      const remSecsPart = (remTotalSecs % 60).toString().padStart(2, '0');
                      return (
                        <div key={sess.id} className="p-4 rounded-2xl border border-slate-200/90 bg-slate-50/70 flex flex-wrap items-center justify-between gap-3">
                          <div>
                            <div className="flex items-center gap-2 flex-wrap">
                              <span className="font-black text-sm text-slate-900">{sess.athlete_name}</span>
                              <span className="px-2 py-0.5 rounded-full text-[10px] font-black bg-blue-100 text-blue-700">
                                {sess.department_name}
                              </span>
                              <span
                                className={`inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-black border ${
                                  isOnline
                                    ? 'bg-violet-50 text-violet-700 border-violet-200'
                                    : 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                }`}
                              >
                                {isOnline ? (
                                  <>
                                    <Video className="w-3 h-3" />
                                    Online{sess.meeting_platform ? ` · ${sess.meeting_platform}` : ''}
                                  </>
                                ) : (
                                  <>
                                    <Building2 className="w-3 h-3" />
                                    In-Person
                                  </>
                                )}
                              </span>
                              <span className="text-[11px] font-bold text-slate-500">
                                {sess.scheduled_time} ({actionWin.durationMins} min)
                              </span>
                              {!isOnline && (
                                <span
                                  className={`inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-black border ${
                                    actionWin.started && !actionWin.ended
                                      ? 'bg-emerald-100 text-emerald-800 border-emerald-300 animate-pulse'
                                      : actionWin.ended
                                      ? 'bg-slate-100 text-slate-600 border-slate-200'
                                      : 'bg-sky-50 text-sky-700 border-sky-200'
                                  }`}
                                >
                                  <Clock className="w-3 h-3" />
                                  {actionWin.started && !actionWin.ended
                                    ? `Live (Auto) · ${remMinsPart}:${remSecsPart} left (ends ${actionWin.effectiveEndTimeLabel})`
                                    : actionWin.ended
                                    ? actionWin.hasActiveExtension
                                      ? `Extended Window Ended (${actionWin.effectiveEndTimeLabel})`
                                      : 'Session Window Ended'
                                    : `Auto-starts at ${sess.scheduled_time}`}
                                </span>
                              )}
                            </div>
                            <p className="text-xs text-slate-500 mt-0.5">
                              {sess.sport_type} · {sess.session_type}
                              {actionWin.activeExtension?.extension_reason && (
                                <span className="ml-2 text-[11px] font-semibold text-amber-700">
                                  · Extension reason: {actionWin.activeExtension.extension_reason}
                                </span>
                              )}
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
                            {isOnline && (
                              <button
                                type="button"
                                onClick={() => {
                                  if (isLive) {
                                    setRunningSessionId(null);
                                  } else {
                                    if (hostUrl) {
                                      window.open(hostUrl, '_blank', 'noopener,noreferrer');
                                    }
                                    setRunningSessionId(sess.id);
                                    setElapsedSeconds(0);
                                  }
                                }}
                                title={hostUrl ? `Launch host video room (${hostUrl})` : 'Start online session'}
                                className={`px-3 py-1.5 rounded-xl text-xs font-bold flex items-center gap-1.5 ${
                                  isLive ? 'bg-slate-800 text-white' : 'bg-violet-600 hover:bg-violet-700 text-white shadow-sm'
                                }`}
                              >
                                {isLive ? <Clock className="w-3.5 h-3.5" /> : <Video className="w-3.5 h-3.5" />}
                                {isLive ? 'Pause Timer' : 'Start Meeting (Host)'}
                              </button>
                            )}

                            {actionWin.showCancel && (
                              <button
                                type="button"
                                onClick={() => handleStopSession(sess)}
                                title="Cancel session (available in first 15 minutes from start — routes to Front Desk reschedule queue)"
                                className="px-3 py-1.5 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-xs font-bold flex items-center gap-1 transition"
                              >
                                <X className="w-3.5 h-3.5" /> Cancel
                              </button>
                            )}

                            {actionWin.hasActiveExtension && actionWin.activeExtension && (
                              <button
                                type="button"
                                onClick={() => handleOpenModifyExtension(sess, actionWin)}
                                title={
                                  actionWin.activeExtension.extension_reason
                                    ? `Extended +${actionWin.totalExtendedMinutes}m (ends ${actionWin.effectiveEndTimeLabel}) · Click to modify minutes or reason · Reason: ${actionWin.activeExtension.extension_reason}`
                                    : `Extended +${actionWin.totalExtendedMinutes}m (ends ${actionWin.effectiveEndTimeLabel}) · Click to modify`
                                }
                                className="px-3 py-1.5 rounded-xl bg-amber-100 hover:bg-amber-200 text-amber-900 border border-amber-300 text-xs font-black flex items-center gap-1.5 shadow-sm transition"
                              >
                                <Clock className="w-3.5 h-3.5" />
                                Extended (+{actionWin.totalExtendedMinutes}m) · Modify
                              </button>
                            )}

                            {actionWin.showExtend && (
                              <button
                                type="button"
                                onClick={() => handleOpenExtendModal(sess)}
                                title={`Extend session once, up to ${actionWin.maxExtensionMinutes} minutes (available in the last 15 minutes)`}
                                className="px-3 py-1.5 rounded-xl bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 text-xs font-bold flex items-center gap-1 transition"
                              >
                                <Plus className="w-3.5 h-3.5" />
                                <Clock className="w-3.5 h-3.5" />
                                Extend Session (up to {actionWin.maxExtensionMinutes} min)
                              </button>
                            )}

                            {actionWin.extendBlockedReason && (
                              <span className="px-3 py-1.5 rounded-xl bg-slate-100 text-slate-600 border border-slate-200 text-xs font-bold">
                                {actionWin.extendBlockedReason}
                              </span>
                            )}

                            <button
                              type="button"
                              onClick={() =>
                                openClinicalSession(
                                  sess.registration_id,
                                  sess.department_id || sess.department_name,
                                  sess.id,
                                  reportAction.reportId,
                                  reportAction.kind
                                )
                              }
                              className="px-4 py-1.5 rounded-xl bg-[#005af5] hover:bg-blue-700 text-white text-xs font-black shadow-sm"
                            >
                              {reportAction.label}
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
                        <th className="p-2.5">Mode</th>
                        <th className="p-2.5">Schedule</th>
                        <th className="p-2.5">Status</th>
                        <th className="p-2.5 text-right">Action</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                      {upcomingAndPast.length === 0 && (
                        <tr>
                          <td colSpan={6} className="p-6 text-center text-slate-400">
                            No other sessions are booked with you.
                          </td>
                        </tr>
                      )}
                      {upcomingAndPast.map((s) => {
                        const rowOnline = isOnlineSession(s);
                        const rowHostUrl = resolveMeetingHostUrl(s);
                        return (
                          <tr key={s.id}>
                            <td className="p-2.5 font-bold text-slate-800">{s.athlete_name}</td>
                            <td className="p-2.5 text-slate-600">{s.department_name}</td>
                            <td className="p-2.5">
                              <span
                                className={`inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-black border ${
                                  rowOnline
                                    ? 'bg-violet-50 text-violet-700 border-violet-200'
                                    : 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                }`}
                              >
                                {rowOnline ? 'Online' : 'In-Person'}
                              </span>
                            </td>
                            <td className="p-2.5 text-slate-500">{s.scheduled_date} · {s.scheduled_time}</td>
                            <td className="p-2.5">
                              <span className={`px-2 py-0.5 rounded-full text-[10px] font-black uppercase ${
                                { scheduled: 'bg-blue-50 text-blue-700', over: 'bg-slate-100 text-slate-700', cancelled: 'bg-rose-50 text-rose-700' }[sessionStatus(s)]
                              }`}>
                                {sessionStatusLabel(s)}
                              </span>
                            </td>
                            <td className="p-2.5 text-right flex items-center justify-end gap-1.5">
                              {rowOnline && sessionStatus(s) === 'scheduled' && rowHostUrl && (
                                <button
                                  type="button"
                                  onClick={() => window.open(rowHostUrl, '_blank', 'noopener,noreferrer')}
                                  className="px-2.5 py-1 rounded-lg bg-violet-600 hover:bg-violet-700 text-white text-[11px] font-bold inline-flex items-center gap-1"
                                >
                                  <Video className="w-3 h-3" /> Start Meeting (Host)
                                </button>
                              )}
                              <button
                                type="button"
                                onClick={() => openClinicalSession(s.registration_id, s.department_id || s.department_name, s.id, reportActionFor(s).reportId, reportActionFor(s).kind)}
                                className="px-3 py-1 rounded-lg bg-slate-900 text-white text-[11px] font-bold"
                              >
                                {reportActionFor(s).label}
                              </button>
                            </td>
                          </tr>
                        );
                      })}
                    </tbody>
                  </table>
                </div>
              </div>
            </div>
          )}

          {visibleSubTab === 'reports' && (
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

          {visibleSubTab === 'dept_queue' && (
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
                            overrideSameDay: false,
                            appointment_type: 'In-Person',
                            meeting_platform: 'Google Meet',
                            meeting_link: ''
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

          {visibleSubTab === 'requests' && (
            <div className="bg-white/95 border border-slate-200 rounded-2xl p-5 shadow-sm space-y-3">
              <div className="flex items-center justify-between">
                <h3 className="text-sm font-black text-slate-900">Incoming Appointment Requests &amp; Stopped Queue</h3>
                <span className="text-xs font-bold text-rose-600">{myRescheduleQueue.length} in Reschedule Queue</span>
              </div>
              {myRequests.length === 0 ? (
                <p className="text-xs text-slate-400 py-6 text-center">No pending incoming appointment requests.</p>
              ) : (
                myRequests.map((req) => (
                  <div key={req.id} className="p-3 rounded-xl border border-slate-200 flex items-center justify-between text-xs">
                    <div>
                      <p className="font-black">{req.athlete_name || `Registration #${req.registration_id}`}</p>
                      <p className="text-slate-500">{req.requested_date} · {req.slot_start_time} · Status: {req.status}</p>
                    </div>
                    <button
                      type="button"
                      onClick={() => {
                        const reg = registrations.find((r) => Number(r.id) === Number(req.registration_id));
                        if (!reg) {
                          notify('The patient on this request could not be found.', 'warning');
                        } else {
                          setAssignTarget({ mode: 'request', registration: reg, request: req });
                          setAssignForm({
                            staff_id: req.assigned_staff_id || currentStaff.id,
                            date: req.requested_date,
                            time: req.slot_start_time,
                            overrideSameDay: false,
                            appointment_type: 'In-Person',
                            meeting_platform: 'Google Meet',
                            meeting_link: ''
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
            {myCounsellingClients.length === 0 && (
              <p className="text-xs text-slate-400 py-6 text-center">No patients are assigned to you for counselling.</p>
            )}
            {myCounsellingClients.map((reg) => (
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

            <div>
              <label className="block text-[10px] font-bold uppercase text-slate-400 mb-1">Meeting Mode</label>
              <div className="grid grid-cols-2 gap-2">
                <button
                  type="button"
                  onClick={() => setAssignForm({ ...assignForm, appointment_type: 'In-Person', meeting_link: '' })}
                  className={`px-3 py-2 rounded-xl border text-xs font-bold flex items-center justify-center gap-1.5 transition ${
                    assignForm.appointment_type === 'In-Person'
                      ? 'bg-emerald-50 border-emerald-500 text-emerald-800'
                      : 'bg-white border-slate-200 text-slate-600 hover:bg-slate-50'
                  }`}
                >
                  <Building2 className="w-3.5 h-3.5" /> In-Person Clinic
                </button>
                <button
                  type="button"
                  onClick={() => setAssignForm({ ...assignForm, appointment_type: 'Online' })}
                  className={`px-3 py-2 rounded-xl border text-xs font-bold flex items-center justify-center gap-1.5 transition ${
                    assignForm.appointment_type === 'Online'
                      ? 'bg-violet-50 border-violet-500 text-violet-800'
                      : 'bg-white border-slate-200 text-slate-600 hover:bg-slate-50'
                  }`}
                >
                  <Video className="w-3.5 h-3.5" /> Online (Video Call)
                </button>
              </div>
            </div>

            {assignForm.appointment_type === 'Online' && (
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 bg-violet-50/70 p-3 rounded-xl border border-violet-200">
                <div>
                  <label className="block text-[10px] font-bold uppercase text-violet-700 mb-1">Platform</label>
                  <select
                    value={assignForm.meeting_platform}
                    onChange={(e) => setAssignForm({ ...assignForm, meeting_platform: e.target.value })}
                    className="w-full px-3 py-2 rounded-xl border border-violet-200 bg-white font-bold text-xs"
                  >
                    <option value="Google Meet">Google Meet</option>
                    <option value="Zoom">Zoom</option>
                    <option value="Microsoft Teams">Microsoft Teams</option>
                  </select>
                </div>
                <div>
                  <label className="block text-[10px] font-bold uppercase text-violet-700 mb-1">Meeting Link (Host/Join)</label>
                  <input
                    type="url"
                    value={assignForm.meeting_link}
                    onChange={(e) => setAssignForm({ ...assignForm, meeting_link: e.target.value })}
                    placeholder="https://meet.google.com/..."
                    className="w-full px-3 py-2 rounded-xl border border-violet-200 bg-white font-semibold text-xs"
                  />
                </div>
              </div>
            )}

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

      {/* Extend Session Modal (Customizable 1-30m + One-Time Policy + Mandatory Reason) */}
      {extendTarget && (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm">
          <form onSubmit={handleConfirmExtendSession} className="bg-white rounded-2xl max-w-md w-full p-6 space-y-4 shadow-2xl text-xs">
            <div className="flex items-center justify-between border-b pb-2">
              <div className="flex items-center gap-2">
                <div className="w-8 h-8 rounded-xl bg-amber-100 text-amber-700 flex items-center justify-center">
                  <Clock className="w-4 h-4" />
                </div>
                <div>
                  <h4 className="font-black text-slate-900 text-sm">
                    Extend Session — {extendTarget.athlete_name}
                  </h4>
                  <p className="text-[11px] text-slate-500">
                    {extendTarget.department_name} · One-time extension (max {extendMax} mins)
                  </p>
                </div>
              </div>
              <button type="button" onClick={() => setExtendTarget(null)}>
                <X className="w-4 h-4 text-slate-400 hover:text-slate-600" />
              </button>
            </div>

            {extendError && (
              <div className="p-2.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 font-bold">
                {extendError}
              </div>
            )}

            <div className="space-y-2">
              <label className="block text-[10px] font-black uppercase tracking-wider text-slate-500">
                Extension Minutes (1 – {extendMax} mins) <span className="text-rose-500">*</span>
              </label>
              <div className="flex items-center gap-2 flex-wrap">
                {[10, 15, 20, 30].filter((m) => m <= extendMax).map((minsOpt) => (
                  <button
                    key={minsOpt}
                    type="button"
                    onClick={() => {
                      setExtendMinutes(minsOpt);
                      setExtendError(null);
                    }}
                    className={`px-3 py-1.5 rounded-xl border font-bold text-xs transition ${
                      extendMinutes === minsOpt
                        ? 'bg-amber-600 text-white border-amber-600 shadow-xs'
                        : 'bg-slate-50 text-slate-700 border-slate-200 hover:border-amber-400'
                    }`}
                  >
                    +{minsOpt}m
                  </button>
                ))}
                <div className="flex items-center gap-1.5 ml-auto">
                  <input
                    type="number"
                    min={1}
                    max={extendMax}
                    value={extendMinutes}
                    onChange={(e) => {
                      const val = Number(e.target.value);
                      setExtendMinutes(Number.isFinite(val) ? val : 1);
                      setExtendError(null);
                    }}
                    className="w-16 px-2.5 py-1.5 rounded-xl border border-slate-300 font-black text-center text-slate-900 focus:ring-2 focus:ring-amber-500 outline-none"
                  />
                  <span className="text-slate-500 font-bold">min</span>
                </div>
              </div>
            </div>

            <div>
              <label className="block text-[10px] font-black uppercase tracking-wider text-slate-500 mb-1.5">
                Why are you extending this session? (Reason Required) <span className="text-rose-500">*</span>
              </label>
              <textarea
                required
                autoFocus
                rows={3}
                value={extendReason}
                onChange={(e) => {
                  setExtendReason(e.target.value);
                  setExtendError(null);
                }}
                placeholder="State clinical/assessment reason (e.g., completing dry needling, extra gait trials, detailed rehab progression)..."
                className="w-full px-3 py-2 rounded-xl border border-slate-200 focus:ring-2 focus:ring-amber-500 outline-none resize-none"
              />
              <div className="flex flex-wrap gap-1.5 mt-2">
                {[
                  'Completing clinical treatment',
                  'Additional ROM & functional testing',
                  'Detailed rehab & exercise plan review',
                ].map((preset) => (
                  <button
                    key={preset}
                    type="button"
                    onClick={() => {
                      setExtendReason(preset);
                      setExtendError(null);
                    }}
                    className="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-amber-50 text-slate-600 hover:text-amber-800 border border-slate-200 text-[10px] font-bold transition"
                  >
                    {preset}
                  </button>
                ))}
              </div>
            </div>

            <div className="flex justify-end gap-2 pt-2 border-t">
              <button
                type="button"
                onClick={() => setExtendTarget(null)}
                disabled={extendSubmitting}
                className="px-4 py-2 rounded-xl border font-bold text-slate-600 hover:bg-slate-50"
              >
                Cancel
              </button>
              <button
                type="submit"
                disabled={extendSubmitting}
                className="px-5 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white font-black shadow-sm disabled:opacity-50"
              >
                {extendSubmitting ? 'Saving...' : 'Confirm & Save Extension'}
              </button>
            </div>
          </form>
        </div>
      )}

      {/* Modify Existing Extended Session Modal (One-time policy: edit 1-30m & reason) */}
      {extendedDetailTarget && (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm">
          <form onSubmit={handleSaveModifiedExtension} className="bg-white rounded-2xl max-w-md w-full p-6 space-y-4 shadow-2xl text-xs">
            <div className="flex items-center justify-between border-b pb-2">
              <div className="flex items-center gap-2">
                <div className="w-8 h-8 rounded-xl bg-amber-100 text-amber-800 flex items-center justify-center">
                  <Clock className="w-4 h-4" />
                </div>
                <div>
                  <h4 className="font-black text-slate-900 text-sm">
                    Modify Extension — {extendedDetailTarget.session.athlete_name}
                  </h4>
                  <p className="text-[11px] text-slate-500">
                    {extendedDetailTarget.session.department_name} · One-time extension (max {modifyMax} mins)
                  </p>
                </div>
              </div>
              <button type="button" onClick={() => setExtendedDetailTarget(null)}>
                <X className="w-4 h-4 text-slate-400 hover:text-slate-600" />
              </button>
            </div>

            <div className="grid grid-cols-2 gap-2.5 bg-amber-50/70 border border-amber-200 rounded-xl p-3">
              <div>
                <span className="text-[10px] font-bold uppercase text-amber-700 block">Original Schedule</span>
                <span className="font-bold text-slate-800">
                  {extendedDetailTarget.session.scheduled_time} ({extendedDetailTarget.actionWin.durationMins}m base)
                </span>
              </div>
              <div>
                <span className="text-[10px] font-bold uppercase text-amber-700 block">Current Effective End</span>
                <span className="font-black text-slate-900">
                  {extendedDetailTarget.actionWin.effectiveEndTimeLabel || 'Extended'}
                </span>
              </div>
            </div>

            {modifyError && (
              <div className="p-2.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 font-bold">
                {modifyError}
              </div>
            )}

            <div className="space-y-2">
              <label className="block text-[10px] font-black uppercase tracking-wider text-slate-500">
                Modify Extension Duration (1 – {modifyMax} mins) <span className="text-rose-500">*</span>
              </label>
              <div className="flex items-center gap-2 flex-wrap">
                {[10, 15, 20, 30].filter((m) => m <= modifyMax).map((minsOpt) => (
                  <button
                    key={minsOpt}
                    type="button"
                    onClick={() => {
                      setModifyMinutes(minsOpt);
                      setModifyError(null);
                    }}
                    className={`px-3 py-1.5 rounded-xl border font-bold text-xs transition ${
                      modifyMinutes === minsOpt
                        ? 'bg-amber-600 text-white border-amber-600 shadow-xs'
                        : 'bg-slate-50 text-slate-700 border-slate-200 hover:border-amber-400'
                    }`}
                  >
                    +{minsOpt}m
                  </button>
                ))}
                <div className="flex items-center gap-1.5 ml-auto">
                  <input
                    type="number"
                    min={1}
                    max={modifyMax}
                    value={modifyMinutes}
                    onChange={(e) => {
                      const val = Number(e.target.value);
                      setModifyMinutes(Number.isFinite(val) ? val : 1);
                      setModifyError(null);
                    }}
                    className="w-16 px-2.5 py-1.5 rounded-xl border border-slate-300 font-black text-center text-slate-900 focus:ring-2 focus:ring-amber-500 outline-none"
                  />
                  <span className="text-slate-500 font-bold">min</span>
                </div>
              </div>
            </div>

            <div>
              <label className="block text-[10px] font-black uppercase tracking-wider text-slate-500 mb-1.5">
                Extension Reason <span className="text-rose-500">*</span>
              </label>
              <textarea
                required
                rows={3}
                value={modifyReason}
                onChange={(e) => {
                  setModifyReason(e.target.value);
                  setModifyError(null);
                }}
                placeholder="Update why you are extending this session..."
                className="w-full px-3 py-2 rounded-xl border border-slate-200 focus:ring-2 focus:ring-amber-500 outline-none resize-none"
              />
            </div>

            <div className="flex justify-end gap-2 pt-2 border-t">
              <button
                type="button"
                disabled={modifySubmitting}
                onClick={() => setExtendedDetailTarget(null)}
                className="px-4 py-2 rounded-xl border border-slate-200 font-bold text-slate-700"
              >
                Cancel
              </button>
              <button
                type="submit"
                disabled={modifySubmitting}
                className="px-5 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white font-black shadow-sm disabled:opacity-50"
              >
                {modifySubmitting ? 'Updating...' : 'Save Changes'}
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
              {myRescheduleQueue.map((rq) => (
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

