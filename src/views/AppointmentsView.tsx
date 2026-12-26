import React, { useState, useEffect, useMemo, useRef } from 'react';
import { useAuth } from '../context/AuthContext';
import { LeaveRequest, SessionAllocation, GroupSession, SpecialistDepartmentMapping, SpecialistStaff, StaffHoliday, StaffAttendanceRecord } from '../types';
import { 
  DEMO_DEPARTMENTS, 
  supabase, 
  isSupabaseConfigured 
} from '../lib/supabase';
import {
  generateAvailableSlots,
  getBookingBufferMinutesForDepartment,
  isOnlineSession,
  normalizeAppointmentType,
  parseTimeToMinutes,
  validateSlotBooking
} from '../lib/schedulingRules';
import { deptSessionDefaultDurationMinutes } from '../lib/departmentHelpers';
import { loadRegistrations, registerAthlete } from '../lib/registrationService';
import { saveWalkinWorkflowOverride } from '../lib/walkinWorkflowService';
import { apiGetTableResult, apiInsertRecord, apiUpdateRecord } from '../lib/db';
import { hydrateSessionAllocations } from '../lib/sessionHydration';
import { closedDayError, useClosedDays } from '../lib/useClosedDays';
import { ClosedDayNotice } from '../components/ClosedDayNotice';
import { CancelAppointmentModal } from '../components/AppointmentChangeModals';
import { cancelAppointment, canChangeAppointments } from '../lib/appointmentChanges';
import { loadSpecialistDepartmentMappings } from '../lib/departmentManagement';
import { findOwnStaff, hodDepartmentIds, visibleSessions } from '../lib/specialistScope';
import { buildSpecialistList, staffWorksInDepartment } from '../lib/staffDepartments';
import { loadDayAttendanceMap, SpecialistDayAttendanceState } from '../lib/attendanceService';
import { 
  Calendar as CalendarIcon, 
  Clock, 
  Plus, 
  CheckCircle, 
  XCircle, 
  Play, 
  User, 
  MapPin, 
  Video, 
  Filter,
  X,
  Users,
  Building,
  Building2,
  ExternalLink,
  Search,
  AlertCircle,
  AlertTriangle,
  ChevronLeft,
  ChevronRight,
  ChevronDown,
  RotateCcw,
  Sparkles,
  Phone,
  Mail,
  ShieldAlert,
  CalendarDays,
  Layers,
  Check
} from 'lucide-react';

export type ViewMode = 'month' | 'week' | 'day' | 'roster';
export type RosterTab = 'individual' | 'group' | 'requests' | 'telehealth';

export interface AppointmentsViewProps {
  initialViewMode?: ViewMode;
  initialRosterTab?: RosterTab;
}

