import React, { useState, useEffect, useMemo, useRef } from 'react';
import { useAuth } from '../context/AuthContext';
import {
  Clock,
  CheckCircle2,
  AlertCircle,
  Calendar,
  MapPin,
  Building,
  LogOut,
  Coffee,
  ArrowRight,
  FileText,
  X,
  AlertTriangle,
  Check,
  ShieldCheck,
  Info,
  ExternalLink,
  ChevronRight
} from 'lucide-react';
import { DEMO_HOLIDAYS, getActiveStaffUsers } from '../lib/supabase';
import { apiGetTableResult, apiInsertRecord, apiLoadAppSetting, apiUpdateRecord } from '../lib/db';
import { recordSpecialistAttendancePunch } from '../lib/attendanceService';
import {
  effectiveCmplBalance,
  loadCmplBalances,
  loadElCycles,
  loadLeavePolicyFromDb,
  loadUserLeaveInputs,
} from '../lib/attendanceRegistryService';
import { computeLeaveBalances, countLeaveWorkingDays } from '../lib/leaveAccrual';
import { MyLeaveRequests } from '../components/MyLeaveRequests';
import {
  DEFAULT_LEAVE_POLICY,
  fetchOfficeLocationsFromDb,
  loadOfficeLocations,
  OfficeLocationItem,
  OFFICE_LOCATIONS_STORAGE_KEY,
  OFFICE_LOCATIONS_UPDATED_EVENT,
} from '../lib/attendanceRegistryService';

interface AttendanceLogEntry {
  id: number;
  action: 'start_in_office' | 'start_out_of_office' | 'switch_out_of_office' | 'switch_in_office' | 'end_of_day';
  label: string;
  time: string;
  location?: string;
  reason?: string;
  is_end?: boolean;
}

export const MyAttendanceView: React.FC = () => {
  const { user, role, activeBranch, usersList } = useAuth();
  const activeHandoverStaff = useMemo(() => getActiveStaffUsers(usersList), [usersList]);

  // Format today's date
  const todayDateObj = useMemo(() => new Date(), []);
  const todayFormatted = useMemo(() => {
    return todayDateObj.toLocaleDateString('en-US', {
      weekday: 'long',
      year: 'numeric',
      month: 'long',
      day: 'numeric'
    });
  }, [todayDateObj]);
  const todayDateIso = useMemo(() => todayDateObj.toISOString().split('T')[0], [todayDateObj]);

  const storageKey = `sixs_my_attendance_${user?.id || 'it'}_${todayDateIso}`;

  const [todayAttendanceDbId, setTodayAttendanceDbId] = useState<number | null>(null);
  const [resolvedStaffId, setResolvedStaffId] = useState<number>(0);
  const [declaredHolidays, setDeclaredHolidays] = useState<Array<{ name: string; date: string }>>([]);

  const readSavedLocalSession = (key: string) => {
    try {
      const saved = localStorage.getItem(key);
      if (saved) {
        const parsed = JSON.parse(saved);
        return {
          status: (parsed?.status || 'pending') as 'pending' | 'in_office' | 'out_of_office' | 'completed',
          logs: Array.isArray(parsed?.logs) ? (parsed.logs as AttendanceLogEntry[]) : [],
          lunchDeadline: typeof parsed?.lunchDeadline === 'number' ? parsed.lunchDeadline : null,
        };
      }
    } catch (e) {
      console.warn('Error reading saved attendance state:', e);
    }
    return { status: 'pending' as const, logs: [] as AttendanceLogEntry[], lunchDeadline: null as number | null };
  };

  // Session state: 'pending' | 'in_office' | 'out_of_office' | 'completed'
  const [sessionStatus, setSessionStatus] = useState<'pending' | 'in_office' | 'out_of_office' | 'completed'>(
    () => readSavedLocalSession(storageKey).status
  );

  const [logs, setLogs] = useState<AttendanceLogEntry[]>(
    () => readSavedLocalSession(storageKey).logs
  );
  const hasHydratedRef = useRef(false);

  // Dynamic Office Locations synced from Attendance Registry
  const [officeLocations, setOfficeLocations] = useState<OfficeLocationItem[]>(() =>
    loadOfficeLocations()
  );

  useEffect(() => {
    const syncLocationsFromStorage = () => {
      setOfficeLocations(loadOfficeLocations());
    };
    const refreshFromDb = () => {
      void fetchOfficeLocationsFromDb().then((rows) => {
        if (rows) setOfficeLocations(rows);
      });
    };
    const handleStorage = (e: StorageEvent) => {
      if (!e.key || e.key === OFFICE_LOCATIONS_STORAGE_KEY) {
        syncLocationsFromStorage();
      }
    };
    const handleVisibility = () => {
      if (document.visibilityState === 'visible') {
        refreshFromDb();
      }
    };

    refreshFromDb();
    window.addEventListener(OFFICE_LOCATIONS_UPDATED_EVENT, syncLocationsFromStorage);
    window.addEventListener('storage', handleStorage);
    window.addEventListener('focus', refreshFromDb);
    document.addEventListener('visibilitychange', handleVisibility);
    return () => {
      window.removeEventListener(OFFICE_LOCATIONS_UPDATED_EVENT, syncLocationsFromStorage);
      window.removeEventListener('storage', handleStorage);
      window.removeEventListener('focus', refreshFromDb);
      document.removeEventListener('visibilitychange', handleVisibility);
    };
  }, []);

  const activeOfficeLocations = useMemo(
    () => officeLocations.filter((loc) => loc.is_active),
    [officeLocations]
  );

  // Start of day form state (nothing selected until user clicks In Office or Out of Office)
  const [startType, setStartType] = useState<'in_office' | 'out_of_office' | ''>('');
  const [selectedLocation, setSelectedLocation] = useState('');
  const [customLocation, setCustomLocation] = useState('');
  const [oooFieldLocation, setOooFieldLocation] = useState('');
  const [oooReason, setOooReason] = useState('');
  const [validationError, setValidationError] = useState<string | null>(null);

  // Switch Out of Office form state (during shift)
  const [showOooForm, setShowOooForm] = useState(false);
  const [switchReasonCategory, setSwitchReasonCategory] = useState<'lunch' | 'other' | ''>('');
  const [switchReasonOther, setSwitchReasonOther] = useState('');
  const [switchLocation, setSwitchLocation] = useState('');

  // Return to Office form state (during shift)
  const [showReturnForm, setShowReturnForm] = useState(false);
  const [returnLocation, setReturnLocation] = useState('');
  const [returnLocationCustom, setReturnLocationCustom] = useState('');

  // Keep selected dropdown values valid if active office locations list changes
  useEffect(() => {
    const validNames = new Set(activeOfficeLocations.map((l) => l.location_name));
    if (selectedLocation && selectedLocation !== 'Others' && !validNames.has(selectedLocation)) {
      setSelectedLocation('');
    }
    if (returnLocation && returnLocation !== 'Others' && !validNames.has(returnLocation)) {
      setReturnLocation('');
    }
  }, [activeOfficeLocations, selectedLocation, returnLocation]);

  // Lunch timer state (45 minutes countdown)
  const [lunchDeadlineEpochMs, setLunchDeadlineEpochMs] = useState<number | null>(() => {
    try {
      const saved = localStorage.getItem(storageKey);
      if (saved) {
        const parsed = JSON.parse(saved);
        if (parsed.lunchDeadline) return parsed.lunchDeadline;
      }
    } catch (e) {
      console.warn('Error reading lunch deadline:', e);
    }
    return null;
  });

  const [lunchSecondsLeft, setLunchSecondsLeft] = useState<number>(0);

  // Check if lunch was already used today
  const lunchAlreadyUsed = useMemo(() => {
    return logs.some(
      l => l.action === 'switch_out_of_office' && l.reason?.toLowerCase().includes('lunch')
    );
  }, [logs]);

  // Sync state to localStorage (only after hydration or explicit updates)
  useEffect(() => {
    if (!hasHydratedRef.current) {
      hasHydratedRef.current = true;
      return;
    }
    try {
      localStorage.setItem(storageKey, JSON.stringify({
        status: sessionStatus,
        logs,
        lunchDeadline: lunchDeadlineEpochMs
      }));
    } catch (e) {
      console.error('Error saving attendance state to localStorage:', e);
    }
  }, [sessionStatus, logs, lunchDeadlineEpochMs, storageKey]);

  // Lunch countdown ticker
  useEffect(() => {
    if (!lunchDeadlineEpochMs || sessionStatus !== 'out_of_office') {
      setLunchSecondsLeft(0);
      return;
    }
    const updateCountdown = () => {
      const now = Date.now();
      const diff = Math.max(0, Math.floor((lunchDeadlineEpochMs - now) / 1000));
      setLunchSecondsLeft(diff);
    };
    updateCountdown();
    const interval = setInterval(updateCountdown, 1000);
    return () => clearInterval(interval);
  }, [lunchDeadlineEpochMs, sessionStatus]);

  const lunchTimeStr = useMemo(() => {
    const mins = Math.floor(lunchSecondsLeft / 60);
    const secs = lunchSecondsLeft % 60;
    return `${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
  }, [lunchSecondsLeft]);

  // Modals
  const [showLeaveModal, setShowLeaveModal] = useState(false);
  const [showUnscheduledLeaveModal, setShowUnscheduledLeaveModal] = useState(false);
  const [showLeavePolicyModal, setShowLeavePolicyModal] = useState(false);
  // Shown inside the leave forms: the toast sits behind them
  const [leaveError, setLeaveError] = useState<string | null>(null);
  const [leaveSaving, setLeaveSaving] = useState(false);
  const [leaveListVersion, setLeaveListVersion] = useState(0);

  // Current-leave-year balances (EL accrual, SL, RH, complimentary), computed from Supabase rows.
  const [leaveBalances, setLeaveBalances] = useState<{ el: number; sl: number; rh: number; cmpl: number } | null>(null);
  const refreshLeaveBalances = async () => {
    const uid = String(user?.id || '').trim();
    if (!uid) return null;
    const [policy, cycles, cmplMap, inputs] = await Promise.all([
      loadLeavePolicyFromDb(),
      loadElCycles(),
      loadCmplBalances(),
      loadUserLeaveInputs(uid),
    ]);
    if (!inputs.success) return null;
    const acc = computeLeaveBalances({
      policy,
      personalStart: cycles[uid]?.start_date || null,
      attendance: inputs.attendance,
      leaves: inputs.leaves,
    });
    const next = {
      el: acc.el.balance,
      sl: acc.sl.balance,
      rh: acc.rh.balance,
      cmpl: effectiveCmplBalance(cmplMap[uid], inputs.leaves),
    };
    setLeaveBalances(next);
    return next;
  };
  useEffect(() => {
    void refreshLeaveBalances();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [user?.id]);

  // Leave Form
  const [leaveForm, setLeaveForm] = useState({
    type: 'Earned Leave (EL)',
    startDate: todayDateIso,
    endDate: todayDateIso,
    reason: '',
    handover: ''
  });

  // Unscheduled Leave Form
  const [unscheduledForm, setUnscheduledForm] = useState({
    date: todayDateIso,
    reason: '',
    handover: ''
  });

  // Toast
  const [toastMessage, setToastMessage] = useState<string | null>(null);

  useEffect(() => {
    if (toastMessage) {
      const timer = setTimeout(() => setToastMessage(null), 4000);
      return () => clearTimeout(timer);
    }
  }, [toastMessage]);

  const getCurrentTimeFormatted = () => {
    return new Date().toLocaleTimeString('en-US', {
      hour: 'numeric',
      minute: '2-digit',
      hour12: true
    });
  };

  const currentStaffId = useMemo(() => {
    if (resolvedStaffId > 0) return resolvedStaffId;
    if (user?.id && !isNaN(Number(user.id)) && Number(user.id) > 0) {
      return Number(user.id);
    }
    const match = usersList.find(
      (s) =>
        s.email?.toLowerCase() === (user?.email || '').toLowerCase() ||
        s.full_name?.toLowerCase() === (user?.full_name || '').toLowerCase()
    );
    return match && !isNaN(Number(match.id)) && Number(match.id) > 0 ? Number(match.id) : 0;
  }, [resolvedStaffId, user, usersList]);

  // Load authoritative My Attendance state, holidays, and leave balances from Supabase DB on mount
  useEffect(() => {
    let active = true;
    const loadFromDb = async () => {
      // 0. Resolve numeric staff.id if this user exists in public.staff
      let staffNum = currentStaffId;
      const uidStr = String(user?.id || '').trim();
      const emailLower = (user?.email || '').trim().toLowerCase();
      const fullLower = (user?.full_name || user?.name || '').trim().toLowerCase();

      const staffRes = await apiGetTableResult<any>('staff');
      if (active && staffRes.success) {
        const staffRow = staffRes.data.find(
          (s: any) =>
            (uidStr && String(s.user_id || '').trim() === uidStr) ||
            (emailLower && String(s.email || '').trim().toLowerCase() === emailLower) ||
            (fullLower && String(s.full_name || '').trim().toLowerCase() === fullLower)
        );
        if (staffRow && Number(staffRow.id) > 0) {
          staffNum = Number(staffRow.id);
          setResolvedStaffId(staffNum);
        }
      }

      // 1. Holidays
      const holRes = await apiGetTableResult<any>('staff_holidays', {
        orderBy: 'holiday_date',
        ascending: true,
      });
      if (active) {
        if (holRes.success) {
          setDeclaredHolidays(
            holRes.data.map((h: any) => ({
              name: h.holiday_name || h.name || 'Declared Holiday',
              date: h.holiday_date
                ? new Date(`${String(h.holiday_date).slice(0, 10)}T00:00:00`).toLocaleDateString(
                  'en-GB',
                  { day: '2-digit', month: 'short', year: 'numeric' }
                )
                : '',
            }))
          );
        } else {
          setDeclaredHolidays(
            DEMO_HOLIDAYS.map((h) => ({
              name: h.holiday_name,
              date: h.holiday_date,
            }))
          );
        }
      }

      // 2. Today's Staff Attendance Session
      const attRes = await apiGetTableResult<any>('staff_attendance', {
        eq: { date: todayDateIso },
      });
      if (!active) return;

      if (attRes.success) {
        const mine = attRes.data.find(
          (r: any) =>
            (uidStr && String(r.user_id || '').trim() === uidStr) ||
            (fullLower && String(r.staff_name || '').trim().toLowerCase() === fullLower) ||
            (staffNum > 0 && Number(r.staff_id) === staffNum)
        );
        if (mine) {
          setTodayAttendanceDbId(Number(mine.id));
          const stLower = String(mine.start_type || mine.status || '').toLowerCase();
          if (mine.clock_out || stLower === 'completed') {
            setSessionStatus('completed');
          } else if (stLower.includes('out')) {
            setSessionStatus('out_of_office');
          } else if (mine.clock_in || stLower.includes('in') || stLower === 'present') {
            setSessionStatus('in_office');
          } else {
            setSessionStatus('pending');
          }
          if (Array.isArray(mine.logs) && mine.logs.length > 0) {
            setLogs(mine.logs);
          } else if (mine.clock_in) {
            setLogs([
              {
                id: Number(mine.id),
                action: stLower.includes('out') ? 'start_out_of_office' : 'start_in_office',
                label: stLower.includes('out') ? 'Out of Office' : 'In Office',
                time: new Date(mine.clock_in).toLocaleTimeString('en-US', {
                  hour: 'numeric',
                  minute: '2-digit',
                  hour12: true,
                }),
                location: mine.location || mine.notes || '',
                reason: mine.reason || undefined,
              },
            ]);
          }
          setLunchDeadlineEpochMs(mine.lunch_deadline ? Number(mine.lunch_deadline) : null);
        } else {
          setTodayAttendanceDbId(null);
          const localSaved = readSavedLocalSession(storageKey);
          if (localSaved.status !== 'pending' && localSaved.logs.length > 0) {
            setSessionStatus(localSaved.status);
            setLogs(localSaved.logs);
            setLunchDeadlineEpochMs(localSaved.lunchDeadline);
          } else {
            setSessionStatus('pending');
            setLogs([]);
            setLunchDeadlineEpochMs(null);
          }
        }
      } else {
        // Offline fallback
        const localSaved = readSavedLocalSession(storageKey);
        if (localSaved.status !== 'pending' || localSaved.logs.length > 0) {
          setSessionStatus(localSaved.status);
          setLogs(localSaved.logs);
          setLunchDeadlineEpochMs(localSaved.lunchDeadline);
        }
      }

      // 3. Policy check (ensures policy setting table synced)
      await apiLoadAppSetting('attendance_leave_policy');
    };

    void loadFromDb();
    return () => {
      active = false;
    };
  }, [todayDateIso, user?.id, user?.email, user?.full_name, user?.name, storageKey]);

  const persistSessionToDb = async (payload: {
    status: string;
    start_type: string;
    location?: string;
    reason?: string;
    clock_in?: string | null;
    clock_out?: string | null;
    lunch_deadline?: number | null;
    notes: string;
    logs: AttendanceLogEntry[];
  }): Promise<{ success: boolean; error?: string }> => {
    const uidStr = String(user?.id || (currentStaffId > 0 ? currentStaffId : '')).trim();
    const fullName = user?.full_name || user?.name || 'Staff User';
    const staffNum = currentStaffId > 0 ? currentStaffId : null;

    const dbPayload: Record<string, any> = {
      user_id: uidStr || null,
      staff_id: staffNum,
      staff_name: fullName,
      role: role || 'Specialist',
      date: todayDateIso,
      status: payload.status,
      start_type: payload.start_type,
      location: payload.location || null,
      reason: payload.reason || null,
      lunch_deadline: payload.lunch_deadline ?? null,
      notes: payload.notes,
      logs: payload.logs,
      updated_at: new Date().toISOString(),
    };
    if (payload.clock_in !== undefined) dbPayload.clock_in = payload.clock_in;
    if (payload.clock_out !== undefined) dbPayload.clock_out = payload.clock_out;

    let targetId = todayAttendanceDbId;
    if (!targetId) {
      const existingRes = await apiGetTableResult<any>('staff_attendance', {
        eq: { date: todayDateIso },
      });
      if (existingRes.success) {
        const fullLower = fullName.trim().toLowerCase();
        const existingRow = existingRes.data.find(
          (r: any) =>
            (uidStr && String(r.user_id || '').trim() === uidStr) ||
            (fullLower && String(r.staff_name || '').trim().toLowerCase() === fullLower) ||
            (staffNum !== null && Number(r.staff_id) === staffNum)
        );
        if (existingRow?.id) {
          targetId = Number(existingRow.id);
          setTodayAttendanceDbId(targetId);
        }
      }
    }

    if (targetId) {
      const upd = await apiUpdateRecord<any>('staff_attendance', targetId, dbPayload);
      return { success: upd.success, error: upd.error };
    }

    const ins = await apiInsertRecord<any>('staff_attendance', dbPayload);
    if (ins.success && ins.data?.id) {
      setTodayAttendanceDbId(Number(ins.data.id));
    }
    return { success: ins.success, error: ins.error };
  };

  // Handler: Start of Day
  const handleStartRecording = async () => {
    setValidationError(null);
    if (!startType) {
      setValidationError('Please select In Office or Out of Office first.');
      return;
    }

    const time = getCurrentTimeFormatted();
    const nowIso = new Date().toISOString();
    let finalLocation = '';

    if (startType === 'in_office') {
      if (!selectedLocation) {
        setValidationError('Please select a workstation location.');
        return;
      }
      if (selectedLocation === 'Others' && !customLocation.trim()) {
        setValidationError('Please specify the location (mandatory for Others).');
        return;
      }
      finalLocation =
        selectedLocation === 'Others' ? customLocation.trim() : selectedLocation;
      const newEntry: AttendanceLogEntry = {
        id: Date.now(),
        action: 'start_in_office',
        label: 'In Office',
        time,
        location: finalLocation
      };
      const nextLogs = [newEntry];
      setLogs(nextLogs);
      setSessionStatus('in_office');

      recordSpecialistAttendancePunch({
        staffId: currentStaffId,
        date: todayDateIso,
        status: 'in_office',
        clockIn: time,
        location: finalLocation
      });

      const dbRes = await persistSessionToDb({
        status: 'Present',
        start_type: 'in_office',
        location: finalLocation,
        clock_in: nowIso,
        lunch_deadline: null,
        notes: `In Office: ${finalLocation}`,
        logs: nextLogs,
      });
      if (!dbRes.success) {
        console.error('Failed to persist In Office attendance to DB:', dbRes.error);
        setToastMessage('Saved locally, but database sync failed: ' + (dbRes.error || 'Unknown error'));
      } else {
        setToastMessage('Started workday: In Office logged successfully.');
      }
    } else {
      if (!oooFieldLocation.trim()) {
        setValidationError('Field Location is required when marking Out of Office.');
        return;
      }
      if (!oooReason.trim()) {
        setValidationError('Reason is required when marking Out of Office.');
        return;
      }
      finalLocation = oooFieldLocation.trim();
      const reasonVal = oooReason.trim();
      const newEntry: AttendanceLogEntry = {
        id: Date.now(),
        action: 'start_out_of_office',
        label: 'Out of Office',
        time,
        location: finalLocation,
        reason: reasonVal
      };
      const nextLogs = [newEntry];
      setLogs(nextLogs);
      setSessionStatus('out_of_office');

      recordSpecialistAttendancePunch({
        staffId: currentStaffId,
        date: todayDateIso,
        status: 'out_of_office',
        clockIn: time,
        location: finalLocation,
        reason: reasonVal
      });

      const dbRes = await persistSessionToDb({
        status: 'Out of Office',
        start_type: 'out_of_office',
        location: finalLocation,
        reason: reasonVal,
        clock_in: nowIso,
        lunch_deadline: null,
        notes: `Out of Office: ${finalLocation} (${reasonVal})`,
        logs: nextLogs,
      });
      if (!dbRes.success) {
        console.error('Failed to persist Out of Office attendance to DB:', dbRes.error);
        setToastMessage('Saved locally, but database sync failed: ' + (dbRes.error || 'Unknown error'));
      } else {
        setToastMessage('Started workday: Out of Office logged successfully.');
      }
    }
  };

  // Handler: Switch to Out of Office (e.g. Lunch or Field)
  const handleConfirmOutOfOffice = async () => {
    if (!switchReasonCategory) return;
    const time = getCurrentTimeFormatted();
    const isLunch = switchReasonCategory === 'lunch';
    const reasonText = isLunch ? 'Lunch' : switchReasonOther.trim();
    const locText = switchLocation.trim() || (isLunch ? 'Staff Cafeteria / Nearby' : 'Off-site Location');

    const newEntry: AttendanceLogEntry = {
      id: Date.now(),
      action: 'switch_out_of_office',
      label: isLunch ? 'Out of Office (Lunch)' : 'Out of Office',
      time,
      location: locText,
      reason: reasonText
    };

    let deadline: number | null = null;
    if (isLunch) {
      deadline = Date.now() + 45 * 60 * 1000;
      setLunchDeadlineEpochMs(deadline);
    }

    const nextLogs = [...logs, newEntry];
    setLogs(nextLogs);
    setSessionStatus('out_of_office');
    setShowOooForm(false);
    setSwitchReasonCategory('');
    setSwitchReasonOther('');
    setSwitchLocation('');

    recordSpecialistAttendancePunch({
      staffId: currentStaffId,
      date: todayDateIso,
      status: 'out_of_office',
      location: locText,
      reason: reasonText,
      lunchDeadline: deadline
    });

    const dbRes = await persistSessionToDb({
      status: 'Out of Office',
      start_type: 'out_of_office',
      location: locText,
      reason: reasonText,
      lunch_deadline: deadline,
      notes: isLunch ? `Lunch Break: ${locText}` : `Out of Office: ${locText}`,
      logs: nextLogs,
    });
    if (!dbRes.success) {
      console.error('Failed to persist Out of Office switch to DB:', dbRes.error);
      setToastMessage('Saved locally, but database sync failed: ' + (dbRes.error || 'Unknown error'));
    } else {
      setToastMessage(isLunch ? 'Marked Out of Office: 45 min lunch window active.' : 'Marked Out of Office.');
    }
  };

  // Handler: Return to Office
  const handleConfirmReturnToOffice = async () => {
    setValidationError(null);
    if (!returnLocation) {
      setValidationError('Please select a workstation location.');
      return;
    }
    if (returnLocation === 'Others' && !returnLocationCustom.trim()) {
      setValidationError('Please specify your workstation location.');
      return;
    }

    const time = getCurrentTimeFormatted();
    const finalLocation =
      returnLocation === 'Others' ? returnLocationCustom.trim() : returnLocation;

    const newEntry: AttendanceLogEntry = {
      id: Date.now(),
      action: 'switch_in_office',
      label: 'In Office',
      time,
      location: finalLocation
    };

    const nextLogs = [...logs, newEntry];
    setLogs(nextLogs);
    setSessionStatus('in_office');
    setLunchDeadlineEpochMs(null);
    setShowReturnForm(false);

    recordSpecialistAttendancePunch({
      staffId: currentStaffId,
      date: todayDateIso,
      status: 'in_office',
      location: finalLocation
    });

    const dbRes = await persistSessionToDb({
      status: 'Present',
      start_type: 'in_office',
      location: finalLocation,
      lunch_deadline: null,
      notes: `In Office: ${finalLocation}`,
      logs: nextLogs,
    });
    if (!dbRes.success) {
      console.error('Failed to persist Return to Office to DB:', dbRes.error);
      setToastMessage('Saved locally, but database sync failed: ' + (dbRes.error || 'Unknown error'));
    } else {
      setToastMessage('Return to Office confirmed.');
    }
  };

  // Handler: Mark End of Day
  const handleMarkEndOfDay = async () => {
    const time = getCurrentTimeFormatted();
    const nowIso = new Date().toISOString();
    const newEntry: AttendanceLogEntry = {
      id: Date.now(),
      action: 'end_of_day',
      label: 'End of Day',
      time,
      is_end: true
    };

    const nextLogs = [...logs, newEntry];
    setLogs(nextLogs);
    setSessionStatus('completed');
    setLunchDeadlineEpochMs(null);
    setShowOooForm(false);
    setShowReturnForm(false);

    recordSpecialistAttendancePunch({
      staffId: currentStaffId,
      date: todayDateIso,
      status: 'completed',
      clockOut: time
    });

    const dbRes = await persistSessionToDb({
      status: 'Completed',
      start_type: logs[0]?.action === 'start_out_of_office' ? 'out_of_office' : 'in_office',
      clock_out: nowIso,
      lunch_deadline: null,
      notes: 'End of Day Clock Out',
      logs: nextLogs,
    });
    if (!dbRes.success) {
      console.error('Failed to persist End of Day to DB:', dbRes.error);
      setToastMessage('Saved locally, but database sync failed: ' + (dbRes.error || 'Unknown error'));
    } else {
      setToastMessage('Workday finalized. End of Day logged successfully.');
    }
  };

  // Handler: Apply Leave submit
  const handleApplyLeaveSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (leaveSaving) return;
    setLeaveError(null);
    setLeaveSaving(true);
    try {
      await submitLeave();
    } finally {
      setLeaveSaving(false);
    }
  };

  const submitLeave = async () => {
    const shortType = leaveForm.type.includes('(EL)')
      ? 'EL'
      : leaveForm.type.includes('(SL)') || leaveForm.type.includes('(CL)')
        ? 'SL'
        : leaveForm.type.includes('(RH)')
          ? 'RH'
          : 'CMPL';
    // Legacy save_leave_application.php: requested days must not exceed the type's balance.
    const days = countLeaveWorkingDays(leaveForm.startDate, leaveForm.endDate);
    if (days <= 0) {
      setLeaveError('Selected date range contains no working days (Sundays are not counted as leave).');
      return;
    }
    const latest = (await refreshLeaveBalances()) || leaveBalances;
    if (!latest) {
      setLeaveError('Could not load your leave balance. Please try again.');
      return;
    }
    const available = latest[shortType.toLowerCase() as 'el' | 'sl' | 'rh' | 'cmpl'];
    if (available < days) {
      setLeaveError(`Insufficient ${shortType} balance. Available: ${available}, Requested: ${days}.`);
      return;
    }
    const ins = await apiInsertRecord('leave_requests', {
      user_id: String(user?.id || currentStaffId),
      staff_id: currentStaffId > 0 ? currentStaffId : null,
      staff_name: user?.full_name || user?.name || 'Staff User',
      applicant_role: role || 'Specialist',
      department: user?.department_name || 'Administration',
      leave_type: shortType,
      // Sick and casual leave share one balance
      leave_sub_type: leaveForm.type.includes('(CL)') ? 'CL' : shortType === 'SL' ? 'SL' : '',
      start_date: leaveForm.startDate,
      end_date: leaveForm.endDate,
      no_of_days: days,
      handover_name: leaveForm.handover,
      substitute_staff: leaveForm.handover,
      reason: leaveForm.reason,
      status: 'pending',
      application_mode: 'scheduled',
      branch_name: activeBranch?.name || 'Bengaluru - Main High Performance Centre',
    });
    if (!ins.success) {
      setLeaveError(`Could not submit the leave application: ${ins.error || 'database error'}`);
      return;
    }
    setToastMessage(`Leave application (${leaveForm.type}) submitted for approval.`);
    setShowLeaveModal(false);
    setLeaveForm((prev) => ({ ...prev, reason: '', handover: '' }));
    setLeaveListVersion((v) => v + 1);
    void refreshLeaveBalances();
  };

  // Handler: Apply Unscheduled Leave submit
  const handleApplyUnscheduledSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (leaveSaving) return;
    setLeaveError(null);
    if (countLeaveWorkingDays(unscheduledForm.date, unscheduledForm.date) <= 0) {
      setLeaveError('Sundays are not counted as leave. Choose a working day.');
      return;
    }
    setLeaveSaving(true);
    const ins = await apiInsertRecord('leave_requests', {
      user_id: String(user?.id || currentStaffId),
      staff_id: currentStaffId > 0 ? currentStaffId : null,
      staff_name: user?.full_name || user?.name || 'Staff User',
      applicant_role: role || 'Specialist',
      department: user?.department_name || 'Administration',
      leave_type: 'UPL',
      start_date: unscheduledForm.date,
      end_date: unscheduledForm.date,
      no_of_days: 1,
      handover_name: unscheduledForm.handover,
      substitute_staff: unscheduledForm.handover,
      reason: unscheduledForm.reason,
      status: 'pending',
      application_mode: 'unscheduled',
      branch_name: activeBranch?.name || 'Bengaluru - Main High Performance Centre',
    });
    setLeaveSaving(false);
    if (!ins.success) {
      setLeaveError(`Could not submit the leave application: ${ins.error || 'database error'}`);
      return;
    }
    setToastMessage('Unscheduled leave submitted for approval.');
    setShowUnscheduledLeaveModal(false);
    setUnscheduledForm((prev) => ({ ...prev, reason: '', handover: '' }));
    setLeaveListVersion((v) => v + 1);
  };

  // Badge label and style
  const statusBadge = useMemo(() => {
    switch (sessionStatus) {
      case 'in_office':
        return { label: 'Online', cls: 'bg-emerald-50 text-emerald-600 border-emerald-200' };
      case 'out_of_office':
        return { label: 'Out of Office', cls: 'bg-amber-50 text-amber-700 border-amber-200' };
      case 'completed':
        return { label: 'Completed', cls: 'bg-slate-100 text-slate-600 border-slate-200' };
      case 'pending':
      default:
        return { label: 'Pending', cls: 'bg-blue-50 text-blue-600 border-blue-200' };
    }
  }, [sessionStatus]);

  return (
    <div className="space-y-6 max-w-6xl mx-auto pb-12 animate-in">
      {/* Toast Notification */}
      {toastMessage && (
        <div className="fixed bottom-6 right-6 z-50 bg-slate-900 text-white px-5 py-3.5 rounded-2xl shadow-2xl flex items-center gap-3 border border-slate-800 animate-slide-up">
          <CheckCircle2 className="w-5 h-5 text-emerald-400 shrink-0" />
          <span className="text-xs font-bold">{toastMessage}</span>
          <button
            type="button"
            onClick={() => setToastMessage(null)}
            className="text-slate-400 hover:text-white p-1 ml-2"
          >
            <X className="w-4 h-4" />
          </button>
        </div>
      )}

      {/* 1. Date / Status Active Session Card */}
      <div className="bg-white/95 backdrop-blur-2xl border border-slate-200/80 rounded-[2rem] p-6 shadow-xs">
        <p className="text-[0.6rem] font-black text-slate-400 uppercase tracking-[0.2em] mb-2">
          Active Session
        </p>
        <div className="flex items-center justify-between flex-wrap gap-3">
          <p className="text-xl sm:text-2xl font-black text-slate-800 tracking-tight">
            {todayFormatted}
          </p>
          <span className={`px-4 py-1.5 rounded-full text-[0.65rem] font-black uppercase tracking-widest border ${statusBadge.cls}`}>
            {statusBadge.label}
          </span>
        </div>
        <p className="text-xs text-slate-400 mt-2 font-medium">
          Window: 8:55 AM – 9:30 AM
        </p>
      </div>

      {/* 2. Declared Holidays Card */}
      <div className="rounded-[1.25rem] border border-amber-200 bg-[#fbf8ef] px-5 py-4 md:px-6 md:py-5 shadow-xs">
        <p className="text-[0.65rem] font-black uppercase tracking-[0.28em] text-[#f59e0b]">
          Declared Holidays
        </p>
        <div className="mt-3.5 space-y-2">
          {declaredHolidays.map((h, i) => (
            <div
              key={i}
              className="grid grid-cols-[1fr_auto_auto] items-center gap-3 text-[#6f3c0f] text-xs sm:text-sm font-semibold"
            >
              <span className="min-w-0 truncate">{h.name}</span>
              <span className="px-1 text-[#b58b55]">—</span>
              <span className="justify-self-end text-right font-black text-[#7a3c0b] whitespace-nowrap">
                {h.date}
              </span>
            </div>
          ))}
        </div>
      </div>

      {/* 3. Leave Policy & Action Buttons Bar */}
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div className="flex flex-wrap items-center gap-2.5">
          <button
            type="button"
            onClick={() => setShowLeavePolicyModal(true)}
            className="px-4 py-2 rounded-xl font-bold text-xs border-2 transition bg-slate-700 border-slate-600 text-white hover:bg-slate-600 shadow-2xs"
          >
            Edit Leave Policies
          </button>
          <button
            type="button"
            onClick={() => { setLeaveError(null); setShowLeaveModal(true); }}
            className="px-4 py-2 rounded-xl font-bold text-xs bg-blue-600 hover:bg-blue-700 text-white shadow-2xs transition"
          >
            Apply for Leave
          </button>
          <button
            type="button"
            onClick={() => { setLeaveError(null); setShowUnscheduledLeaveModal(true); }}
            className="px-4 py-2 rounded-xl font-bold text-xs bg-amber-600 hover:bg-amber-700 text-white shadow-2xs transition"
          >
            Apply for Unscheduled Leave
          </button>
        </div>

        {/* Leave Quota Badges */}
        <div className="flex items-center gap-2 text-2xs font-extrabold text-slate-500 bg-white/80 border border-slate-200/80 px-3 py-1.5 rounded-xl shadow-2xs">
          <span className="text-slate-400">Balances:</span>
          <span className="text-blue-700 font-mono">EL: {leaveBalances ? leaveBalances.el.toFixed(2) : '—'}</span>
          <span>•</span>
          <span className="text-emerald-700 font-mono">SL: {leaveBalances ? leaveBalances.sl.toFixed(2) : '—'}</span>
          <span>•</span>
          <span className="text-purple-700 font-mono">RH: {leaveBalances ? leaveBalances.rh.toFixed(2) : '—'}</span>
          <span>•</span>
          <span className="text-slate-600 font-mono">CMPL: {leaveBalances ? leaveBalances.cmpl.toFixed(2) : '—'}</span>
        </div>
      </div>

      {/* 4. Two-Column Marking Grid */}
      <div className="grid grid-cols-1 lg:grid-cols-12 gap-6 md:gap-8">
        {/* Left Column: Action Area */}
        <div className="lg:col-span-7 space-y-6">
          {/* STATE A: NOT STARTED (START OF DAY) */}
          {sessionStatus === 'pending' && (
            <div className="bg-white/95 backdrop-blur-2xl border border-slate-200/80 rounded-[2.5rem] shadow-xs p-6 md:p-8">
              <h2 className="text-xl font-black text-slate-800 border-b border-slate-100 pb-4 mb-6 flex items-center gap-3">
                <div className="w-10 h-10 rounded-xl bg-emerald-100 flex items-center justify-center text-emerald-600 shadow-2xs shrink-0">
                  <Clock className="w-5 h-5" />
                </div>
                Start of Day
              </h2>

              <p className="text-slate-500 text-sm mb-6">
                Choose how you are starting today (between 8:55 AM and 9:30 AM).
              </p>

              <div className="space-y-6">
                {validationError && (
                  <div className="p-3.5 rounded-2xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-bold">
                    {validationError}
                  </div>
                )}

                {/* Choice Buttons */}
                <div className="flex flex-wrap gap-3">
                  <button
                    type="button"
                    onClick={() => {
                      void fetchOfficeLocationsFromDb().then((rows) => {
                        if (rows) setOfficeLocations(rows);
                      });
                      setStartType('in_office');
                      setValidationError(null);
                    }}
                    className={`px-8 py-3.5 font-black text-xs uppercase tracking-widest rounded-2xl border-2 transition active:scale-[0.98] ${startType === 'in_office'
                      ? 'bg-emerald-500 text-white border-emerald-600 shadow-sm'
                      : 'bg-emerald-50 text-emerald-700 border-emerald-200 hover:bg-emerald-100'
                      }`}
                  >
                    In Office
                  </button>
                  <button
                    type="button"
                    onClick={() => {
                      setStartType('out_of_office');
                      setValidationError(null);
                    }}
                    className={`px-8 py-3.5 font-black text-xs uppercase tracking-widest rounded-2xl border-2 transition active:scale-[0.98] ${startType === 'out_of_office'
                      ? 'bg-amber-500 text-white border-amber-600 shadow-sm'
                      : 'bg-amber-50 text-amber-700 border-amber-200 hover:bg-amber-100'
                      }`}
                  >
                    Out of Office
                  </button>
                </div>

                {/* In Office Location Picker (appears only after clicking In Office) */}
                {startType === 'in_office' && (
                  <div className="space-y-4 pt-4 border-t border-slate-100 animate-in">
                    <div>
                      <label className="block text-[0.6rem] font-black uppercase tracking-widest text-slate-400 mb-2 ml-1">
                        Workstation Location <span className="text-red-500">*</span>
                      </label>
                      <select
                        value={selectedLocation}
                        onChange={e => {
                          setSelectedLocation(e.target.value);
                          setValidationError(null);
                        }}
                        className="w-full bg-slate-50 border border-slate-200 rounded-2xl py-3 px-4 font-semibold text-sm text-slate-700 appearance-none cursor-pointer focus:ring-2 focus:ring-blue-500 outline-none"
                      >
                        <option value="">— Select Location —</option>
                        {activeOfficeLocations.map((loc) => (
                          <option key={loc.id} value={loc.location_name}>
                            {loc.location_name}
                          </option>
                        ))}
                        <option value="Others">Others</option>
                      </select>

                      {selectedLocation === 'Others' && (
                        <div className="mt-3">
                          <input
                            type="text"
                            placeholder="Specify Location"
                            value={customLocation}
                            onChange={e => {
                              setCustomLocation(e.target.value);
                              setValidationError(null);
                            }}
                            className="w-full bg-slate-50 border border-slate-200 rounded-2xl py-3 px-4 font-semibold text-sm text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none"
                          />
                        </div>
                      )}
                    </div>
                  </div>
                )}

                {/* Out of Office Field & Reason (appears only after clicking Out of Office) */}
                {startType === 'out_of_office' && (
                  <div className="space-y-4 pt-4 border-t border-slate-100 animate-in">
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                      <div>
                        <label className="block text-[0.6rem] font-black uppercase tracking-widest text-slate-400 mb-2 ml-1">
                          Field Location <span className="text-red-500">*</span>
                        </label>
                        <input
                          type="text"
                          placeholder="e.g. Field visit, Client site, Home"
                          value={oooFieldLocation}
                          onChange={e => {
                            setOooFieldLocation(e.target.value);
                            setValidationError(null);
                          }}
                          className="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-2xl font-semibold text-sm text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none"
                        />
                      </div>
                      <div>
                        <label className="block text-[0.6rem] font-black uppercase tracking-widest text-slate-400 mb-2 ml-1">
                          Reason <span className="text-red-500">*</span>
                        </label>
                        <textarea
                          rows={2}
                          placeholder="Purpose of visit / remote task"
                          value={oooReason}
                          onChange={e => {
                            setOooReason(e.target.value);
                            setValidationError(null);
                          }}
                          className="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-2xl font-semibold text-sm text-slate-700 resize-none focus:ring-2 focus:ring-blue-500 outline-none"
                        />
                      </div>
                    </div>
                  </div>
                )}

                {/* Start Recording Button (appears only after clicking In Office or Out of Office) */}
                {(startType === 'in_office' || startType === 'out_of_office') && (
                  <div className="pt-4 border-t border-slate-100 animate-in">
                    <button
                      type="button"
                      onClick={handleStartRecording}
                      className="bg-[#005af5] hover:bg-blue-700 text-white px-8 py-3.5 rounded-2xl font-black text-xs uppercase tracking-widest shadow-md shadow-blue-500/20 transition-all flex items-center gap-3 active:scale-95"
                    >
                      Start Recording
                      <Check className="w-4 h-4 stroke-[3]" />
                    </button>
                    <p className="text-xs text-slate-400 mt-3">
                      After saving, you can mark Out of Office or Mark End of Day.
                    </p>
                  </div>
                )}
              </div>
            </div>
          )}

          {/* STATE B: SHIFT IN PROGRESS */}
          {(sessionStatus === 'in_office' || sessionStatus === 'out_of_office') && (
            <div className="bg-white/95 backdrop-blur-2xl border border-slate-200/80 rounded-[2.5rem] shadow-xs p-6 md:p-8 animate-in">
              <h2 className="text-xl font-black text-slate-800 mb-1">
                Shift in Progress
              </h2>
              <p className="text-xs font-bold text-slate-400 uppercase tracking-widest mb-6">
                What would you like to do next?
              </p>

              {/* Lunch Countdown Banner */}
              {sessionStatus === 'out_of_office' && lunchDeadlineEpochMs && (
                <div className="mb-6 p-4 rounded-2xl border border-amber-200 bg-amber-50/90 text-amber-900 text-sm font-bold leading-relaxed">
                  <p className="text-[0.65rem] font-black uppercase tracking-widest text-amber-700 mb-1">
                    Lunch — Time Remaining
                  </p>
                  <p className="text-2xl font-black tabular-nums font-mono text-amber-900 mb-2">
                    {lunchTimeStr}
                  </p>
                  <p className="text-xs font-semibold text-amber-800/90">
                    You should mark In Office within 45 minutes. Otherwise you will not be able to Mark In Office if the time exceeds, and you will not be available on the Scheduler.
                  </p>
                </div>
              )}

              {/* Main Action Buttons */}
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                {sessionStatus === 'in_office' ? (
                  <button
                    type="button"
                    onClick={() => {
                      setShowOooForm(!showOooForm);
                      setShowReturnForm(false);
                    }}
                    className="flex items-center justify-center gap-3 p-4 sm:p-5 rounded-2xl border-2 border-amber-200 bg-amber-50 text-amber-800 hover:bg-amber-100 transition-all font-black text-xs uppercase tracking-widest shadow-2xs"
                  >
                    <Coffee className="w-5 h-5 text-amber-600" />
                    Out of Office
                  </button>
                ) : (
                  <button
                    type="button"
                    onClick={() => {
                      void fetchOfficeLocationsFromDb().then((rows) => {
                        if (rows) setOfficeLocations(rows);
                      });
                      setShowReturnForm(!showReturnForm);
                      setShowOooForm(false);
                      setValidationError(null);
                    }}
                    className="flex items-center justify-center gap-3 p-4 sm:p-5 rounded-2xl border-2 border-emerald-200 bg-emerald-50 text-emerald-800 hover:bg-emerald-100 transition-all font-black text-xs uppercase tracking-widest shadow-2xs"
                  >
                    <Building className="w-5 h-5 text-emerald-600" />
                    Return to Office
                  </button>
                )}

                <button
                  type="button"
                  onClick={handleMarkEndOfDay}
                  className="flex items-center justify-center gap-3 p-4 sm:p-5 rounded-2xl border-2 border-slate-200 bg-slate-50 text-slate-700 hover:bg-slate-100 transition-all font-black text-xs uppercase tracking-widest shadow-2xs"
                >
                  <LogOut className="w-5 h-5 text-slate-500" />
                  Mark End of Day
                </button>
              </div>

              {/* Expandable: Out of Office Form */}
              {showOooForm && sessionStatus === 'in_office' && (
                <div className="mt-6 pt-6 border-t border-slate-100 space-y-4 animate-in">
                  <div>
                    <label className="block text-[0.6rem] font-black uppercase tracking-widest text-slate-400 mb-2 ml-1">
                      Reason <span className="text-red-500">*</span>
                    </label>
                    <select
                      value={switchReasonCategory}
                      onChange={e => setSwitchReasonCategory(e.target.value as any)}
                      className="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-2xl font-semibold text-sm text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none"
                    >
                      <option value="">— Select reason —</option>
                      {!lunchAlreadyUsed && <option value="lunch">Lunch (45 Min Break)</option>}
                      <option value="other">Other (Field visit / Client site / Camp)</option>
                    </select>
                    {lunchAlreadyUsed && (
                      <p className="text-xs text-slate-400 mt-1.5">
                        Your lunch break for today is already recorded. Use Other for additional outings.
                      </p>
                    )}
                  </div>

                  {switchReasonCategory === 'other' && (
                    <div>
                      <label className="block text-[0.6rem] font-black uppercase tracking-widest text-slate-400 mb-2 ml-1">
                        Other (Describe) <span className="text-red-500">*</span>
                      </label>
                      <textarea
                        rows={2}
                        placeholder="e.g. Remote fiber diagnostic at Annex B"
                        value={switchReasonOther}
                        onChange={e => setSwitchReasonOther(e.target.value)}
                        className="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-2xl font-semibold text-sm text-slate-700 resize-none focus:ring-2 focus:ring-blue-500 outline-none"
                      />
                    </div>
                  )}

                  {(switchReasonCategory === 'lunch' || switchReasonCategory === 'other') && (
                    <div>
                      <label className="block text-[0.6rem] font-black uppercase tracking-widest text-slate-400 mb-2 ml-1">
                        Location <span className="text-red-500">*</span>
                      </label>
                      <input
                        type="text"
                        placeholder="e.g. Cafeteria, Nearby, Remote Facility"
                        value={switchLocation}
                        onChange={e => setSwitchLocation(e.target.value)}
                        className="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-2xl font-semibold text-sm text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none"
                      />
                    </div>
                  )}

                  {switchReasonCategory && (
                    <button
                      type="button"
                      onClick={handleConfirmOutOfOffice}
                      className="bg-amber-500 hover:bg-amber-600 text-white px-7 py-3 rounded-2xl font-black text-xs uppercase tracking-widest shadow-md transition-all"
                    >
                      Confirm — Mark Out of Office
                    </button>
                  )}
                </div>
              )}

              {/* Expandable: Return to Office Form */}
              {showReturnForm && sessionStatus === 'out_of_office' && (
                <div className="mt-6 pt-6 border-t border-slate-100 space-y-4 animate-in">
                  {validationError && (
                    <div className="p-3.5 rounded-2xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-bold">
                      {validationError}
                    </div>
                  )}
                  <div>
                    <label className="block text-[0.6rem] font-black uppercase tracking-widest text-slate-400 mb-2 ml-1">
                      New Workstation Location <span className="text-red-500">*</span>
                    </label>
                    <select
                      value={returnLocation}
                      onChange={e => {
                        setReturnLocation(e.target.value);
                        setValidationError(null);
                      }}
                      className="w-full bg-slate-50 border border-slate-200 rounded-2xl py-3 px-4 font-semibold text-sm text-slate-700 appearance-none cursor-pointer focus:ring-2 focus:ring-blue-500 outline-none"
                    >
                      <option value="">— Select Location —</option>
                      {activeOfficeLocations.map((loc) => (
                        <option key={loc.id} value={loc.location_name}>
                          {loc.location_name}
                        </option>
                      ))}
                      <option value="Others">Others</option>
                    </select>

                    {returnLocation === 'Others' && (
                      <div className="mt-3">
                        <input
                          type="text"
                          placeholder="Specify workstation location..."
                          value={returnLocationCustom}
                          onChange={e => {
                            setReturnLocationCustom(e.target.value);
                            setValidationError(null);
                          }}
                          className="w-full bg-slate-50 border border-slate-200 rounded-2xl py-3 px-4 font-semibold text-sm text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none"
                        />
                      </div>
                    )}
                  </div>

                  <button
                    type="button"
                    onClick={handleConfirmReturnToOffice}
                    className="bg-emerald-600 hover:bg-emerald-700 text-white px-7 py-3 rounded-2xl font-black text-xs uppercase tracking-widest shadow-md transition-all"
                  >
                    Confirm — Mark In Office
                  </button>
                </div>
              )}
            </div>
          )}

          {/* STATE C: WORKDAY FINALIZED */}
          {sessionStatus === 'completed' && (
            <div className="bg-emerald-50/70 backdrop-blur-xl border border-emerald-200 p-8 sm:p-10 rounded-[2.5rem] text-center shadow-xs animate-in">
              <div className="w-16 h-16 bg-emerald-500 text-white rounded-3xl flex items-center justify-center mx-auto mb-4 shadow-lg shadow-emerald-200">
                <Check className="w-8 h-8 stroke-[3]" />
              </div>
              <h3 className="text-2xl font-black text-emerald-950 mb-2">
                Workday Finalized
              </h3>
              <p className="text-sm font-bold text-emerald-700 max-w-sm mx-auto">
                Your total hours and activities for today have been submitted to the duty registry.
              </p>
              <div className="mt-6 inline-flex items-center gap-2 bg-white/80 border border-emerald-200 px-4 py-2 rounded-xl text-xs font-black text-emerald-800">
                <Clock className="w-4 h-4 text-emerald-600" />
                Shift Log Complete ({logs.length} logged checkpoints)
              </div>
            </div>
          )}
        </div>

        {/* Right Column: Today's Record Timeline */}
        <div className="lg:col-span-5">
          <div className="bg-white/90 backdrop-blur-xl rounded-[2.5rem] border border-slate-200/80 p-6 md:p-7 shadow-xs h-full">
            <h3 className="text-lg font-black text-slate-800 mb-6 flex items-center gap-3">
              <div className="w-8 h-8 rounded-lg bg-blue-50 border border-blue-100 flex items-center justify-center text-blue-600">
                <Clock className="w-4 h-4" />
              </div>
              Today's Record
            </h3>

            {logs.length === 0 ? (
              <div className="py-16 text-center text-slate-300 flex flex-col items-center gap-3">
                <Clock className="w-12 h-12 stroke-[1]" />
                <p className="text-xs font-black uppercase tracking-[0.2em] text-slate-400">
                  No Activity Logged
                </p>
                <p className="text-2xs text-slate-400 max-w-[200px]">
                  Use the start of day controls on the left to begin recording your shift.
                </p>
              </div>
            ) : (
              <div className="space-y-6 relative before:absolute before:left-[21px] before:top-4 before:bottom-4 before:w-[2px] before:bg-slate-100">
                {logs.map((entry) => {
                  const isEnd = entry.action === 'end_of_day';
                  const isOoo = entry.action === 'switch_out_of_office' || entry.action === 'start_out_of_office';
                  const isReturn = entry.action === 'switch_in_office';

                  let dotBg = 'bg-blue-600 text-white';
                  if (isEnd) dotBg = 'bg-red-500 text-white';
                  else if (isOoo) dotBg = 'bg-amber-500 text-white';
                  else if (isReturn) dotBg = 'bg-emerald-600 text-white';

                  return (
                    <div key={entry.id} className="relative pl-14 min-h-[44px] group">
                      {/* Node circle */}
                      <div className={`absolute left-0 top-0 w-11 h-11 rounded-full border-4 border-white shadow-xs flex items-center justify-center z-10 ${dotBg}`}>
                        {isEnd ? (
                          <Check className="w-5 h-5 stroke-[2.5]" />
                        ) : isOoo ? (
                          <Coffee className="w-4 h-4" />
                        ) : (
                          <Clock className="w-4 h-4" />
                        )}
                      </div>

                      {/* Header line */}
                      <div className="flex justify-between items-start gap-2 mb-1 min-w-0">
                        <h4 className="font-black text-slate-800 text-sm leading-tight">
                          {entry.label}
                        </h4>
                        <span className="text-[0.65rem] font-bold text-blue-600 bg-blue-50 px-2 py-0.5 rounded-full border border-blue-100 whitespace-nowrap shrink-0">
                          {entry.time}
                        </span>
                      </div>

                      {/* Location */}
                      {entry.location && (
                        <p className="text-[0.7rem] font-bold text-slate-400 flex items-center gap-1.5 mt-0.5">
                          <MapPin className="w-3 h-3 text-slate-400 shrink-0" />
                          <span className="truncate">{entry.location}</span>
                        </p>
                      )}

                      {/* Reason quote */}
                      {entry.reason && (
                        <div className="mt-2 p-2.5 bg-slate-50/90 rounded-xl text-[0.7rem] font-medium text-slate-600 border border-slate-100 italic leading-relaxed">
                          &ldquo;{entry.reason}&rdquo;
                        </div>
                      )}
                    </div>
                  );
                })}
              </div>
            )}
          </div>
        </div>
      </div>

      {/* 5. My leave requests */}
      <MyLeaveRequests
        userId={String(user?.id || '')}
        refreshKey={leaveListVersion}
        onChanged={() => void refreshLeaveBalances()}
      />

      {/* ------------------------------------------------------------- */}
      {/* MODAL: APPLY FOR LEAVE */}
      {/* ------------------------------------------------------------- */}
      {showLeaveModal && (
        <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl border border-slate-100 animate-scale-up">
            <div className="flex items-center justify-between pb-4 border-b border-slate-100">
              <div className="flex items-center gap-2.5">
                <div className="w-9 h-9 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center font-bold">
                  <Calendar className="w-4 h-4" />
                </div>
                <div>
                  <h3 className="font-extrabold text-base text-slate-900">Apply for Leave</h3>
                  <p className="text-2xs text-slate-400">Consultant & IT Support Leave Gateway</p>
                </div>
              </div>
              <button
                type="button"
                onClick={() => setShowLeaveModal(false)}
                className="p-1.5 text-slate-400 hover:text-slate-700 hover:bg-slate-100 rounded-xl transition"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            {leaveError && (
              <p role="alert" className="mt-4 rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-semibold text-rose-700">
                {leaveError}
              </p>
            )}

            <form onSubmit={handleApplyLeaveSubmit} className="space-y-4 mt-4">
              <div>
                <label className="block text-3xs font-extrabold uppercase text-slate-400 mb-1">
                  Leave Type *
                </label>
                <select
                  value={leaveForm.type}
                  onChange={e => setLeaveForm({ ...leaveForm, type: e.target.value })}
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-bold focus:outline-none focus:ring-2 focus:ring-blue-500"
                >
                  <option value="Earned Leave (EL)">Paid / Earned Leave (EL) — {leaveBalances ? leaveBalances.el : '…'} days available</option>
                  <option value="Sick Leave (SL)">Sick Leave (SL) — {leaveBalances ? leaveBalances.sl : '…'} days available (Medical Cert required)</option>
                  <option value="Casual Leave (CL)">Casual Leave (CL) — {leaveBalances ? leaveBalances.sl : '…'} days available (shared with Sick Leave)</option>
                  <option value="Restricted Holiday (RH)">Restricted Holiday (RH) — {leaveBalances ? leaveBalances.rh : '…'} days available</option>
                  <option value="Compensatory Off (CMPL)">Complimentary Leave (CMPL) — {leaveBalances ? leaveBalances.cmpl : '…'} days available</option>
                </select>
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-3xs font-extrabold uppercase text-slate-400 mb-1">
                    Start Date *
                  </label>
                  <input
                    type="date"
                    required
                    value={leaveForm.startDate}
                    onChange={e => setLeaveForm({ ...leaveForm, startDate: e.target.value })}
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-bold focus:outline-none focus:ring-2 focus:ring-blue-500"
                  />
                </div>
                <div>
                  <label className="block text-3xs font-extrabold uppercase text-slate-400 mb-1">
                    End Date *
                  </label>
                  <input
                    type="date"
                    required
                    min={leaveForm.startDate}
                    value={leaveForm.endDate}
                    onChange={e => setLeaveForm({ ...leaveForm, endDate: e.target.value })}
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-bold focus:outline-none focus:ring-2 focus:ring-blue-500"
                  />
                </div>
              </div>

              <div>
                <label className="block text-3xs font-extrabold uppercase text-slate-400 mb-1">
                  Duty Handover Member *
                </label>
                <select
                  required
                  value={leaveForm.handover}
                  onChange={e => setLeaveForm({ ...leaveForm, handover: e.target.value })}
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-bold focus:outline-none focus:ring-2 focus:ring-blue-500"
                >
                  <option value="">-- Select Staff Member --</option>
                  {activeHandoverStaff.map(s => (
                    <option key={s.id} value={s.full_name}>
                      {s.full_name} ({s.role})
                    </option>
                  ))}
                </select>
              </div>

              <div>
                <label className="block text-3xs font-extrabold uppercase text-slate-400 mb-1">
                  Reason / Handover Notes *
                </label>
                <textarea
                  rows={3}
                  required
                  value={leaveForm.reason}
                  onChange={e => setLeaveForm({ ...leaveForm, reason: e.target.value })}
                  placeholder="State reason for leave and critical systems handover details..."
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-medium focus:outline-none focus:ring-2 focus:ring-blue-500 resize-none"
                />
              </div>

              <div className="flex items-center justify-end gap-2.5 pt-4 border-t border-slate-100">
                <button
                  type="button"
                  onClick={() => setShowLeaveModal(false)}
                  className="px-4 py-2 border border-slate-200 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-50 transition"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  disabled={leaveSaving}
                  className="px-5 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold shadow-sm transition disabled:opacity-50"
                >
                  {leaveSaving ? 'Submitting…' : 'Submit Application'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* MODAL: APPLY FOR UNSCHEDULED LEAVE */}
      {/* ------------------------------------------------------------- */}
      {showUnscheduledLeaveModal && (
        <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl border border-slate-100 animate-scale-up">
            <div className="flex items-center justify-between pb-4 border-b border-slate-100">
              <div className="flex items-center gap-2.5">
                <div className="w-9 h-9 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center font-bold">
                  <AlertCircle className="w-4 h-4" />
                </div>
                <div>
                  <h3 className="font-extrabold text-base text-slate-900">Unscheduled Emergency Leave</h3>
                  <p className="text-2xs text-slate-400">Notice exemption emergency logging</p>
                </div>
              </div>
              <button
                type="button"
                onClick={() => setShowUnscheduledLeaveModal(false)}
                className="p-1.5 text-slate-400 hover:text-slate-700 hover:bg-slate-100 rounded-xl transition"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            {leaveError && (
              <p role="alert" className="mt-4 rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-semibold text-rose-700">
                {leaveError}
              </p>
            )}

            <form onSubmit={handleApplyUnscheduledSubmit} className="space-y-4 mt-4">
              <div>
                <label className="block text-3xs font-extrabold uppercase text-slate-400 mb-1">
                  Leave Date *
                </label>
                <input
                  type="date"
                  required
                  value={unscheduledForm.date}
                  onChange={e => setUnscheduledForm({ ...unscheduledForm, date: e.target.value })}
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-bold focus:outline-none focus:ring-2 focus:ring-blue-500"
                />
              </div>

              <div>
                <label className="block text-3xs font-extrabold uppercase text-slate-400 mb-1">
                  Duty Handover Member *
                </label>
                <select
                  required
                  value={unscheduledForm.handover}
                  onChange={e => setUnscheduledForm({ ...unscheduledForm, handover: e.target.value })}
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-bold focus:outline-none focus:ring-2 focus:ring-blue-500"
                >
                  <option value="">-- Select Staff Member --</option>
                  {activeHandoverStaff.map(s => (
                    <option key={s.id} value={s.full_name}>
                      {s.full_name} ({s.role})
                    </option>
                  ))}
                </select>
              </div>

              <div>
                <label className="block text-3xs font-extrabold uppercase text-slate-400 mb-1">
                  Emergency Explanation / Reason *
                </label>
                <textarea
                  rows={3}
                  required
                  value={unscheduledForm.reason}
                  onChange={e => setUnscheduledForm({ ...unscheduledForm, reason: e.target.value })}
                  placeholder="Explain why advance 7-day EL notice could not be provided..."
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-medium focus:outline-none focus:ring-2 focus:ring-blue-500 resize-none"
                />
                <p className="text-[10px] text-amber-700 mt-1 font-semibold">
                  Notice: Unscheduled leave without prior notice or medical certificate may be treated as Unpaid Leave (UPL).
                </p>
              </div>

              <div className="flex items-center justify-end gap-2.5 pt-4 border-t border-slate-100">
                <button
                  type="button"
                  onClick={() => setShowUnscheduledLeaveModal(false)}
                  className="px-4 py-2 border border-slate-200 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-50 transition"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  disabled={leaveSaving}
                  className="px-5 py-2 bg-amber-600 hover:bg-amber-700 text-white rounded-xl text-xs font-bold shadow-sm transition disabled:opacity-50"
                >
                  {leaveSaving ? 'Submitting…' : 'Submit Emergency Leave'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* MODAL: LEAVE POLICIES */}
      {/* ------------------------------------------------------------- */}
      {showLeavePolicyModal && (
        <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl border border-slate-100 animate-scale-up">
            <div className="flex items-center justify-between pb-4 border-b border-slate-100">
              <div className="flex items-center gap-2.5">
                <div className="w-9 h-9 rounded-xl bg-slate-100 text-slate-700 flex items-center justify-center font-bold">
                  <FileText className="w-4 h-4" />
                </div>
                <div>
                  <h3 className="font-extrabold text-base text-slate-900">CSSB Consultant & Staff Leave Policy</h3>
                  <p className="text-2xs text-slate-400">Institutional Governance Handbook</p>
                </div>
              </div>
              <button
                type="button"
                onClick={() => setShowLeavePolicyModal(false)}
                className="p-1.5 text-slate-400 hover:text-slate-700 hover:bg-slate-100 rounded-xl transition"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            <div className="space-y-4 my-4 text-xs text-slate-600 leading-relaxed max-h-[60vh] overflow-y-auto pr-1">
              <div className="p-3.5 bg-blue-50/70 border border-blue-100 rounded-2xl">
                <h4 className="font-black text-blue-900 mb-1">1. Earned Leave (EL) — 12 Days Annual</h4>
                <p className="text-blue-800">
                  Annual entitlement is 12 days, earned gradually at 1 day for every 20 working days completed. Requires 7 calendar days advance notice.
                </p>
              </div>

              <div className="p-3.5 bg-emerald-50/70 border border-emerald-100 rounded-2xl">
                <h4 className="font-black text-emerald-900 mb-1">2. Sick Leave (SL) — 8 Days Annual</h4>
                <p className="text-emerald-800">
                  SL is 8 days per year. A certified medical practitioner certificate is mandatory for any sickness absence exceeding 1 day.
                </p>
              </div>

              <div className="p-3.5 bg-purple-50/70 border border-purple-100 rounded-2xl">
                <h4 className="font-black text-purple-900 mb-1">3. Restricted Holidays (RH) — 2 Days</h4>
                <p className="text-purple-800">
                  Employees may avail 2 festival or religious days of their choice annually, excluding mandatory declared national holidays.
                </p>
              </div>

              <div className="p-3.5 bg-amber-50/70 border border-amber-100 rounded-2xl">
                <h4 className="font-black text-amber-900 mb-1">4. Shift Attendance & 45-Min Lunch Policy</h4>
                <p className="text-amber-800">
                  Daily morning login opens at 8:55 AM and closes at 9:30 AM. Out-of-office lunch breaks have a maximum 45-minute countdown.
                </p>
              </div>
            </div>

            <div className="flex justify-end pt-3 border-t border-slate-100">
              <button
                type="button"
                onClick={() => setShowLeavePolicyModal(false)}
                className="px-5 py-2 bg-slate-900 text-white rounded-xl text-xs font-bold hover:bg-slate-800 transition"
              >
                Close Policies
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
};