export const AppointmentsView: React.FC<AppointmentsViewProps> = ({
  initialViewMode = 'month',
  initialRosterTab = 'individual'
}) => {
  const { departmentsList, role, user, usersList } = useAuth();
  const allDepartments = departmentsList && departmentsList.length > 0 ? departmentsList : DEMO_DEPARTMENTS;
  const [dbStaffRows, setDbStaffRows] = useState<any[]>([]);
  const [departmentMappings, setDepartmentMappings] = useState<SpecialistDepartmentMapping[]>([]);
  const staffList = useMemo<SpecialistStaff[]>(
    () => buildSpecialistList(dbStaffRows, usersList, departmentMappings),
    [dbStaffRows, usersList, departmentMappings]
  );
  const [allAthletes, setAllAthletes] = useState<any[]>([]);

  // View mode: month (calendar), week (timegrid), day, or roster (tabular list)
  const [viewMode, setViewMode] = useState<ViewMode>(initialViewMode);
  const [rosterTab, setRosterTab] = useState<RosterTab>(initialRosterTab);

  useEffect(() => {
    if (initialViewMode) setViewMode(initialViewMode);
  }, [initialViewMode]);

  useEffect(() => {
    if (initialRosterTab) setRosterTab(initialRosterTab);
  }, [initialRosterTab]);

  // Current Calendar Reference Date (Defaults to real clinic today)
  const formatDateLocal = (d: Date): string => {
    const y = d.getFullYear();
    const m = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');
    return `${y}-${m}-${day}`;
  };
  const todayYmd = formatDateLocal(new Date());
  const [currentDate, setCurrentDate] = useState<Date>(() => new Date());

  // Sessions and groups state (clean real data only, defaults to empty)
  const [rawSessions, setSessions] = useState<SessionAllocation[]>([]);
  const sessions = useMemo<SessionAllocation[]>(
    () =>
      hydrateSessionAllocations(rawSessions, {
        registrations: allAthletes,
        staff: [...dbStaffRows, ...usersList],
        departments: allDepartments,
      }),
    [rawSessions, allAthletes, dbStaffRows, usersList, allDepartments]
  );
  const [allGroupSessions, setAllGroupSessions] = useState<GroupSession[]>([]);

  // A specialist's calendar shows their own patients (a HOD: their whole department). Other roles see everything.
  // `sessions` stays complete because the slot-clash check needs it.
  const isSpecialist = role === 'Specialist';
  const ownStaff = useMemo(
    () => (isSpecialist ? findOwnStaff(staffList, user) : undefined),
    [isSpecialist, staffList, user]
  );
  const ownStaffId = Number(ownStaff?.id) || 0;
  const headedDeptIds = useMemo(() => hodDepartmentIds(departmentMappings, ownStaffId), [departmentMappings, ownStaffId]);
  const shownSessions = useMemo(
    () => (isSpecialist ? visibleSessions(sessions, ownStaffId, headedDeptIds) : sessions),
    [isSpecialist, sessions, ownStaffId, headedDeptIds]
  );
  const shownDepartments = useMemo(
    () => (isSpecialist ? allDepartments.filter((d) => ownStaff && staffWorksInDepartment(ownStaff, d.id)) : allDepartments),
    [isSpecialist, allDepartments, ownStaff]
  );
  const shownStaff = useMemo(
    () =>
      isSpecialist
        ? staffList.filter((s) => s.id === ownStaffId || headedDeptIds.some((id) => staffWorksInDepartment(s, id)))
        : staffList,
    [isSpecialist, staffList, ownStaffId, headedDeptIds]
  );
  const athletesList = useMemo(() => {
    if (!isSpecialist) return allAthletes;
    const patientIds = new Set(
      shownSessions.filter((s) => s.status !== 'cancelled').map((s) => Number(s.registration_id))
    );
    return allAthletes.filter((a) => patientIds.has(Number(a.id)));
  }, [isSpecialist, allAthletes, shownSessions]);
  const groupSessions = useMemo(() => {
    if (!isSpecialist) return allGroupSessions;
    const headedNames = allDepartments.filter((d) => headedDeptIds.includes(Number(d.id))).map((d) => d.name);
    return allGroupSessions.filter(
      (g) => (ownStaffId > 0 && Number(g.lead_staff_id) === ownStaffId) || headedNames.includes(g.department_name)
    );
  }, [isSpecialist, allGroupSessions, allDepartments, headedDeptIds, ownStaffId]);

  // Filters
  const [departmentFilter, setDepartmentFilter] = useState('All');
  const [specialistFilter, setSpecialistFilter] = useState('All');
  const [resourceFilter, setResourceFilter] = useState('All');
  const [statusFilter, setStatusFilter] = useState('All');
  const [modeFilter, setModeFilter] = useState<'All' | 'In-Person' | 'Online'>('All');
  const [searchQuery, setSearchQuery] = useState('');

  // Attended specialist resolution map (from assessment reports / completed sessions)
  const [attendedByMap, setAttendedByMap] = useState<Record<string, string>>({});

  // Modals
  const [showBookModal, setShowBookModal] = useState(false);
  const [athleteDropdownOpen, setAthleteDropdownOpen] = useState(false);
  const [athleteSearchQuery, setAthleteSearchQuery] = useState('');
  const athleteDropdownRef = useRef<HTMLDivElement | null>(null);
  const [showGroupModal, setShowGroupModal] = useState(false);
  const [selectedSession, setSelectedSession] = useState<SessionAllocation | null>(null);
  const [dayOverflowModal, setDayOverflowModal] = useState<{
    dateStr: string;
    title: string;
    sessions: SessionAllocation[];
    groups: GroupSession[];
  } | null>(null);

  // Pending requests for frontdesk
  const [pendingRequests, setPendingRequests] = useState<any[]>([]);

  // Legacy Scheduling Rules state (holidays, leaves, HOD cutoff override, validation feedback)
  const [holidays, setHolidays] = useState<StaffHoliday[]>([]);
  const { openDates, closedMessage } = useClosedDays();
  const [groupError, setGroupError] = useState<string | null>(null);
  const [leaves, setLeaves] = useState<LeaveRequest[]>([]);
  const [overrideSameDayCutoff, setOverrideSameDayCutoff] = useState(false);
  const [bookingError, setBookingError] = useState<string | null>(null);
  const [actionNotice, setActionNotice] = useState<string | null>(null);
  const [cancelTarget, setCancelTarget] = useState<SessionAllocation | null>(null);
  const canCancel = canChangeAppointments(role);

  // Booking Form State
  const [bookingForm, setBookingForm] = useState({
    athlete_id: 1,
    department_id: 1,
    staff_id: 0,
    scheduled_date: todayYmd,
    scheduled_time: '11:00 AM',
    duration_mins: 45,
    session_type: 'Physiotherapy Rehabilitation',
    appointment_type: 'In-Person' as 'In-Person' | 'Online',
    meeting_platform: 'Google Meet',
    meeting_link: '',
    resource_name: 'Physio Bay 1',
    notes: ''
  });

  // Group Form State
  const [groupForm, setGroupForm] = useState({
    title: '',
    coach_name: 'Performance Coach',
    department_name: 'Strength & Conditioning',
    scheduled_date: todayYmd,
    scheduled_time: '08:30 AM',
    location: 'High Performance Turf Zone',
    selected_athletes: [] as string[],
    max_capacity: 8
  });

  // Load & live-sync sessions, registrations, group sessions, and attended specialist authors
  useEffect(() => {
    let mounted = true;
    const fetchSupabaseSessions = async () => {
      try {
        const [
          sessRes,
          registeredAthletes,
          staffRes,
          holRes,
          leaveRes,
          groupRes,
          physioRepRes,
          sncRepRes,
          biomechRepRes,
          psychRepRes,
          nutriRepRes,
          mappingRows,
        ] = await Promise.all([
          apiGetTableResult<any>('session_allocations', { orderBy: 'scheduled_date', ascending: true }),
          loadRegistrations(),
          apiGetTableResult<any>('staff'),
          apiGetTableResult<any>('staff_holidays'),
          apiGetTableResult<any>('leave_requests'),
          apiGetTableResult<any>('group_sessions'),
          apiGetTableResult<any>('physio_session_reports', { select: 'id,appointment_id,athlete_id,specialist_id,created_at' }),
          apiGetTableResult<any>('snc_session_reports', { select: 'id,appointment_id,athlete_id,specialist_id,created_at' }),
          apiGetTableResult<any>('biomech_cases', { select: 'id,appointment_id,athlete_id,specialist_id,created_at' }),
          apiGetTableResult<any>('psychology_session_reports', { select: 'id,appointment_id,athlete_id,specialist_id,created_at' }),
          apiGetTableResult<any>('nutrition_session_reports', { select: 'id,appointment_id,athlete_id,specialist_id,created_at' }),
          loadSpecialistDepartmentMappings(),
        ]);

        if (!mounted) return;
        const staffRows = staffRes.success && Array.isArray(staffRes.data) ? staffRes.data : [];
        const regs = Array.isArray(registeredAthletes) ? registeredAthletes : [];

        const lookupStaffName = (staffId: any, fallback?: string) => {
          if (fallback && String(fallback).trim()) return String(fallback);
          const found =
            staffRows.find((st: any) => Number(st.id) === Number(staffId)) ||
            usersList.find((u) => Number(u.id) === Number(staffId));
          return found?.full_name || 'Assigned Specialist';
        };

        // Map attended specialist names by session allocation ID & athlete+date
        const nextAttendedMap: Record<string, string> = {};
        const reportLists = [physioRepRes, sncRepRes, biomechRepRes, psychRepRes, nutriRepRes];
        for (const rRes of reportLists) {
          if (!rRes.success || !Array.isArray(rRes.data)) continue;
          for (const rep of rRes.data) {
            const specName = lookupStaffName(rep.specialist_id, rep.specialist_name);
            if (!specName || specName === 'Assigned Specialist') continue;
            if (rep.appointment_id) {
              nextAttendedMap[`sa:${rep.appointment_id}`] = specName;
            }
            if (rep.athlete_id && rep.created_at) {
              nextAttendedMap[`ath:${rep.athlete_id}:${String(rep.created_at).slice(0, 10)}`] = specName;
            }
          }
        }
        setAttendedByMap(nextAttendedMap);

        const dbSessions = sessRes.success && Array.isArray(sessRes.data) ? sessRes.data : [];
        // Names are resolved from the ids by hydrateSessionAllocations (see the sessions memo)
        const hydrated: SessionAllocation[] = dbSessions.map((sa: any) => ({
          ...sa,
          scheduled_date: String(sa.scheduled_date || '').slice(0, 10),
        }));

        // Merge walk-in / allotted registrations that do not yet have a session_allocations row
        for (const reg of regs as any[]) {
          const dateStr = String(reg.appointment_date || '').slice(0, 10);
          if (!dateStr || dateStr === '0000-00-00') continue;
          if (!reg.allotted_department_id && !reg.allotted_staff_id) continue;

          const dup = hydrated.some(
            (h) => Number(h.registration_id) === Number(reg.id) && h.scheduled_date === dateStr
          );
          if (dup) continue;

          const apptType = normalizeAppointmentType(reg.appointment_type, reg.meeting_link);
          hydrated.push({
            id: Number(reg.id) + 900000,
            registration_id: Number(reg.id),
            athlete_name: reg.full_name || `Athlete #${reg.id}`,
            athlete_uid: reg.athlete_uid || '',
            sport_type: reg.sport_type || 'General',
            staff_id: Number(reg.allotted_staff_id || 0),
            specialist_name: lookupStaffName(reg.allotted_staff_id, reg.specialist_name),
            department_id: Number(reg.allotted_department_id || 0),
            department_name: '',
            scheduled_date: dateStr,
            scheduled_time: String(reg.appointment_time || '09:00 AM'),
            session_type: reg.visit_purpose || 'Consultation',
            appointment_type: apptType,
            meeting_platform: apptType === 'Online' ? (reg.meeting_platform || 'Google Meet') : undefined,
            meeting_link: apptType === 'Online' ? (reg.meeting_link || undefined) : undefined,
            status: String(reg.appointment_status || '').toLowerCase() === 'completed' ? 'completed' : 'scheduled',
          });
        }

        setSessions(hydrated);

        // Merge DB & local group/squad sessions
        const dbGroups = groupRes.success && Array.isArray(groupRes.data) ? groupRes.data : [];
        let localGroups: any[] = [];
        try {
          const rawGrp = localStorage.getItem('sixs_frontdesk_group_sessions_v1');
          const parsedGrp = rawGrp ? JSON.parse(rawGrp) : [];
          if (Array.isArray(parsedGrp)) localGroups = parsedGrp;
        } catch {
          // ignore
        }
        const combinedGroups: GroupSession[] = [...dbGroups, ...localGroups].reduce((acc: GroupSession[], g: any) => {
          const key = `${String(g.scheduled_date || '').slice(0, 10)}|${String(g.scheduled_time || '')}|${String(g.title || '')}`;
          if (!acc.some((x) => `${x.scheduled_date}|${x.scheduled_time}|${x.title}` === key)) {
            acc.push({
              id: Number(g.id) || Date.now() + acc.length,
              title: String(g.title || 'Squad Training'),
              lead_staff_id: Number(g.lead_staff_id) || null,
              coach_name: String(g.lead_staff_name || g.coach_name || 'Performance Coach'),
              department_name: String(g.department_name || 'Strength & Conditioning'),
              scheduled_date: String(g.scheduled_date || '').slice(0, 10),
              scheduled_time: String(g.scheduled_time || '09:00 AM'),
              location: String(g.location || 'High Performance Turf Zone'),
              athletes: Array.isArray(g.athletes)
                ? g.athletes
                : String(g.athlete_names || '')
                    .split(',')
                    .map((s) => s.trim())
                    .filter(Boolean),
              max_capacity: Number(g.capacity || g.max_capacity || 8),
              status: String(g.status || 'Scheduled') as GroupSession['status'],
            });
          }
          return acc;
        }, []);
        setAllGroupSessions(combinedGroups);

        if (regs.length > 0) {
          setAllAthletes(regs);
        }

        setDepartmentMappings(mappingRows);
        if (staffRows.length > 0) {
          setDbStaffRows(staffRows);
        }

        if (holRes.success) setHolidays(holRes.data as StaffHoliday[]);
        if (leaveRes.success) setLeaves(leaveRes.data as LeaveRequest[]);
      } catch (err) {
        console.warn('Supabase session_allocations load notice:', err);
      }
    };

    void fetchSupabaseSessions();
    const handleRefresh = () => {
      void fetchSupabaseSessions();
    };
    window.addEventListener('focus', handleRefresh);
    window.addEventListener('sixs-attendance-updated', handleRefresh);
    return () => {
      mounted = false;
      window.removeEventListener('focus', handleRefresh);
      window.removeEventListener('sixs-attendance-updated', handleRefresh);
    };
  }, []);

  // Month navigation helpers
  const monthNames = [
    'January', 'February', 'March', 'April', 'May', 'June',
    'July', 'August', 'September', 'October', 'November', 'December'
  ];
  const dayNamesShort = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
  const dayNamesFull = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

  const year = currentDate.getFullYear();
  const month = currentDate.getMonth();

  const handlePrev = () => {
    if (viewMode === 'month') {
      setCurrentDate(new Date(year, month - 1, 1));
    } else if (viewMode === 'week') {
      const d = new Date(currentDate);
      d.setDate(d.getDate() - 7);
      setCurrentDate(d);
    } else if (viewMode === 'day') {
      const d = new Date(currentDate);
      d.setDate(d.getDate() - 1);
      setCurrentDate(d);
    }
  };

  const handleNext = () => {
    if (viewMode === 'month') {
      setCurrentDate(new Date(year, month + 1, 1));
    } else if (viewMode === 'week') {
      const d = new Date(currentDate);
      d.setDate(d.getDate() + 7);
      setCurrentDate(d);
    } else if (viewMode === 'day') {
      const d = new Date(currentDate);
      d.setDate(d.getDate() + 1);
      setCurrentDate(d);
    }
  };

  const handleToday = () => {
    setCurrentDate(new Date());
  };

  const formatDateYMD = (d: Date): string => formatDateLocal(d);

  // Calculate Week boundaries for Week View
  const getWeekDays = (refDate: Date): Date[] => {
    const d = new Date(refDate);
    const dayOfWeek = d.getDay(); // 0 is Sunday
    const startOfWeek = new Date(d);
    startOfWeek.setDate(d.getDate() - dayOfWeek);

    const week: Date[] = [];
    for (let i = 0; i < 7; i++) {
      const nextD = new Date(startOfWeek);
      nextD.setDate(startOfWeek.getDate() + i);
      week.push(nextD);
    }
    return week;
  };

  // Formatted title string for calendar toolbar
  const getCalendarTitle = (): string => {
    if (viewMode === 'month') {
      return `${monthNames[month]} ${year}`;
    }
    if (viewMode === 'week') {
      const week = getWeekDays(currentDate);
      const start = week[0];
      const end = week[6];
      if (start.getMonth() === end.getMonth()) {
        return `${monthNames[start.getMonth()].slice(0, 3)} ${start.getDate()} – ${end.getDate()}, ${start.getFullYear()}`;
      }
      return `${monthNames[start.getMonth()].slice(0, 3)} ${start.getDate()} – ${monthNames[end.getMonth()].slice(0, 3)} ${end.getDate()}, ${end.getFullYear()}`;
    }
    if (viewMode === 'day') {
      return `${dayNamesFull[currentDate.getDay()]}, ${monthNames[month]} ${currentDate.getDate()}, ${year}`;
    }
    return `${monthNames[month]} ${year} Roster`;
  };

  // Resolve who actually attended the client (report author or completed assignee)
  const getAttendedSpecialistName = (session: SessionAllocation): string | null => {
    const fromReport =
      attendedByMap[`sa:${session.id}`] ||
      attendedByMap[`ath:${session.registration_id}:${session.scheduled_date}`];
    if (fromReport) return fromReport;
    if (session.status === 'completed') return session.specialist_name || 'Assigned Specialist';
    return null;
  };

  // Filtered Sessions calculation
  const filteredSessions = shownSessions.filter(s => {
    const deptName = String(s.department_name || '');
    const specName = String(s.specialist_name || '');
    const resName = String(s.resource_name || '');
    const athName = String(s.athlete_name || '');
    const athUid = String(s.athlete_uid || '');
    const sessType = String(s.session_type || '');
    const q = searchQuery.toLowerCase();
    const isOnline = isOnlineSession(s);

    const matchDept = departmentFilter === 'All' || deptName.includes(departmentFilter);
    const matchStaff = specialistFilter === 'All' || specName === specialistFilter;
    const matchResource = resourceFilter === 'All' || resName.includes(resourceFilter);
    const matchStatus = statusFilter === 'All' || s.status === statusFilter;
    const matchMode =
      modeFilter === 'All' ||
      (modeFilter === 'Online' && isOnline) ||
      (modeFilter === 'In-Person' && !isOnline);
    const matchSearch = !q ||
      athName.toLowerCase().includes(q) ||
      athUid.toLowerCase().includes(q) ||
      sessType.toLowerCase().includes(q) ||
      specName.toLowerCase().includes(q);
    return matchDept && matchStaff && matchResource && matchStatus && matchMode && matchSearch;
  });

  const clearFilters = () => {
    setDepartmentFilter('All');
    setSpecialistFilter('All');
    setResourceFilter('All');
    setStatusFilter('All');
    setModeFilter('All');
    setSearchQuery('');
  };

  const hasActiveFilters =
    departmentFilter !== 'All' ||
    specialistFilter !== 'All' ||
    resourceFilter !== 'All' ||
    statusFilter !== 'All' ||
    modeFilter !== 'All' ||
    searchQuery !== '';

  // Real-time specialist attendance state for selected booking date
  const [specialistAttendanceMap, setSpecialistAttendanceMap] = useState<
    Map<number, SpecialistDayAttendanceState>
  >(new Map());
  const [adminOverrideAttendance, setAdminOverrideAttendance] = useState(false);

  useEffect(() => {
    loadDayAttendanceMap(bookingForm.scheduled_date).then(setSpecialistAttendanceMap);

    const handleAttendanceChange = () => {
      loadDayAttendanceMap(bookingForm.scheduled_date).then(setSpecialistAttendanceMap);
    };
    window.addEventListener('sixs-attendance-updated', handleAttendanceChange);
    return () => window.removeEventListener('sixs-attendance-updated', handleAttendanceChange);
  }, [bookingForm.scheduled_date]);

  const isBookingDateToday = useMemo(() => {
    return bookingForm.scheduled_date === new Date().toISOString().split('T')[0];
  }, [bookingForm.scheduled_date]);

  // Legacy PHP Allotment Filter:
  // For same-day: ONLY specialists mapped to the chosen department who are marked 'in_office' (unless override is checked)
  // For future dates: specialists mapped to department, excluding those on approved leave
  const eligibleSpecialistsForBooking = useMemo(() => {
    const deptId = Number(bookingForm.department_id);
    const deptStaff = shownStaff.filter((s) => {
      if (s.is_active === false) return false;
      // Specialists book for themselves; a HOD also books their team, but only in the department they head
      if (isSpecialist && s.id !== ownStaffId && !headedDeptIds.includes(deptId)) return false;
      return staffWorksInDepartment(s, deptId);
    });

    if (!isBookingDateToday || adminOverrideAttendance) {
      return deptStaff.filter((s) => {
        const onLeave = leaves.some(
          (l) =>
            Number(l.staff_id) === s.id &&
            l.status === 'Approved' &&
            bookingForm.scheduled_date >= l.start_date &&
            bookingForm.scheduled_date <= l.end_date
        );
        return !onLeave;
      });
    }

    // Same-day: strictly specialists marked in_office
    return deptStaff.filter((s) => {
      const att = specialistAttendanceMap.get(s.id);
      return att && att.status === 'in_office';
    });
  }, [
    shownStaff,
    isSpecialist,
    ownStaffId,
    headedDeptIds,
    bookingForm.department_id,
    bookingForm.scheduled_date,
    isBookingDateToday,
    adminOverrideAttendance,
    leaves,
    specialistAttendanceMap
  ]);

  // Keep the selected patient and department within what this user may book
  useEffect(() => {
    setBookingForm((prev) => {
      const athlete_id = athletesList.some((a) => Number(a.id) === Number(prev.athlete_id))
        ? prev.athlete_id
        : Number(athletesList[0]?.id) || 0;
      const department_id =
        !isSpecialist || shownDepartments.some((d) => Number(d.id) === Number(prev.department_id))
          ? prev.department_id
          : Number(shownDepartments[0]?.id) || 0;
      return athlete_id === prev.athlete_id && department_id === prev.department_id
        ? prev
        : { ...prev, athlete_id, department_id };
    });
  }, [athletesList, shownDepartments, isSpecialist]);

  // Keep selected specialist in sync with eligible list
  useEffect(() => {
    if (eligibleSpecialistsForBooking.length > 0) {
      const exists = eligibleSpecialistsForBooking.some((s) => s.id === Number(bookingForm.staff_id));
      if (!exists) {
        setBookingForm((prev) => ({ ...prev, staff_id: eligibleSpecialistsForBooking[0].id }));
      }
    } else {
      setBookingForm((prev) => ({ ...prev, staff_id: 0 }));
    }
  }, [eligibleSpecialistsForBooking]);

  const attendanceRecordsForRules: StaffAttendanceRecord[] = useMemo(() => {
    const list: StaffAttendanceRecord[] = [];
    specialistAttendanceMap.forEach((val, staffId) => {
      list.push({
        id: staffId,
        staff_id: staffId,
        staff_name: '',
        date: val.date,
        clock_in: val.clock_in,
        clock_out: val.clock_out,
        total_hours: 0,
        status: val.status === 'out_of_office' ? ('out_of_office' as any) : 'Present',
        notes: val.status === 'out_of_office' ? (val.reason || 'Lunch Break') : (val.location || 'In Office')
      });
    });
    return list;
  }, [specialistAttendanceMap]);

  // Quick Register Modal State
  const [showQuickRegModal, setShowQuickRegModal] = useState(false);
  const [quickRegForm, setQuickRegForm] = useState({
    full_name: '',
    phone: '',
    sport_type: 'Athletics',
    gender: 'Male',
    category: 'Athlete',
    billing_category: 'Regular'
  });
  const [quickRegSubmitting, setQuickRegSubmitting] = useState(false);
  const [quickRegError, setQuickRegError] = useState<string | null>(null);

  const handleQuickRegister = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!quickRegForm.full_name.trim() || !quickRegForm.phone.trim()) {
      setQuickRegError('Patient name and phone number are required');
      return;
    }
    setQuickRegSubmitting(true);
    setQuickRegError(null);
    try {
      const res = await registerAthlete({
        full_name: quickRegForm.full_name,
        phone: quickRegForm.phone,
        sport_type: quickRegForm.sport_type,
        gender: quickRegForm.gender,
        category: quickRegForm.category,
        billing_category: quickRegForm.billing_category
      });
      if (res.success) {
        setAllAthletes((prev) => [res.record, ...prev]);
        setBookingForm((prev) => ({ ...prev, athlete_id: res.record.id }));
        setAthleteDropdownOpen(false);
        setAthleteSearchQuery('');
        setShowQuickRegModal(false);
        setActionNotice(`Registered and selected patient ${res.record.full_name} (${res.record.athlete_uid})`);
        setQuickRegForm({
          full_name: '',
          phone: '',
          sport_type: 'Athletics',
          gender: 'Male',
          category: 'Athlete',
          billing_category: 'Regular'
        });
      } else {
        setQuickRegError(res.message || 'Registration failed');
      }
    } catch (err: any) {
      setQuickRegError(err?.message || 'Error creating registration');
    } finally {
      setQuickRegSubmitting(false);
    }
  };

  useEffect(() => {
    if (!athleteDropdownOpen) return;
    const handleClickOutside = (event: MouseEvent) => {
      if (athleteDropdownRef.current && !athleteDropdownRef.current.contains(event.target as Node)) {
        setAthleteDropdownOpen(false);
      }
    };
    const handleEscape = (event: KeyboardEvent) => {
      if (event.key === 'Escape') setAthleteDropdownOpen(false);
    };
    document.addEventListener('mousedown', handleClickOutside);
    document.addEventListener('keydown', handleEscape);
    return () => {
      document.removeEventListener('mousedown', handleClickOutside);
      document.removeEventListener('keydown', handleEscape);
    };
  }, [athleteDropdownOpen]);

  const selectedAthleteForBooking = useMemo(
    () => athletesList.find((a) => Number(a.id) === Number(bookingForm.athlete_id)) || null,
    [athletesList, bookingForm.athlete_id]
  );

  const filteredAthletesForBooking = useMemo(() => {
    const q = athleteSearchQuery.trim().toLowerCase();
    if (!q) return athletesList;
    return athletesList.filter((a) => {
      const hay = `${a.full_name || ''} ${a.athlete_uid || ''} ${a.sport_type || ''} ${a.phone || ''} ${a.email || ''}`.toLowerCase();
      return hay.includes(q);
    });
  }, [athletesList, athleteSearchQuery]);

  const selectedBookingDept =
    shownDepartments.find((d) => d.id === Number(bookingForm.department_id)) || shownDepartments[0];

  const slotEvaluation = useMemo(() => {
    const deptName = selectedBookingDept?.name || 'Physiotherapy';
    return generateAvailableSlots({
      dateStr: bookingForm.scheduled_date,
      staffId: Number(bookingForm.staff_id),
      departmentName: deptName,
      sessionDurationMins: deptSessionDefaultDurationMinutes(deptName),
      sessions,
      holidays,
      openDates,
      leaves,
      attendance: attendanceRecordsForRules,
      requireActiveAttendance: !overrideSameDayCutoff,
      overrideSameDayCutoff
    });
  }, [
    bookingForm.scheduled_date,
    bookingForm.staff_id,
    selectedBookingDept,
    sessions,
    holidays,
    openDates,
    leaves,
    attendanceRecordsForRules,
    overrideSameDayCutoff
  ]);

  // Booking submit with legacy schedulingRules validation (5m Physio / 10m others, 41m cutoff, Sunday/leave/attendance guard)
  const handleBook = async (e: React.FormEvent) => {
    e.preventDefault();
    setBookingError(null);
    const dept = selectedBookingDept;
    if (!dept) {
      setBookingError('You are not assigned to a department yet. Ask IT Support to add one.');
      return;
    }
    const athlete = athletesList.find((a) => Number(a.id) === Number(bookingForm.athlete_id));
    if (!athlete) {
      setBookingError('Choose the patient for this appointment.');
      return;
    }
    const staff = eligibleSpecialistsForBooking.find(s => s.id === Number(bookingForm.staff_id));
    if (!staff) {
      setBookingError(`Choose a specialist who works in ${dept?.name || 'this department'} and is available on this date.`);
      return;
    }

    const validation = validateSlotBooking(
      {
        dateStr: bookingForm.scheduled_date,
        staffId: Number(staff?.id || bookingForm.staff_id),
        departmentName: dept?.name || 'Physiotherapy',
        sessionDurationMins: deptSessionDefaultDurationMinutes(dept?.name),
        sessions,
        holidays,
        openDates,
        leaves,
        attendance: attendanceRecordsForRules,
        requireActiveAttendance: !overrideSameDayCutoff,
        overrideSameDayCutoff
      },
      bookingForm.scheduled_time
    );

    if (!validation.ok) {
      setBookingError(validation.message || 'Selected slot is unavailable under department buffer rules.');
      return;
    }
    // Holidays may have changed since this page was opened
    const closed = await closedDayError(bookingForm.scheduled_date);
    if (closed) {
      setBookingError(closed);
      return;
    }

    const meetingLinkVal =
      bookingForm.appointment_type === 'Online'
        ? (bookingForm.meeting_link || 'https://meet.google.com/sixs-telehealth')
        : undefined;

    const dbRes = await apiInsertRecord<any>('session_allocations', {
      registration_id: athlete.id > 0 ? athlete.id : null,
      staff_id: staff.id > 0 ? staff.id : null,
      department_id: dept.id > 0 ? dept.id : null,
      scheduled_date: bookingForm.scheduled_date,
      scheduled_time: bookingForm.scheduled_time,
      session_type: bookingForm.session_type,
      appointment_type: bookingForm.appointment_type,
      meeting_platform: bookingForm.meeting_platform,
      meeting_link: meetingLinkVal || null,
      status: 'scheduled',
      notes: bookingForm.notes
    });
    if (isSupabaseConfigured && !dbRes.success) {
      setBookingError(`The appointment was not saved: ${dbRes.error || 'please try again.'}`);
      return;
    }

    const newSession: SessionAllocation = {
      id: dbRes.data?.id ?? Date.now(),
      registration_id: athlete.id,
      athlete_name: athlete.full_name,
      athlete_uid: athlete.athlete_uid,
      sport_type: athlete.sport_type,
      staff_id: staff.id,
      specialist_name: staff.full_name,
      department_id: dept.id,
      department_name: dept.name,
      scheduled_date: bookingForm.scheduled_date,
      scheduled_time: bookingForm.scheduled_time,
      session_type: bookingForm.session_type,
      appointment_type: bookingForm.appointment_type,
      meeting_platform: bookingForm.meeting_platform,
      meeting_link: meetingLinkVal,
      resource_name: bookingForm.resource_name,
      status: 'scheduled',
      notes: bookingForm.notes
    };

    if (athlete.id > 0) {
      saveWalkinWorkflowOverride(athlete.id, {
        allotted_department_id: dept.id,
        allotted_staff_id: staff.id,
        specialist_name: staff.full_name,
        referred_to_department: dept.name,
        appointment_date: bookingForm.scheduled_date,
        appointment_time: bookingForm.scheduled_time,
        appointment_status: 'Allotted',
        appointment_type: bookingForm.appointment_type,
        meeting_platform: bookingForm.appointment_type === 'Online' ? bookingForm.meeting_platform : undefined,
        meeting_link: meetingLinkVal,
      });
      await apiUpdateRecord('registrations', athlete.id, {
        allotted_department_id: dept.id,
        allotted_staff_id: staff.id,
        specialist_name: staff.full_name,
        referred_to_department: dept.name,
        appointment_date: bookingForm.scheduled_date,
        appointment_time: bookingForm.scheduled_time,
        appointment_status: 'Allotted',
      });
    }

    setSessions((prev) => [newSession, ...prev]);
    setBookingError(null);
    setShowBookModal(false);
  };

  // Quick book helper from clicking on calendar day
  const handleQuickBookOnDate = (dateStr: string, timeStr?: string) => {
    setBookingError(null);
    setBookingForm((prev) => ({
      ...prev,
      scheduled_date: dateStr,
      scheduled_time: timeStr || prev.scheduled_time || '10:00 AM',
    }));
    setShowBookModal(true);
  };

  // Group session submit
  const handleCreateGroupSession = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!groupForm.title) return;
    if (isSpecialist && (!ownStaff || !shownDepartments[0])) {
      setShowGroupModal(false);
      setActionNotice('You need a staff record and a department before you can schedule a squad session.');
      return;
    }
    setGroupError(null);
    const closed = await closedDayError(groupForm.scheduled_date);
    if (closed) {
      setGroupError(closed);
      return;
    }
    const leadName = ownStaff ? ownStaff.full_name : groupForm.coach_name;
    const leadId = ownStaff ? ownStaff.id : null;
    const groupDeptName = isSpecialist
      ? (shownDepartments.find((d) => d.name === groupForm.department_name) || shownDepartments[0]).name
      : groupForm.department_name;

    const dbGrp = await apiInsertRecord<any>('group_sessions', {
      title: groupForm.title,
      department_name: groupDeptName,
      lead_staff_name: leadName,
      ...(leadId ? { lead_staff_id: leadId } : {}),
      scheduled_date: groupForm.scheduled_date,
      scheduled_time: groupForm.scheduled_time,
      location: groupForm.location,
      athlete_names: groupForm.selected_athletes.join(', '),
      athlete_count: groupForm.selected_athletes.length,
      capacity: Number(groupForm.max_capacity),
      status: 'Scheduled'
    });

    if (isSupabaseConfigured && !dbGrp.success) {
      setGroupError(`The group session was not saved: ${dbGrp.error || 'please try again.'}`);
      return;
    }

    const newGrp: GroupSession = {
      id: dbGrp.data?.id ?? Date.now(),
      title: groupForm.title,
      coach_name: leadName,
      lead_staff_id: leadId,
      department_name: groupDeptName,
      scheduled_date: groupForm.scheduled_date,
      scheduled_time: groupForm.scheduled_time,
      location: groupForm.location,
      athletes: groupForm.selected_athletes,
      max_capacity: Number(groupForm.max_capacity),
      status: 'Scheduled'
    };

    setAllGroupSessions((prev) => [...prev, newGrp]);
    setShowGroupModal(false);
  };

  const showStatus = (id: number, status: SessionAllocation['status']) => {
    setSessions((prev) => prev.map((s) => (s.id === id ? { ...s, status } : s)));
    setSelectedSession((prev) => (prev && prev.id === id ? { ...prev, status } : prev));
  };

  /** Returns an error message, or null when the appointment is cancelled. */
  const handleCancelSession = async (id: number, reason: string): Promise<string | null> => {
    if (isSupabaseConfigured) {
      const { error } = await cancelAppointment(id, reason);
      if (error) return error;
    }
    setActionNotice(null);
    showStatus(id, 'cancelled');
    return null;
  };

  const handleUpdateStatus = async (id: number, newStatus: 'in_progress' | 'completed') => {
    setActionNotice(null);
    if (selectedSession?.id === id && selectedSession.status === 'cancelled') {
      setActionNotice('A cancelled appointment cannot be reopened. Please book a new one.');
      return;
    }
    const saved = await apiUpdateRecord('session_allocations', id, { status: newStatus });
    if (isSupabaseConfigured && (!saved.success || saved.updatedCount === 0)) {
      setActionNotice(`The status was not saved: ${saved.error || 'please refresh and try again'}`);
      return;
    }
    showStatus(id, newStatus);
  };

  // Compute month cells for Month View (Sunday - Saturday)
  const getMonthDaysMatrix = () => {
    const firstDayOfMonth = new Date(year, month, 1).getDay(); // 0 is Sun
    const totalDaysInMonth = new Date(year, month + 1, 0).getDate();
    const daysInPrevMonth = new Date(year, month, 0).getDate();

    const cells: { dateStr: string; dayNum: number; isCurrentMonth: boolean; isToday: boolean }[] = [];

    // Leading prev month days
    for (let i = firstDayOfMonth - 1; i >= 0; i--) {
      const dNum = daysInPrevMonth - i;
      const prevD = new Date(year, month - 1, dNum);
      cells.push({
        dateStr: formatDateYMD(prevD),
        dayNum: dNum,
        isCurrentMonth: false,
        isToday: formatDateYMD(prevD) === todayYmd
      });
    }

    // Current month days
    for (let d = 1; d <= totalDaysInMonth; d++) {
      const curD = new Date(year, month, d);
      const dStr = formatDateYMD(curD);
      cells.push({
        dateStr: dStr,
        dayNum: d,
        isCurrentMonth: true,
        isToday: dStr === todayYmd
      });
    }

    // Trailing next month days (to complete grid of 35 or 42)
    const totalCells = cells.length <= 35 ? 35 : 42;
    const remaining = totalCells - cells.length;
    for (let n = 1; n <= remaining; n++) {
      const nextD = new Date(year, month + 1, n);
      cells.push({
        dateStr: formatDateYMD(nextD),
        dayNum: n,
        isCurrentMonth: false,
        isToday: formatDateYMD(nextD) === todayYmd
      });
    }

    return cells;
  };

  const monthMatrix = getMonthDaysMatrix();

  // Distinct In-Person (Emerald) vs Online (Violet) palette matching Scheduler legend
  const getSessionColorStyles = (session: SessionAllocation) => {
    if (session.status === 'cancelled') {
      return {
        bg: 'bg-rose-50 hover:bg-rose-100 border-rose-300 text-rose-800 line-through opacity-80',
        dot: 'bg-rose-500',
        badge: 'bg-rose-100 text-rose-700',
        modeBadge: 'bg-rose-100 text-rose-700 border-rose-200'
      };
    }
    if (session.status === 'completed') {
      return {
        bg: 'bg-slate-100 hover:bg-slate-200 border-slate-300 text-slate-800',
        dot: 'bg-slate-500',
        badge: 'bg-slate-200 text-slate-700',
        modeBadge: isOnlineSession(session)
          ? 'bg-violet-100 text-violet-800 border-violet-200'
          : 'bg-emerald-100 text-emerald-800 border-emerald-200'
      };
    }
    if (isOnlineSession(session)) {
      return {
        bg: session.status === 'in_progress'
          ? 'bg-violet-100 hover:bg-violet-200 border-violet-400 text-violet-950 ring-1 ring-violet-400'
          : 'bg-violet-50 hover:bg-violet-100 border-violet-300 text-violet-950',
        dot: session.status === 'in_progress' ? 'bg-violet-600 animate-ping' : 'bg-violet-600',
        badge: 'bg-violet-100 text-violet-800',
        modeBadge: 'bg-violet-100 text-violet-800 border-violet-300'
      };
    }
    return {
      bg: session.status === 'in_progress'
        ? 'bg-emerald-100 hover:bg-emerald-200 border-emerald-400 text-emerald-950 ring-1 ring-emerald-400'
        : 'bg-emerald-50 hover:bg-emerald-100 border-emerald-300 text-emerald-950',
      dot: session.status === 'in_progress' ? 'bg-emerald-600 animate-ping' : 'bg-emerald-600',
      badge: 'bg-emerald-100 text-emerald-800',
      modeBadge: 'bg-emerald-100 text-emerald-800 border-emerald-300'
    };
  };

  // Distinct rooms for filter
  const roomOptions = [
    'Physio Bay 1',
    'Physio Bay 2',
    'Motion Capture Lab',
    'Biomechanics Lab',
    'S&C Floor',
    'Nutrition Consultation Room',
    'Psychology Room',
    'Sports Medicine Clinic',
    'Telehealth Suite'
  ];

  const timeGridHours = [
    '08:00 AM', '09:00 AM', '10:00 AM', '11:00 AM', 
    '12:00 PM', '01:00 PM', '02:00 PM', '03:00 PM', 
    '04:00 PM', '05:00 PM', '06:00 PM', '07:00 PM'
  ];

  return (
    <div className="space-y-4">
      {/* ------------------------------------------------------------- */}
      {/* 1. TOP HEADER & CALENDAR ACTION BAR (Matching Legacy PHP)      */}
      {/* ------------------------------------------------------------- */}
      <div className="bg-white/95 backdrop-blur-2xl rounded-2xl border border-slate-200/80 p-4 sm:p-5 shadow-xs flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        {/* Left: View Period & Navigation Arrows */}
        <div className="flex flex-wrap items-center gap-3 sm:gap-4">
          <div className="flex items-center bg-slate-100/90 rounded-xl p-1 border border-slate-200/80 shadow-2xs">
            <button
              onClick={handlePrev}
              className="w-8 h-8 rounded-lg bg-white hover:bg-slate-50 text-slate-700 flex items-center justify-center border border-slate-200/60 shadow-2xs transition active:scale-95"
              title="Previous"
            >
              <ChevronLeft className="w-4 h-4" />
            </button>
            <button
              onClick={handleToday}
              className="px-3 h-8 text-xs font-black text-slate-700 hover:text-blue-600 transition"
              title={`Jump to Today (${todayYmd})`}
            >
              Today
            </button>
            <button
              onClick={handleNext}
              className="w-8 h-8 rounded-lg bg-white hover:bg-slate-50 text-slate-700 flex items-center justify-center border border-slate-200/60 shadow-2xs transition active:scale-95"
              title="Next"
            >
              <ChevronRight className="w-4 h-4" />
            </button>
          </div>

          <h2 className="text-lg sm:text-xl font-black text-slate-900 tracking-tight flex items-center gap-2">
            <CalendarIcon className="w-5 h-5 text-blue-600 shrink-0" />
            <span>{getCalendarTitle()}</span>
          </h2>
        </div>

        {/* Center/Right: View Switchers & Action Buttons */}
        <div className="flex flex-wrap items-center gap-2.5 sm:gap-3">
          {/* View Mode Switcher (Month | Week | Day | Roster) */}
          <div className="inline-flex bg-slate-100/90 border border-slate-200/80 rounded-xl p-1 shadow-2xs text-xs font-black">
            <button
              onClick={() => setViewMode('month')}
              className={`px-3 py-1.5 rounded-lg transition ${
                viewMode === 'month'
                  ? 'bg-blue-600 text-white shadow-xs'
                  : 'text-slate-600 hover:text-slate-900 hover:bg-white/60'
              }`}
            >
              Month
            </button>
            <button
              onClick={() => setViewMode('week')}
              className={`px-3 py-1.5 rounded-lg transition ${
                viewMode === 'week'
                  ? 'bg-blue-600 text-white shadow-xs'
                  : 'text-slate-600 hover:text-slate-900 hover:bg-white/60'
              }`}
            >
              Week
            </button>
            <button
              onClick={() => setViewMode('day')}
              className={`px-3 py-1.5 rounded-lg transition ${
                viewMode === 'day'
                  ? 'bg-blue-600 text-white shadow-xs'
                  : 'text-slate-600 hover:text-slate-900 hover:bg-white/60'
              }`}
            >
              Day
            </button>
            <button
              onClick={() => setViewMode('roster')}
              className={`px-3 py-1.5 rounded-lg transition ${
                viewMode === 'roster'
                  ? 'bg-blue-600 text-white shadow-xs'
                  : 'text-slate-600 hover:text-slate-900 hover:bg-white/60'
              }`}
            >
              Roster
            </button>
          </div>

          {/* Action: Squad Session */}
          <button
            onClick={() => setShowGroupModal(true)}
            className="px-3.5 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-bold transition flex items-center gap-1.5 border border-slate-200/80"
          >
            <Users className="w-3.5 h-3.5 text-blue-600" />
            <span className="hidden sm:inline">+ Squad</span>
          </button>

          {/* Action: Book Consultation */}
          <button
            onClick={() => setShowBookModal(true)}
            className="px-4 py-2 bg-[#005af5] hover:bg-blue-700 text-white rounded-xl text-xs font-bold shadow-xs hover:shadow-md transition flex items-center gap-1.5 active:scale-95"
          >
            <Plus className="w-4 h-4" />
            <span>Book Consultation</span>
          </button>
        </div>
      </div>

      {/* ------------------------------------------------------------- */}
      {/* 2. COMPACT FILTER & CONTROLS BAR (Legacy PHP central_scheduler)*/}
      {/* ------------------------------------------------------------- */}
      <div className="bg-white/90 backdrop-blur-xl border border-slate-200/80 rounded-2xl p-3 sm:p-3.5 shadow-2xs flex flex-wrap items-center justify-between gap-3 text-xs">
        <div className="flex flex-wrap items-center gap-2.5 sm:gap-3 w-full sm:w-auto">
          {/* Department Filter */}
          <div className="flex items-center gap-1.5">
            <label className="text-[10px] font-black uppercase text-slate-400 tracking-wider">Dept:</label>
            <select
              value={departmentFilter}
              onChange={(e) => setDepartmentFilter(e.target.value)}
              className="bg-slate-50 border border-slate-200 rounded-xl px-2.5 py-1.5 font-bold text-slate-700 outline-none hover:bg-white transition cursor-pointer"
            >
              <option value="All">{isSpecialist ? 'All My Departments' : 'All Departments'}</option>
              {shownDepartments.map(d => (
                <option key={d.id} value={d.name}>{d.name}</option>
              ))}
            </select>
          </div>

          {/* Specialist Filter */}
          <div className="flex items-center gap-1.5">
            <label className="text-[10px] font-black uppercase text-slate-400 tracking-wider">Specialist:</label>
            <select
              value={specialistFilter}
              onChange={(e) => setSpecialistFilter(e.target.value)}
              className="bg-slate-50 border border-slate-200 rounded-xl px-2.5 py-1.5 font-bold text-slate-700 outline-none hover:bg-white transition cursor-pointer"
            >
              <option value="All">All Specialists</option>
              {shownStaff.map(s => (
                <option key={s.id} value={s.full_name}>{s.full_name} ({s.department_name?.split('&')[0].trim()})</option>
              ))}
            </select>
          </div>

          {/* Room Filter */}
          <div className="flex items-center gap-1.5">
            <label className="text-[10px] font-black uppercase text-slate-400 tracking-wider">Room:</label>
            <select
              value={resourceFilter}
              onChange={(e) => setResourceFilter(e.target.value)}
              className="bg-slate-50 border border-slate-200 rounded-xl px-2.5 py-1.5 font-bold text-slate-700 outline-none hover:bg-white transition cursor-pointer"
            >
              <option value="All">All Facilities / Bays</option>
              {roomOptions.map((r, i) => (
                <option key={i} value={r}>{r}</option>
              ))}
            </select>
          </div>

          {/* Status Filter */}
          <div className="flex items-center gap-1.5">
            <label className="text-[10px] font-black uppercase text-slate-400 tracking-wider">Status:</label>
            <select
              value={statusFilter}
              onChange={(e) => setStatusFilter(e.target.value)}
              className="bg-slate-50 border border-slate-200 rounded-xl px-2.5 py-1.5 font-bold text-slate-700 outline-none hover:bg-white transition cursor-pointer"
            >
              <option value="All">All Statuses</option>
              <option value="scheduled">Scheduled</option>
              <option value="in_progress">In Progress</option>
              <option value="completed">Completed</option>
              <option value="cancelled">Cancelled</option>
            </select>
          </div>

          {/* Mode Filter (In-Person vs Online) */}
          <div className="flex items-center gap-1.5">
            <label className="text-[10px] font-black uppercase text-slate-400 tracking-wider">Mode:</label>
            <select
              value={modeFilter}
              onChange={(e) => setModeFilter(e.target.value as 'All' | 'In-Person' | 'Online')}
              className="bg-slate-50 border border-slate-200 rounded-xl px-2.5 py-1.5 font-bold text-slate-700 outline-none hover:bg-white transition cursor-pointer"
            >
              <option value="All">All Modes</option>
              <option value="In-Person">In-Person</option>
              <option value="Online">Online (Video Call)</option>
            </select>
          </div>

          {/* Clear Filters */}
          {hasActiveFilters && (
            <button
              onClick={clearFilters}
              className="px-2.5 py-1.5 rounded-xl text-[11px] font-bold text-rose-600 bg-rose-50 hover:bg-rose-100 transition flex items-center gap-1"
            >
              <X className="w-3.5 h-3.5" /> Clear
            </button>
          )}
        </div>

        {/* Right Search Input */}
        <div className="relative w-full sm:w-56">
          <Search className="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
          <input
            type="text"
            placeholder="Search patient, doc, sport..."
            value={searchQuery}
            onChange={(e) => setSearchQuery(e.target.value)}
            className="w-full pl-8 pr-3 py-1.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-700 outline-none focus:bg-white transition"
          />
        </div>
      </div>

      {/* ------------------------------------------------------------- */}
      {/* 3. LEGEND BAR (Distinct In-Person vs Online + Group/States)   */}
      {/* ------------------------------------------------------------- */}
      <div className="flex flex-wrap items-center justify-between gap-2 px-3 py-1.5 text-3xs font-bold text-slate-500 bg-white/60 backdrop-blur-md rounded-xl border border-slate-200/60">
        <div className="flex flex-wrap items-center gap-3">
          <span className="uppercase text-slate-400 tracking-wider">Legend:</span>
          <span className="inline-flex items-center gap-1.5 text-emerald-700">
            <span className="w-2.5 h-2.5 rounded-full bg-emerald-600" />
            <span>In-Person Visit</span>
          </span>
          <span className="inline-flex items-center gap-1.5 text-violet-700">
            <span className="w-2.5 h-2.5 rounded-full bg-violet-600" />
            <span>Online (Video Call)</span>
          </span>
          <span className="inline-flex items-center gap-1.5 text-amber-700">
            <span className="w-2.5 h-2.5 rounded-full bg-amber-600" />
            <span>Squad / Group</span>
          </span>
          <span className="inline-flex items-center gap-1.5 text-slate-600">
            <span className="w-2.5 h-2.5 rounded-full bg-slate-500" />
            <span>Completed</span>
          </span>
          <span className="inline-flex items-center gap-1.5 text-rose-600">
            <span className="w-2.5 h-2.5 rounded-full bg-rose-500" />
            <span>Cancelled</span>
          </span>
        </div>

        <span className="text-slate-400">
          Showing <strong className="text-slate-800">{filteredSessions.length}</strong> active consultations
        </span>
      </div>

      {/* Today's Appointments Quick Summary (shown in Month/Week views) */}
      {(viewMode === 'month' || viewMode === 'week') && (() => {
        const todaysList = filteredSessions
          .filter((s) => s.scheduled_date === todayYmd)
          .sort((a, b) => parseTimeToMinutes(a.scheduled_time) - parseTimeToMinutes(b.scheduled_time));
        const todaysGroups = groupSessions.filter((g) => g.scheduled_date === todayYmd);
        return (
          <div className="bg-blue-50/80 border border-blue-200 rounded-2xl px-4 py-2.5 flex flex-wrap items-center justify-between gap-2 text-xs">
            <div className="flex items-center gap-2 flex-wrap">
              <span className="inline-flex items-center gap-1.5 font-black text-blue-900">
                <CalendarIcon className="w-4 h-4 text-blue-600" />
                Today ({todayYmd}):
              </span>
              <span className="font-bold text-blue-700">
                {todaysList.length} appointment{todaysList.length === 1 ? '' : 's'}
                {todaysGroups.length > 0 ? ` · ${todaysGroups.length} squad` : ''}
              </span>
              {todaysList.slice(0, 4).map((ts) => {
                const tsOnline = isOnlineSession(ts);
                return (
                  <button
                    key={`today-chip-${ts.id}`}
                    type="button"
                    onClick={() => setSelectedSession(ts)}
                    className={`px-2 py-0.5 rounded-lg border text-[11px] font-bold transition flex items-center gap-1 ${
                      tsOnline
                        ? 'bg-violet-50 border-violet-300 text-violet-900 hover:bg-violet-100'
                        : 'bg-emerald-50 border-emerald-300 text-emerald-900 hover:bg-emerald-100'
                    }`}
                  >
                    <span className={`w-1.5 h-1.5 rounded-full ${tsOnline ? 'bg-violet-600' : 'bg-emerald-600'}`} />
                    {ts.scheduled_time} · {ts.athlete_name} → {ts.specialist_name}
                  </button>
                );
              })}
              {todaysList.length > 4 && (
                <button
                  type="button"
                  onClick={() =>
                    setDayOverflowModal({
                      dateStr: todayYmd,
                      title: `All Appointments Today (${todayYmd})`,
                      sessions: todaysList,
                      groups: todaysGroups,
                    })
                  }
                  className="px-2 py-0.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-[11px] font-black inline-flex items-center gap-0.5"
                >
                  <Plus className="w-3 h-3" /> {todaysList.length - 4} more
                </button>
              )}
            </div>
            <button
              type="button"
              onClick={() => {
                setCurrentDate(new Date());
                setViewMode('day');
              }}
              className="px-3 py-1 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-black text-[11px] transition shrink-0"
            >
              View Today&apos;s Day Timeline &rarr;
            </button>
          </div>
        );
      })()}

      {/* ------------------------------------------------------------- */}
      {/* 4. VIEW 1: MONTH CALENDAR GRID                                */}
      {/* ------------------------------------------------------------- */}
      {viewMode === 'month' && (
        <div className="bg-white rounded-2xl border border-slate-200/90 shadow-xs overflow-hidden">
          {/* Weekday Column Headers (Sun – Sat) */}
          <div className="grid grid-cols-7 border-b border-slate-200 bg-slate-50/90 text-center text-xs font-black text-slate-600 uppercase tracking-wider py-2.5">
            {dayNamesShort.map((day, idx) => (
              <div key={idx} className={idx === 0 || idx === 6 ? 'text-blue-600' : ''}>
                {day}
              </div>
            ))}
          </div>

          {/* 35 or 42 Days Matrix */}
          <div className="grid grid-cols-7 divide-x divide-y divide-slate-100">
            {monthMatrix.map((cell, idx) => {
              const daySessions = filteredSessions
                .filter(s => s.scheduled_date === cell.dateStr)
                .sort((a, b) => parseTimeToMinutes(a.scheduled_time) - parseTimeToMinutes(b.scheduled_time));
              const dayGroups = groupSessions.filter(g => g.scheduled_date === cell.dateStr);
              const totalCount = dayGroups.length + daySessions.length;
              const visibleGroupSlots = dayGroups.slice(0, daySessions.length > 0 ? 1 : 2);
              const remainingSlotsForSessions = Math.max(0, 2 - visibleGroupSlots.length);
              const visibleSessions = daySessions.slice(0, remainingSlotsForSessions);
              const overflowCount = totalCount - (visibleGroupSlots.length + visibleSessions.length);

              return (
                <div
                  key={idx}
                  onClick={(e) => {
                    // Only trigger if clicked on the cell background, not an appointment chip
                    if (e.target === e.currentTarget) {
                      handleQuickBookOnDate(cell.dateStr);
                    }
                  }}
                  className={`min-h-[120px] sm:min-h-[138px] p-1.5 sm:p-2 flex flex-col justify-between transition group relative ${
                    cell.isCurrentMonth ? 'bg-white hover:bg-slate-50/60' : 'bg-slate-50/40 text-slate-400'
                  } ${cell.isToday ? 'bg-blue-50/40 ring-1 ring-inset ring-blue-500/30' : ''}`}
                >
                  {/* Top: Day Number + Today Badge + Quick Book '+' Button */}
                  <div className="flex items-center justify-between mb-1.5">
                    <div className="flex items-center gap-1.5">
                      {cell.isToday ? (
                        <span className="w-6 h-6 rounded-full bg-blue-600 text-white font-black text-xs flex items-center justify-center shadow-xs">
                          {cell.dayNum}
                        </span>
                      ) : (
                        <span className={`text-xs font-black ${cell.isCurrentMonth ? 'text-slate-800' : 'text-slate-400'}`}>
                          {cell.dayNum}
                        </span>
                      )}
                      {cell.isToday && (
                        <span className="hidden sm:inline text-[9px] uppercase font-black tracking-wider text-blue-600 bg-blue-100/70 px-1.5 py-0.5 rounded">
                          Today
                        </span>
                      )}
                    </div>

                    {/* Quick '+' Book button on hover */}
                    <button
                      type="button"
                      onClick={() => handleQuickBookOnDate(cell.dateStr)}
                      className="opacity-0 group-hover:opacity-100 w-5 h-5 rounded bg-blue-100 text-blue-600 hover:bg-blue-600 hover:text-white flex items-center justify-center transition shadow-2xs"
                      title={`Book consultation on ${cell.dateStr}`}
                    >
                      <Plus className="w-3 h-3" />
                    </button>
                  </div>

                  {/* Middle: Appointment & Group Session Badges */}
                  <div className="space-y-1 flex-1">
                    {/* Group Sessions on this day */}
                    {visibleGroupSlots.map((grp) => (
                      <div
                        key={`grp-${grp.id}`}
                        onClick={(e) => {
                          e.stopPropagation();
                          setDayOverflowModal({
                            dateStr: cell.dateStr,
                            title: `Appointments & Squads — ${cell.dateStr}`,
                            sessions: daySessions,
                            groups: dayGroups,
                          });
                        }}
                        className="px-1.5 py-1 rounded-lg text-3xs font-extrabold bg-amber-50 text-amber-900 border border-amber-200/90 truncate cursor-pointer hover:bg-amber-100 transition flex items-center gap-1"
                        title={`Squad: ${grp.title} (${grp.coach_name})`}
                      >
                        <Users className="w-2.5 h-2.5 text-amber-600 shrink-0" />
                        <span className="font-mono text-[9px]">{grp.scheduled_time}</span>
                        <span className="truncate">{grp.title}</span>
                      </div>
                    ))}

                    {/* Individual Consultations on this day (Emerald = In-Person, Violet = Online) */}
                    {visibleSessions.map((sess) => {
                      const colors = getSessionColorStyles(sess);
                      const isOnline = isOnlineSession(sess);
                      const attendedBy = getAttendedSpecialistName(sess);
                      const shortTime = String(sess.scheduled_time || '')
                        .replace(/(\d{1,2}:\d{2}):\d{2}/, '$1')
                        .replace(':00 ', ' ');
                      return (
                        <div
                          key={`sess-${sess.id}`}
                          onClick={(e) => {
                            e.stopPropagation();
                            setSelectedSession(sess);
                          }}
                          className={`px-1.5 py-1 rounded-lg text-3xs font-bold border transition cursor-pointer shadow-2xs space-y-0.5 ${colors.bg}`}
                          title={`${sess.athlete_name} · ${sess.scheduled_time} (${isOnline ? 'Online' : 'In-Person'}) · Given to: ${sess.specialist_name}${attendedBy ? ` · Attended by: ${attendedBy}` : ''}`}
                        >
                          <div className="flex items-center justify-between gap-1">
                            <div className="flex items-center gap-1 min-w-0">
                              <span className={`w-1.5 h-1.5 rounded-full shrink-0 ${colors.dot}`} />
                              <span className="font-mono text-[9px] font-extrabold shrink-0 text-slate-600">
                                {shortTime}
                              </span>
                              <span className="truncate font-black text-slate-900">
                                {sess.athlete_name}
                              </span>
                            </div>
                            {isOnline ? (
                              <Video className="w-2.5 h-2.5 text-violet-700 shrink-0" />
                            ) : (
                              <Building2 className="w-2.5 h-2.5 text-emerald-700 shrink-0" />
                            )}
                          </div>
                          <p className="text-[9px] font-bold text-slate-600 truncate pl-2.5 leading-tight">
                            → {sess.specialist_name}
                            {attendedBy && attendedBy !== sess.specialist_name ? ` (Att: ${attendedBy})` : ''}
                          </p>
                        </div>
                      );
                    })}

                    {overflowCount > 0 && (
                      <button
                        type="button"
                        onClick={(e) => {
                          e.stopPropagation();
                          setDayOverflowModal({
                            dateStr: cell.dateStr,
                            title: `All Appointments on ${cell.dateStr} (${totalCount})`,
                            sessions: daySessions,
                            groups: dayGroups,
                          });
                        }}
                        className="w-full px-2 py-1 rounded-lg bg-slate-100 hover:bg-blue-600 text-slate-700 hover:text-white border border-slate-200 text-[10px] font-black transition inline-flex items-center justify-center gap-1"
                        title={`View all ${totalCount} appointments on ${cell.dateStr}`}
                      >
                        <Plus className="w-3 h-3" />
                        <span>{overflowCount} more (View all {totalCount})</span>
                      </button>
                    )}
                  </div>
                </div>
              );
            })}
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* 5. VIEW 2: WEEK TIMELINE GRID                                 */}
      {/* ------------------------------------------------------------- */}
      {viewMode === 'week' && (
        <div className="bg-white rounded-2xl border border-slate-200/90 shadow-xs overflow-hidden">
          {/* Week Header */}
          <div className="grid grid-cols-8 border-b border-slate-200 bg-slate-50 text-center text-xs font-black text-slate-700 divide-x divide-slate-200">
            <div className="py-3 text-slate-400 font-bold uppercase text-[10px]">Time</div>
            {getWeekDays(currentDate).map((dayD, idx) => {
              const dStr = formatDateYMD(dayD);
              const isToday = dStr === todayYmd;
              return (
                <div key={idx} className={`py-2 px-1 ${isToday ? 'bg-blue-50 text-blue-700' : ''}`}>
                  <p className="uppercase text-[10px] tracking-wider text-slate-400">{dayNamesShort[dayD.getDay()]}</p>
                  <p className="text-sm font-black">{dayD.getDate()}</p>
                </div>
              );
            })}
          </div>

          {/* Timegrid Rows */}
          <div className="divide-y divide-slate-100 max-h-[600px] overflow-y-auto custom-scrollbar">
            {timeGridHours.map((hourStr, hIdx) => (
              <div key={hIdx} className="grid grid-cols-8 divide-x divide-slate-100 min-h-[58px]">
                {/* Time Label */}
                <div className="p-2 text-right text-3xs font-mono font-bold text-slate-400 bg-slate-50/50">
                  {hourStr}
                </div>

                {/* 7 Days for this hour */}
                {getWeekDays(currentDate).map((dayD, dIdx) => {
                  const dStr = formatDateYMD(dayD);
                  const gridHourMins = parseTimeToMinutes(hourStr);
                  const gridHour = gridHourMins >= 0 ? Math.floor(gridHourMins / 60) : -1;

                  const slotSessions = filteredSessions
                    .filter(s => {
                      if (s.scheduled_date !== dStr) return false;
                      const sessMins = parseTimeToMinutes(s.scheduled_time);
                      if (sessMins >= 0 && gridHour >= 0) {
                        return Math.floor(sessMins / 60) === gridHour;
                      }
                      return false;
                    })
                    .sort((a, b) => parseTimeToMinutes(a.scheduled_time) - parseTimeToMinutes(b.scheduled_time));

                  return (
                    <div
                      key={dIdx}
                      onClick={() => handleQuickBookOnDate(dStr, hourStr)}
                      className="p-1 hover:bg-slate-50/80 transition relative cursor-pointer group"
                    >
                      {slotSessions.slice(0, 2).map(sess => {
                        const colors = getSessionColorStyles(sess);
                        const isOnline = isOnlineSession(sess);
                        const attendedBy = getAttendedSpecialistName(sess);
                        return (
                          <div
                            key={sess.id}
                            onClick={(e) => {
                              e.stopPropagation();
                              setSelectedSession(sess);
                            }}
                            className={`p-1.5 rounded-xl border text-3xs font-bold shadow-2xs mb-1 cursor-pointer transition ${colors.bg}`}
                          >
                            <div className="flex items-center justify-between gap-1">
                              <p className="font-black text-slate-900 truncate">{sess.athlete_name}</p>
                              <span className={`px-1 py-0.5 rounded text-[8px] font-black uppercase border ${colors.modeBadge}`}>
                                {isOnline ? 'Online' : 'In-Person'}
                              </span>
                            </div>
                            <p className="text-[10px] text-slate-600 truncate">
                              Given to: {sess.specialist_name}
                            </p>
                            {attendedBy && (
                              <p className="text-[9px] font-bold text-slate-700 truncate">
                                Attended by: {attendedBy}
                              </p>
                            )}
                          </div>
                        );
                      })}
                      {slotSessions.length > 2 && (
                        <button
                          type="button"
                          onClick={(e) => {
                            e.stopPropagation();
                            setDayOverflowModal({
                              dateStr: dStr,
                              title: `${dStr} · ${hourStr} (${slotSessions.length} appointments)`,
                              sessions: slotSessions,
                              groups: [],
                            });
                          }}
                          className="w-full py-0.5 rounded-lg bg-slate-100 hover:bg-blue-600 text-slate-700 hover:text-white border border-slate-200 text-[10px] font-black inline-flex items-center justify-center gap-0.5 transition"
                        >
                          <Plus className="w-3 h-3" /> {slotSessions.length - 2} more
                        </button>
                      )}
                    </div>
                  );
                })}
              </div>
            ))}
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* 6. VIEW 3: DAY VIEW                                           */}
      {/* ------------------------------------------------------------- */}
      {viewMode === 'day' && (
        <div className="bg-white rounded-2xl border border-slate-200/90 shadow-xs p-5 space-y-4">
          <div className="flex items-center justify-between border-b border-slate-100 pb-3">
            <div>
              <h3 className="font-extrabold text-slate-900 text-base">
                Daily Consultation Timeline
              </h3>
              <p className="text-2xs text-slate-400 mt-0.5">
                {dayNamesFull[currentDate.getDay()]}, {monthNames[month]} {currentDate.getDate()}, {year}
              </p>
            </div>
            <button
              onClick={() => handleQuickBookOnDate(formatDateYMD(currentDate))}
              className="px-3 py-1.5 bg-blue-600 text-white rounded-xl text-xs font-bold hover:bg-blue-700 transition"
            >
              + Book Consultation
            </button>
          </div>

          {/* Hourly listing for current day */}
          <div className="space-y-2">
            {filteredSessions.filter(s => s.scheduled_date === formatDateYMD(currentDate)).length === 0 ? (
              <div className="py-16 text-center text-slate-400">
                <CalendarIcon className="w-10 h-10 mx-auto text-slate-300 mb-2" />
                <p className="font-bold text-slate-700">No appointments scheduled for this day</p>
                <p className="text-xs text-slate-400 mt-1">Click "+ Book Consultation" above to add an appointment.</p>
              </div>
            ) : (
              filteredSessions
                .filter(s => s.scheduled_date === formatDateYMD(currentDate))
                .sort((a, b) => parseTimeToMinutes(a.scheduled_time) - parseTimeToMinutes(b.scheduled_time))
                .map((sess) => {
                  const colors = getSessionColorStyles(sess);
                  return (
                    <div
                      key={sess.id}
                      onClick={() => setSelectedSession(sess)}
                      className={`p-4 rounded-2xl border transition cursor-pointer hover:shadow-md flex flex-col sm:flex-row sm:items-center justify-between gap-4 ${colors.bg}`}
                    >
                      <div className="flex items-center gap-4">
                        <div className="text-center shrink-0 w-20">
                          <span className="text-sm font-black font-mono text-slate-900 block">{sess.scheduled_time}</span>
                          <span className={`text-3xs uppercase font-extrabold px-2 py-0.5 rounded-full inline-block mt-1 ${colors.badge}`}>
                            {sess.status}
                          </span>
                        </div>

                        <div className="h-10 w-px bg-slate-200/80 hidden sm:block" />

                        <div>
                          <div className="flex items-center gap-2 flex-wrap">
                            <h4 className="font-extrabold text-sm text-slate-900 flex items-center gap-2">
                              <span>{sess.athlete_name}</span>
                              {sess.athlete_uid && (
                                <span className="text-3xs font-mono font-normal text-slate-400">({sess.athlete_uid})</span>
                              )}
                            </h4>
                            <span
                              className={`inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-black border ${colors.modeBadge}`}
                            >
                              {isOnlineSession(sess) ? <Video className="w-3 h-3" /> : <Building2 className="w-3 h-3" />}
                              {isOnlineSession(sess) ? 'Online' : 'In-Person'}
                            </span>
                          </div>
                          <p className="text-xs text-slate-600 font-medium">{sess.department_name} · {sess.session_type}</p>
                          <p className="text-3xs font-bold mt-0.5 flex flex-wrap gap-2">
                            <span className="text-blue-700">Given to: {sess.specialist_name}</span>
                            {(() => {
                              const att = getAttendedSpecialistName(sess);
                              return att ? (
                                <span className="text-emerald-700">· Attended by: {att}</span>
                              ) : null;
                            })()}
                            <span className="text-slate-500">· Bay: {sess.resource_name || 'General Clinic'}</span>
                          </p>
                        </div>
                      </div>

                      <div className="flex items-center gap-2 shrink-0">
                        {sess.appointment_type === 'Online' && (
                          <a
                            href={sess.meeting_link || 'https://meet.google.com'}
                            target="_blank"
                            rel="noreferrer"
                            onClick={(e) => e.stopPropagation()}
                            className="px-3 py-1.5 bg-purple-600 text-white rounded-xl text-xs font-bold hover:bg-purple-700 transition flex items-center gap-1.5"
                          >
                            <Video className="w-3.5 h-3.5" /> Join Meet
                          </a>
                        )}
                        <button
                          onClick={(e) => {
                            e.stopPropagation();
                            setSelectedSession(sess);
                          }}
                          className="px-3 py-1.5 bg-white border border-slate-200 text-slate-700 rounded-xl text-xs font-bold hover:bg-slate-50 transition"
                        >
                          View Details
                        </button>
                      </div>
                    </div>
                  );
                })
            )}
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* 7. VIEW 4: ROSTER TABULAR VIEW (Matching existing list)        */}
      {/* ------------------------------------------------------------- */}
      {viewMode === 'roster' && (
        <div className="space-y-4">
          {/* Sub-tabs */}
          <div className="inline-flex bg-white/90 backdrop-blur-2xl border border-white/50 rounded-xl p-1 gap-1 shadow-xs">
            <button
              onClick={() => setRosterTab('individual')}
              className={`px-4 py-2 rounded-lg text-xs font-bold uppercase tracking-wider transition flex items-center gap-2 ${
                rosterTab === 'individual' ? 'bg-[#005af5] text-white shadow-sm' : 'text-slate-600 hover:bg-white/80'
              }`}
            >
              <CalendarIcon className="w-3.5 h-3.5" />
              Individual ({filteredSessions.length})
            </button>
            <button
              onClick={() => setRosterTab('group')}
              className={`px-4 py-2 rounded-lg text-xs font-bold uppercase tracking-wider transition flex items-center gap-2 ${
                rosterTab === 'group' ? 'bg-[#005af5] text-white shadow-sm' : 'text-slate-600 hover:bg-white/80'
              }`}
            >
              <Users className="w-3.5 h-3.5" />
              Squad Groups ({groupSessions.length})
            </button>
            <button
              onClick={() => setRosterTab('telehealth')}
              className={`px-4 py-2 rounded-lg text-xs font-bold uppercase tracking-wider transition flex items-center gap-2 ${
                rosterTab === 'telehealth' ? 'bg-[#005af5] text-white shadow-sm' : 'text-slate-600 hover:bg-white/80'
              }`}
            >
              <Video className="w-3.5 h-3.5" />
              Telehealth Slots ({filteredSessions.filter(s => s.appointment_type === 'Online').length})
            </button>
          </div>

          {/* Roster Cards Grid */}
          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            {filteredSessions.map((session) => {
              const colors = getSessionColorStyles(session);
              return (
                <div
                  key={session.id}
                  onClick={() => setSelectedSession(session)}
                  className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs hover:shadow-md transition flex flex-col justify-between space-y-4 cursor-pointer"
                >
                  <div className="space-y-3">
                    <div className="flex items-center justify-between">
                      <span className={`px-2.5 py-1 rounded-lg text-3xs font-extrabold uppercase tracking-wider ${colors.badge}`}>
                        {String(session.status || 'scheduled').replace('_', ' ')}
                      </span>
                      <span className="text-3xs font-mono font-bold text-slate-400">
                        {session.scheduled_date} • {session.scheduled_time}
                      </span>
                    </div>

                    <div>
                      <h3 className="font-extrabold text-slate-900 text-sm">{session.athlete_name}</h3>
                      <p className="text-3xs text-slate-400 font-mono">{session.athlete_uid} • {session.sport_type}</p>
                    </div>

                    <div className="space-y-1 text-xs text-slate-600">
                      <p className="font-medium">{session.session_type}</p>
                      <p className="text-3xs text-blue-600 font-bold">
                        Specialist: {session.specialist_name}
                      </p>
                      <p className="text-3xs text-slate-400">
                        Bay: {session.resource_name || 'General Consultation Room'}
                      </p>
                    </div>
                  </div>

                  <div className="pt-2 border-t border-slate-100 flex items-center justify-between text-xs">
                    {session.appointment_type === 'Online' ? (
                      <span className="inline-flex items-center gap-1 text-purple-600 font-bold text-2xs">
                        <Video className="w-3 h-3" /> Telehealth Online
                      </span>
                    ) : (
                      <span className="inline-flex items-center gap-1 text-slate-500 font-bold text-2xs">
                        <MapPin className="w-3 h-3" /> In-Person
                      </span>
                    )}
                    <span className="text-blue-600 font-black text-2xs hover:underline">
                      View Details &rarr;
                    </span>
                  </div>
                </div>
              );
            })}
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* 8. MODAL 1: EVENT DETAILS & STATUS MANAGER                     */}
      {/* ------------------------------------------------------------- */}
      {selectedSession && (
        <div className="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl space-y-4 animate-in zoom-in-95 duration-200">
            {/* Header */}
            <div className="flex items-center justify-between border-b border-slate-100 pb-3">
              <div className="flex items-center gap-2.5">
                <div className="w-10 h-10 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center font-black">
                  <CalendarIcon className="w-5 h-5" />
                </div>
                <div>
                  <h3 className="font-extrabold text-base text-slate-900">
                    Consultation Details
                  </h3>
                  <p className="text-2xs text-slate-400 font-mono">
                    ID #{selectedSession.id} • {selectedSession.scheduled_date} at {selectedSession.scheduled_time}
                  </p>
                </div>
              </div>
              <button onClick={() => setSelectedSession(null)} className="text-slate-400 hover:text-slate-600">
                <X className="w-5 h-5" />
              </button>
            </div>

            {/* Content Details */}
            <div className="space-y-3 text-xs">
              {/* Athlete Banner */}
              <div className="bg-slate-50 p-3.5 rounded-2xl border border-slate-100 flex items-center justify-between">
                <div>
                  <p className="text-3xs uppercase tracking-wider font-extrabold text-slate-400">Patient / Athlete</p>
                  <p className="text-sm font-black text-slate-900 mt-0.5">{selectedSession.athlete_name}</p>
                  <p className="text-2xs text-slate-500 font-mono">{selectedSession.athlete_uid} • {selectedSession.sport_type}</p>
                </div>
                <span className="px-2.5 py-1 rounded-lg text-3xs font-extrabold uppercase bg-blue-100 text-blue-700">
                  {selectedSession.appointment_type}
                </span>
              </div>

              {/* Given To & Attended By Specialist Attribution */}
              <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div className="bg-slate-50 p-3 rounded-xl border border-slate-100">
                  <p className="text-3xs uppercase tracking-wider font-extrabold text-slate-400">Appointment Given To</p>
                  <p className="text-xs font-black text-slate-800 mt-0.5">{selectedSession.specialist_name}</p>
                  <p className="text-3xs text-slate-500">{selectedSession.department_name}</p>
                </div>

                <div className="bg-slate-50 p-3 rounded-xl border border-slate-100">
                  <p className="text-3xs uppercase tracking-wider font-extrabold text-slate-400">Attended By</p>
                  {(() => {
                    const attendedBy = getAttendedSpecialistName(selectedSession);
                    return attendedBy ? (
                      <>
                        <p className="text-xs font-black text-emerald-700 mt-0.5">{attendedBy}</p>
                        <p className="text-3xs text-emerald-600 font-semibold">Session / Report Recorded</p>
                      </>
                    ) : (
                      <>
                        <p className="text-xs font-bold text-slate-500 mt-0.5">Pending Attendance</p>
                        <p className="text-3xs text-slate-400">Scheduled</p>
                      </>
                    );
                  })()}
                </div>

                <div className="bg-slate-50 p-3 rounded-xl border border-slate-100">
                  <p className="text-3xs uppercase tracking-wider font-extrabold text-slate-400">Room / Mode</p>
                  <p className="text-xs font-black text-slate-800 mt-0.5">{selectedSession.resource_name || 'General Clinic'}</p>
                  <p className={`text-3xs font-bold ${isOnlineSession(selectedSession) ? 'text-violet-700' : 'text-emerald-700'}`}>
                    {isOnlineSession(selectedSession) ? 'Online (Video Call)' : 'In-Person Visit'}
                  </p>
                </div>
              </div>

              {/* Service & Notes */}
              <div className="bg-slate-50 p-3 rounded-xl border border-slate-100">
                <p className="text-3xs uppercase tracking-wider font-extrabold text-slate-400">Treatment / Service Type</p>
                <p className="text-xs font-bold text-slate-800 mt-0.5">{selectedSession.session_type}</p>
                {selectedSession.notes && (
                  <p className="text-2xs text-slate-500 mt-1 italic">"{selectedSession.notes}"</p>
                )}
              </div>

              {/* Telehealth Call Link if applicable */}
              {selectedSession.appointment_type === 'Online' && (
                <div className="bg-purple-50 p-3.5 rounded-2xl border border-purple-100 flex items-center justify-between">
                  <div className="flex items-center gap-2">
                    <Video className="w-5 h-5 text-purple-600" />
                    <div>
                      <p className="text-xs font-black text-purple-900">Telehealth Video Room Ready</p>
                      <p className="text-3xs text-purple-600 font-mono truncate max-w-[200px]">
                        {selectedSession.meeting_link || 'https://meet.google.com/sixs-telehealth'}
                      </p>
                    </div>
                  </div>
                  <a
                    href={selectedSession.meeting_link || 'https://meet.google.com'}
                    target="_blank"
                    rel="noreferrer"
                    className="px-3 py-1.5 bg-purple-600 hover:bg-purple-700 text-white rounded-xl text-xs font-bold shadow-xs transition"
                  >
                    Join Video Call
                  </a>
                </div>
              )}

              {/* Status Switcher Actions */}
              <div>
                <p className="text-3xs uppercase tracking-wider font-extrabold text-slate-400 mb-1.5">Manage Consultation Status</p>
                {actionNotice && (
                  <div className="mb-2 px-3 py-1.5 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-[11px] font-bold">
                    {actionNotice}
                  </div>
                )}
                <div className="flex items-center gap-2">
                  <button
                    onClick={() => handleUpdateStatus(selectedSession.id, 'completed')}
                    className={`flex-1 py-2 rounded-xl font-bold text-xs transition flex items-center justify-center gap-1.5 ${
                      selectedSession.status === 'completed'
                        ? 'bg-blue-600 text-white'
                        : 'bg-slate-100 hover:bg-blue-50 text-slate-700 hover:text-blue-600'
                    }`}
                  >
                    <CheckCircle className="w-4 h-4" /> Mark Completed
                  </button>
                  <button
                    onClick={() => handleUpdateStatus(selectedSession.id, 'in_progress')}
                    className={`flex-1 py-2 rounded-xl font-bold text-xs transition flex items-center justify-center gap-1.5 ${
                      selectedSession.status === 'in_progress'
                        ? 'bg-emerald-600 text-white'
                        : 'bg-slate-100 hover:bg-emerald-50 text-slate-700 hover:text-emerald-600'
                    }`}
                  >
                    <Play className="w-4 h-4" /> In Progress
                  </button>
                  {canCancel && (
                    <button
                      disabled={['cancelled', 'completed'].includes(selectedSession.status)}
                      onClick={() => setCancelTarget(selectedSession)}
                      className={`flex-1 py-2 rounded-xl font-bold text-xs transition flex items-center justify-center gap-1.5 disabled:cursor-not-allowed ${
                        selectedSession.status === 'cancelled'
                          ? 'bg-rose-600 text-white'
                          : 'bg-slate-100 hover:bg-rose-50 text-slate-700 hover:text-rose-600'
                      }`}
                    >
                      <XCircle className="w-4 h-4" /> Cancel
                    </button>
                  )}
                </div>
              </div>
            </div>

            {/* Footer */}
            <div className="flex justify-end gap-2 pt-2 border-t border-slate-100">
              <button
                type="button"
                onClick={() => setSelectedSession(null)}
                className="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold rounded-xl transition"
              >
                Close
              </button>
            </div>
          </div>
        </div>
      )}

      {cancelTarget && (
        <CancelAppointmentModal
          appointment={{
            id: cancelTarget.id,
            patient: cancelTarget.athlete_name,
            date: cancelTarget.scheduled_date,
            time: cancelTarget.scheduled_time,
            staffId: cancelTarget.staff_id,
            specialist: cancelTarget.specialist_name,
            departmentId: cancelTarget.department_id,
            department: cancelTarget.department_name,
          }}
          onConfirm={(reason) => handleCancelSession(cancelTarget.id, reason)}
          onClose={() => setCancelTarget(null)}
        />
      )}

      {/* Day / Slot Overflow (+ More) Modal */}
      {dayOverflowModal && (
        <div className="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-2xl w-full p-6 shadow-2xl space-y-4 animate-in zoom-in-95 duration-200 max-h-[85vh] flex flex-col">
            <div className="flex items-center justify-between border-b border-slate-100 pb-3">
              <div>
                <h3 className="font-extrabold text-base text-slate-900 flex items-center gap-2">
                  <CalendarIcon className="w-4 h-4 text-blue-600" />
                  {dayOverflowModal.title}
                </h3>
                <p className="text-2xs text-slate-500 mt-0.5">
                  Click any appointment to view details, update status, or join telehealth call.
                </p>
              </div>
              <button
                type="button"
                onClick={() => setDayOverflowModal(null)}
                className="text-slate-400 hover:text-slate-600"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            <div className="overflow-y-auto space-y-2.5 pr-1 custom-scrollbar flex-1">
              {dayOverflowModal.groups.map((grp) => (
                <div
                  key={`ov-grp-${grp.id}`}
                  className="p-3.5 rounded-2xl bg-amber-50 border border-amber-200 flex items-center justify-between gap-3 text-xs"
                >
                  <div>
                    <div className="flex items-center gap-2">
                      <span className="font-mono font-black text-amber-900">{grp.scheduled_time}</span>
                      <span className="px-2 py-0.5 rounded-full text-[10px] font-black bg-amber-100 text-amber-800 border border-amber-300">
                        Squad / Group
                      </span>
                    </div>
                    <p className="font-black text-slate-900 mt-1">{grp.title}</p>
                    <p className="text-[11px] text-slate-600">
                      Coach: {grp.coach_name} · {grp.department_name} · {grp.location}
                    </p>
                  </div>
                </div>
              ))}

              {dayOverflowModal.sessions.map((sess) => {
                const colors = getSessionColorStyles(sess);
                const isOnline = isOnlineSession(sess);
                const attendedBy = getAttendedSpecialistName(sess);
                return (
                  <div
                    key={`ov-sess-${sess.id}`}
                    onClick={() => {
                      setDayOverflowModal(null);
                      setSelectedSession(sess);
                    }}
                    className={`p-3.5 rounded-2xl border cursor-pointer transition hover:shadow-sm flex flex-wrap items-center justify-between gap-3 text-xs ${colors.bg}`}
                  >
                    <div className="space-y-0.5 min-w-0">
                      <div className="flex items-center gap-2 flex-wrap">
                        <span className={`w-2 h-2 rounded-full ${colors.dot}`} />
                        <span className="font-mono font-black text-slate-900">{sess.scheduled_time}</span>
                        <span className="font-black text-slate-900">{sess.athlete_name}</span>
                        <span className={`inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-black border ${colors.modeBadge}`}>
                          {isOnline ? <Video className="w-3 h-3" /> : <Building2 className="w-3 h-3" />}
                          {isOnline ? 'Online' : 'In-Person'}
                        </span>
                        <span className={`px-2 py-0.5 rounded-full text-[10px] font-extrabold uppercase ${colors.badge}`}>
                          {sess.status}
                        </span>
                      </div>
                      <p className="text-[11px] text-slate-600">
                        {sess.department_name} · {sess.session_type}
                      </p>
                      <p className="text-[11px] font-bold text-slate-700">
                        Given to: {sess.specialist_name}
                        {attendedBy && <span className="text-emerald-700 ml-2">· Attended by: {attendedBy}</span>}
                      </p>
                    </div>
                    <span className="text-blue-700 font-black text-[11px] shrink-0">
                      Details &rarr;
                    </span>
                  </div>
                );
              })}
            </div>

            <div className="flex items-center justify-between pt-3 border-t border-slate-100">
              <button
                type="button"
                onClick={() => {
                  const d = dayOverflowModal.dateStr;
                  setDayOverflowModal(null);
                  handleQuickBookOnDate(d);
                }}
                className="px-4 py-2 rounded-xl bg-[#005af5] hover:bg-blue-700 text-white text-xs font-black inline-flex items-center gap-1.5"
              >
                <Plus className="w-3.5 h-3.5" /> Book Consultation on {dayOverflowModal.dateStr}
              </button>
              <button
                type="button"
                onClick={() => setDayOverflowModal(null)}
                className="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold"
              >
                Close
              </button>
            </div>
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* 9. MODAL 2: BOOK CONSULTATION APPOINTMENT                     */}
      {/* ------------------------------------------------------------- */}
      {showBookModal && (
        <div className="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl space-y-4 animate-in zoom-in-95 duration-200 max-h-[90vh] overflow-y-auto custom-scrollbar">
            <div className="flex items-center justify-between border-b border-slate-100 pb-3">
              <h3 className="font-extrabold text-sm text-slate-900 flex items-center gap-2">
                <CalendarIcon className="w-4 h-4 text-blue-600" />
                Book Consultation Appointment
              </h3>
              <button onClick={() => setShowBookModal(false)} className="text-slate-400 hover:text-slate-600">
                <X className="w-5 h-5" />
              </button>
            </div>

            <form onSubmit={handleBook} className="space-y-3.5 text-xs">
              {/* Buffer & Duration Banner */}
              <div className="flex flex-wrap items-center justify-between gap-2 px-3 py-2 rounded-xl bg-blue-50/70 border border-blue-100 text-[11px] font-semibold text-blue-800">
                <span>
                  {selectedBookingDept?.name || 'Department'} Slot:{' '}
                  {deptSessionDefaultDurationMinutes(selectedBookingDept?.name)}m +{' '}
                  {getBookingBufferMinutesForDepartment(selectedBookingDept?.name)}m turnover buffer
                </span>
                {(!isSpecialist || headedDeptIds.includes(Number(bookingForm.department_id))) && (
                  <label className="inline-flex items-center gap-1.5 cursor-pointer font-bold text-slate-700">
                    <input
                      type="checkbox"
                      checked={overrideSameDayCutoff}
                      onChange={(e) => setOverrideSameDayCutoff(e.target.checked)}
                      className="rounded border-slate-300 text-blue-600"
                    />
                    HOD 41m Cutoff Override
                  </label>
                )}
              </div>

              {(bookingError || slotEvaluation.dateBlockedReason) && (
                <div className="px-3 py-2 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-[11px] font-bold flex items-center gap-2">
                  <ShieldAlert className="w-4 h-4 shrink-0" />
                  <span>{bookingError || slotEvaluation.dateBlockedReason}</span>
                </div>
              )}

              {/* Athlete Selection with Quick Register shortcut */}
              <div ref={athleteDropdownRef} className="relative">
                <div className="flex items-center justify-between mb-1">
                  <label className="block text-2xs font-bold text-slate-600">Select Athlete / Patient</label>
                  {!isSpecialist && (
                    <button
                      type="button"
                      onClick={() => {
                        setAthleteDropdownOpen(false);
                        setShowQuickRegModal(true);
                      }}
                      className="text-2xs font-black text-blue-600 hover:text-blue-700 flex items-center gap-1 transition"
                    >
                      <Plus className="w-3 h-3" />
                      <span>Quick Register Patient</span>
                    </button>
                  )}
                </div>

                <button
                  type="button"
                  onClick={() => setAthleteDropdownOpen((open) => !open)}
                  aria-expanded={athleteDropdownOpen}
                  aria-haspopup="listbox"
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800 outline-none flex items-center justify-between gap-2 text-left hover:border-slate-300 focus:ring-2 focus:ring-blue-500/30 focus:border-blue-500 transition"
                >
                  <span className="truncate">
                    {selectedAthleteForBooking
                      ? `${selectedAthleteForBooking.full_name} (${selectedAthleteForBooking.athlete_uid}) — ${selectedAthleteForBooking.sport_type || 'Athlete'}`
                      : athletesList.length === 0
                        ? 'No registered athletes (Register via Quick Register)'
                        : 'Search & select athlete / patient...'}
                  </span>
                  <ChevronDown
                    className={`w-4 h-4 text-slate-500 shrink-0 transition-transform duration-150 ${
                      athleteDropdownOpen ? 'rotate-180' : ''
                    }`}
                  />
                </button>

                {athleteDropdownOpen && (
                  <div className="absolute left-0 right-0 mt-1.5 z-50 bg-white border border-slate-200 rounded-2xl shadow-xl overflow-hidden animate-in fade-in zoom-in-95 duration-150">
                    <div className="p-2 border-b border-slate-100 bg-slate-50/70">
                      <div className="relative flex items-center">
                        <Search className="w-3.5 h-3.5 text-slate-400 absolute left-3 pointer-events-none" />
                        <input
                          type="text"
                          autoFocus
                          value={athleteSearchQuery}
                          onChange={(e) => setAthleteSearchQuery(e.target.value)}
                          placeholder="Search name, UHID, phone, or sport..."
                          className="w-full pl-8 pr-8 py-2 bg-white border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 placeholder-slate-400 outline-none focus:ring-2 focus:ring-blue-500/30 focus:border-blue-500"
                        />
                        {athleteSearchQuery && (
                          <button
                            type="button"
                            onClick={() => setAthleteSearchQuery('')}
                            className="absolute right-2.5 text-slate-400 hover:text-slate-600"
                            aria-label="Clear athlete search"
                          >
                            <X className="w-3.5 h-3.5" />
                          </button>
                        )}
                      </div>
                    </div>

                    <div role="listbox" className="max-h-56 overflow-y-auto divide-y divide-slate-100 custom-scrollbar">
                      {filteredAthletesForBooking.length === 0 ? (
                        <div className="p-4 text-center text-xs text-slate-500 space-y-1.5">
                          <p>
                            {athletesList.length === 0
                              ? isSpecialist
                                ? 'No patients have an appointment with you yet. The front desk books the first one.'
                                : 'No registered athletes yet.'
                              : `No athletes matching "${athleteSearchQuery}".`}
                          </p>
                          {!isSpecialist && (
                            <button
                              type="button"
                              onClick={() => {
                                setAthleteDropdownOpen(false);
                                setShowQuickRegModal(true);
                              }}
                              className="text-blue-600 font-bold hover:underline inline-flex items-center gap-1"
                            >
                              <Plus className="w-3 h-3" /> Quick Register Patient
                            </button>
                          )}
                        </div>
                      ) : (
                        filteredAthletesForBooking.map((a) => {
                          const isSelected = Number(a.id) === Number(bookingForm.athlete_id);
                          return (
                            <button
                              key={a.id}
                              type="button"
                              role="option"
                              aria-selected={isSelected}
                              onClick={() => {
                                setBookingForm({ ...bookingForm, athlete_id: Number(a.id) });
                                setAthleteDropdownOpen(false);
                                setAthleteSearchQuery('');
                              }}
                              className={`w-full px-3.5 py-2.5 text-left flex items-center justify-between gap-2 transition ${
                                isSelected
                                  ? 'bg-blue-50 text-blue-900'
                                  : 'hover:bg-slate-50 text-slate-800'
                              }`}
                            >
                              <div className="min-w-0">
                                <p className="text-xs font-bold truncate">
                                  {a.full_name} <span className="text-slate-500 font-mono font-semibold">({a.athlete_uid})</span>
                                </p>
                                <p className="text-[11px] text-slate-500 truncate">
                                  {a.sport_type || 'Athlete'}
                                  {a.phone ? ` • ${a.phone}` : ''}
                                </p>
                              </div>
                              {isSelected && <Check className="w-4 h-4 text-blue-600 shrink-0" />}
                            </button>
                          );
                        })
                      )}
                    </div>
                  </div>
                )}
              </div>

              {/* Department & Specialist with Live Attendance Indicators */}
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Department</label>
                  <select
                    value={bookingForm.department_id}
                    onChange={(e) => setBookingForm({ ...bookingForm, department_id: Number(e.target.value) })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800 outline-none"
                  >
                    {shownDepartments.map(d => (
                      <option key={d.id} value={d.id}>{d.name}</option>
                    ))}
                  </select>
                </div>

                <div>
                  <div className="flex items-center justify-between mb-1">
                    <label className="block text-2xs font-bold text-slate-600">
                      Specialist ({eligibleSpecialistsForBooking.length} Available)
                    </label>
                    {isBookingDateToday && !adminOverrideAttendance && (
                      <span className="text-4xs font-bold text-emerald-600 bg-emerald-50 px-1.5 py-0.5 rounded">
                        Only In-Office Shown
                      </span>
                    )}
                  </div>
                  <select
                    value={bookingForm.staff_id}
                    onChange={(e) => setBookingForm({ ...bookingForm, staff_id: Number(e.target.value) })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800 outline-none"
                    disabled={eligibleSpecialistsForBooking.length === 0}
                  >
                    {eligibleSpecialistsForBooking.length === 0 ? (
                      <option value={0}>— No In-Office Specialists Available —</option>
                    ) : (
                      eligibleSpecialistsForBooking.map((s) => {
                        const att = specialistAttendanceMap.get(s.id);
                        let attBadge = '';
                        if (isBookingDateToday) {
                          if (att?.status === 'in_office') attBadge = ' [🟢 In Office]';
                          else attBadge = ' [⚪ Unclocked - Override]';
                        }
                        return (
                          <option key={s.id} value={s.id}>
                            {s.full_name}{attBadge}
                          </option>
                        );
                      })
                    )}
                  </select>
                </div>
              </div>

              {/* In-Office Attendance Warning & Admin Override */}
              {isBookingDateToday && eligibleSpecialistsForBooking.length === 0 && (
                <div className="p-3 bg-amber-50 border border-amber-200 rounded-2xl text-xs text-amber-900 space-y-1.5">
                  <div className="flex items-center gap-2 font-bold text-amber-800">
                    <AlertTriangle className="w-4 h-4 shrink-0" />
                    <span>No specialists are marked In Office for {selectedBookingDept?.name} today.</span>
                  </div>
                  <p className="text-3xs text-amber-700 leading-relaxed">
                    Under centre attendance rules, only specialists who have marked <strong>In Office</strong> under <em>My Attendance</em> appear in the department allotment list.
                  </p>
                  {!isSpecialist && (
                    <label className="flex items-center gap-2 pt-1 text-3xs font-black text-amber-900 cursor-pointer select-none">
                      <input
                        type="checkbox"
                        checked={adminOverrideAttendance}
                        onChange={(e) => setAdminOverrideAttendance(e.target.checked)}
                        className="rounded border-amber-300 text-blue-600 focus:ring-blue-500"
                      />
                      <span>Unlock &amp; show all mapped specialists (Admin Emergency Override)</span>
                    </label>
                  )}
                </div>
              )}

              {/* Date & Time Slot */}
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Date</label>
                  <input
                    type="date"
                    required
                    value={bookingForm.scheduled_date}
                    onChange={(e) => {
                      setBookingError(null);
                      setBookingForm({ ...bookingForm, scheduled_date: e.target.value });
                    }}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800 outline-none"
                  />
                </div>

                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Time Slot</label>
                  <select
                    value={bookingForm.scheduled_time}
                    onChange={(e) => {
                      setBookingError(null);
                      setBookingForm({ ...bookingForm, scheduled_time: e.target.value });
                    }}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800 outline-none"
                  >
                    {slotEvaluation.slots.length > 0 ? (
                      slotEvaluation.slots.map((slot) => (
                        <option key={slot.time24} value={slot.label} disabled={!slot.available}>
                          {slot.label}{slot.available ? '' : ` — ${slot.blockedReason || 'Blocked'}`}
                        </option>
                      ))
                    ) : (
                      <>
                        <option value="09:00 AM">09:00 AM</option>
                        <option value="10:00 AM">10:00 AM</option>
                        <option value="11:00 AM">11:00 AM</option>
                        <option value="02:00 PM">02:00 PM</option>
                        <option value="04:00 PM">04:00 PM</option>
                      </>
                    )}
                  </select>
                </div>
              </div>

              {/* Service Name */}
              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Treatment / Consultation Type</label>
                <input
                  type="text"
                  required
                  value={bookingForm.session_type}
                  onChange={(e) => setBookingForm({ ...bookingForm, session_type: e.target.value })}
                  placeholder="e.g. Initial Assessment, Dry Needling, 3D Running Gait"
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800 outline-none"
                />
              </div>

              {/* Appointment Type & Bay */}
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Appointment Type</label>
                  <select
                    value={bookingForm.appointment_type}
                    onChange={(e) => setBookingForm({ ...bookingForm, appointment_type: e.target.value as any })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800 outline-none"
                  >
                    <option value="In-Person">In-Person (Clinic Bay)</option>
                    <option value="Online">Online (Telehealth Meet)</option>
                  </select>
                </div>

                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Clinical Bay / Room</label>
                  <select
                    value={bookingForm.resource_name}
                    onChange={(e) => setBookingForm({ ...bookingForm, resource_name: e.target.value })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800 outline-none"
                  >
                    {roomOptions.map((r, i) => (
                      <option key={i} value={r}>{r}</option>
                    ))}
                  </select>
                </div>
              </div>

              {/* Google Meet Link if Telehealth */}
              {bookingForm.appointment_type === 'Online' && (
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Google Meet / Video Link</label>
                  <input
                    type="text"
                    placeholder="https://meet.google.com/sixs-..."
                    value={bookingForm.meeting_link}
                    onChange={(e) => setBookingForm({ ...bookingForm, meeting_link: e.target.value })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-mono text-slate-800 outline-none"
                  />
                </div>
              )}

              {/* Clinical Notes */}
              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Clinical Notes / Intake Objective</label>
                <textarea
                  rows={2}
                  value={bookingForm.notes}
                  onChange={(e) => setBookingForm({ ...bookingForm, notes: e.target.value })}
                  placeholder="Primary complaint, sport stage, specific rehab requirements..."
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 outline-none"
                />
              </div>

              {/* Actions */}
              <div className="flex justify-end gap-2 pt-2 border-t border-slate-100">
                <button
                  type="button"
                  onClick={() => setShowBookModal(false)}
                  className="px-4 py-2 bg-slate-100 text-slate-700 text-xs font-bold rounded-xl hover:bg-slate-200 transition"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  disabled={eligibleSpecialistsForBooking.length === 0 || !bookingForm.scheduled_time}
                  className="px-5 py-2 bg-[#005af5] text-white text-xs font-bold rounded-xl hover:bg-blue-700 shadow-sm transition disabled:opacity-50 disabled:cursor-not-allowed"
                >
                  Confirm Appointment
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* 10. MODAL 3: SCHEDULE SQUAD SESSION                           */}
      {/* ------------------------------------------------------------- */}
      {showGroupModal && (
        <div className="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl space-y-4 animate-in zoom-in-95 duration-200">
            <div className="flex items-center justify-between border-b border-slate-100 pb-3">
              <h3 className="font-extrabold text-sm text-slate-900 flex items-center gap-2">
                <Users className="w-4 h-4 text-blue-600" />
                Schedule Squad Group Training
              </h3>
              <button onClick={() => setShowGroupModal(false)} className="text-slate-400 hover:text-slate-600">
                <X className="w-5 h-5" />
              </button>
            </div>

            <form onSubmit={handleCreateGroupSession} className="space-y-3 text-xs">
              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Session Title</label>
                <input
                  type="text"
                  required
                  placeholder="e.g. State Track & Field Sprint Acceleration Drills"
                  value={groupForm.title}
                  onChange={(e) => setGroupForm({ ...groupForm, title: e.target.value })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800 outline-none"
                />
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Lead Coach / Specialist</label>
                  <input
                    type="text"
                    value={ownStaff ? ownStaff.full_name : groupForm.coach_name}
                    readOnly={isSpecialist}
                    onChange={(e) => setGroupForm({ ...groupForm, coach_name: e.target.value })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800 outline-none"
                  />
                </div>
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Max Capacity</label>
                  <input
                    type="number"
                    value={groupForm.max_capacity}
                    onChange={(e) => setGroupForm({ ...groupForm, max_capacity: Number(e.target.value) })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800 outline-none"
                  />
                </div>
              </div>

              <ClosedDayNotice message={groupError || closedMessage(groupForm.scheduled_date)} />
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Date</label>
                  <input
                    type="date"
                    value={groupForm.scheduled_date}
                    onChange={(e) => {
                      setGroupError(null);
                      setGroupForm({ ...groupForm, scheduled_date: e.target.value });
                    }}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800 outline-none"
                  />
                </div>
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Time</label>
                  <input
                    type="text"
                    value={groupForm.scheduled_time}
                    onChange={(e) => setGroupForm({ ...groupForm, scheduled_time: e.target.value })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800 outline-none"
                  />
                </div>
              </div>

              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Location / Turf Zone</label>
                <input
                  type="text"
                  value={groupForm.location}
                  onChange={(e) => setGroupForm({ ...groupForm, location: e.target.value })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 outline-none"
                />
              </div>

              <div className="flex justify-end gap-2 pt-2 border-t border-slate-100">
                <button
                  type="button"
                  onClick={() => setShowGroupModal(false)}
                  className="px-4 py-2 bg-slate-100 text-slate-700 text-xs font-bold rounded-xl hover:bg-slate-200 transition"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="px-4 py-2 bg-blue-600 text-white text-xs font-bold rounded-xl hover:bg-blue-700 shadow-sm transition"
                >
                  Schedule Squad
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
      {/* Quick Register Patient Modal */}
      {showQuickRegModal && (
        <div className="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl space-y-4 animate-in zoom-in-95 duration-200">
            <div className="flex items-center justify-between border-b border-slate-100 pb-3">
              <h3 className="font-extrabold text-sm text-slate-900 flex items-center gap-2">
                <Plus className="w-4 h-4 text-blue-600" />
                Quick Register New Patient
              </h3>
              <button
                type="button"
                onClick={() => setShowQuickRegModal(false)}
                className="text-slate-400 hover:text-slate-600"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            {quickRegError && (
              <div className="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-semibold flex items-center gap-2">
                <ShieldAlert className="w-4 h-4 text-rose-600 shrink-0" />
                <span>{quickRegError}</span>
              </div>
            )}

            <form onSubmit={handleQuickRegister} className="space-y-3 text-xs">
              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Full Legal Name *</label>
                <input
                  type="text"
                  required
                  placeholder="e.g. Rahul Sharma"
                  value={quickRegForm.full_name}
                  onChange={(e) => setQuickRegForm({ ...quickRegForm, full_name: e.target.value })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-900"
                />
              </div>

              <div className="grid grid-cols-2 gap-2">
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Phone Number *</label>
                  <input
                    type="text"
                    required
                    placeholder="+91 98450..."
                    value={quickRegForm.phone}
                    onChange={(e) => setQuickRegForm({ ...quickRegForm, phone: e.target.value })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-mono text-slate-900"
                  />
                </div>
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Gender</label>
                  <select
                    value={quickRegForm.gender}
                    onChange={(e) => setQuickRegForm({ ...quickRegForm, gender: e.target.value })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl"
                  >
                    <option value="Male">Male</option>
                    <option value="Female">Female</option>
                    <option value="Other">Other</option>
                  </select>
                </div>
              </div>

              <div className="grid grid-cols-2 gap-2">
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Sport / Discipline</label>
                  <input
                    type="text"
                    placeholder="e.g. Cricket, Athletics"
                    value={quickRegForm.sport_type}
                    onChange={(e) => setQuickRegForm({ ...quickRegForm, sport_type: e.target.value })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl"
                  />
                </div>
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Billing Category</label>
                  <select
                    value={quickRegForm.billing_category}
                    onChange={(e) => setQuickRegForm({ ...quickRegForm, billing_category: e.target.value })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold"
                  >
                    <option value="Regular">Regular</option>
                    <option value="VIP">VIP</option>
                    <option value="DYES">DYES</option>
                    <option value="GETHNA">GETHNA</option>
                  </select>
                </div>
              </div>

              <div className="flex justify-end gap-2 pt-2 border-t border-slate-100">
                <button
                  type="button"
                  onClick={() => setShowQuickRegModal(false)}
                  className="px-4 py-2 bg-slate-100 text-slate-700 text-xs font-bold rounded-xl hover:bg-slate-200"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  disabled={quickRegSubmitting}
                  className="px-4 py-2 bg-blue-600 text-white text-xs font-bold rounded-xl hover:bg-blue-700 shadow-sm flex items-center gap-1.5 disabled:opacity-50"
                >
                  {quickRegSubmitting ? 'Registering...' : 'Register & Select'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
};
