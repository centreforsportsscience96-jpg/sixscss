import React, { useCallback, useEffect, useMemo, useState } from 'react';
import {
  CheckCircle2,
  Clock,
  GraduationCap,
  LocateFixed,
  MapPin,
  Plus,
  Save,
  Shield,
  Users,
  X,
} from 'lucide-react';
import { useAuth } from '../context/AuthContext';
import { apiDeleteRecord, apiGetTableResult, apiInsertRecord, apiUpdateRecord } from '../lib/db';
import {
  AttendanceRuleItem,
  createOfficeLocationInDb,
  DeclaredHoliday,
  DEFAULT_WEEKDAYS,
  deleteOfficeLocationInDb,
  fetchAllAttendanceSettingsFromDb,
  fetchOfficeLocationsFromDb,
  LeavePolicySettings,
  loadAccessDeadlines,
  loadAttendanceRules,
  loadDeclaredHolidays,
  loadLeavePolicy,
  loadLeavePolicyFromDb,
  loadElCycles,
  saveElCycles,
  loadUserLeaveBalances,
  EL_ELIGIBLE_ROLES,
  ElCycleEntry,
  loadCmplBalances,
  saveCmplBalances,
  buildCmplAllocation,
  CMPL_ELIGIBLE_ROLES,
  CmplBalanceEntry,
  loadNationalHolidays,
  loadOfficeLocations,
  NationalHolidaysConfig,
  OfficeLocationItem,
  saveAccessDeadlines,
  saveAttendanceRules,
  saveDeclaredHolidays,
  saveLeavePolicy,
  saveNationalHolidays,
  updateOfficeLocationInDb,
  saveOfficeLocations,
} from '../lib/attendanceRegistryService';
import { InternAttendanceHub, StaffAttendanceHub } from '../components/AttendanceSubViews';
import { BookingDaysPanel } from '../components/BookingDaysPanel';
import {
  formatLeaveCycleRange,
  LeaveBalances,
  parseDateInput,
  todayYmd as accrualTodayYmd,
  userLeaveYearBounds,
} from '../lib/leaveAccrual';
import { DEMO_HOLIDAYS } from '../lib/supabase';
import { HolidayChangeModal } from '../components/HolidayChangeModal';

export interface AttendanceViewProps {
  initialTab?: 'staff' | 'interns' | 'holidays';
}

type ITAttendanceTab =
  | 'control'
  | 'lockout'
  | 'locations'
  | 'national-holidays'
  | 'leave-policies'
  | 'rules';

export const AttendanceView: React.FC<AttendanceViewProps> = ({ initialTab = 'staff' }) => {
  const { role, usersList } = useAuth();
  const isITSupport = role === 'IT Support';
  const canDeclareHolidays = isITSupport || role === 'Admin' || role === 'Super Admin';
  const isITConsole = role === 'IT Support' || role === 'Super Admin';

  const [subView, setSubView] = useState<'main' | 'staff_hub' | 'intern_hub'>('main');
  const [activeTab, setActiveTab] = useState<ITAttendanceTab>(() => {
    if (initialTab === 'holidays') return 'control';
    return 'control';
  });

  useEffect(() => {
    setSubView('main');
    if (initialTab === 'holidays') {
      setActiveTab('control');
    }
  }, [initialTab, role]);

  const [bannerMsg, setBannerMsg] = useState<{ type: 'success' | 'error'; text: string } | null>(
    null
  );

  // Declared Holidays (seed from localStorage or DEMO_HOLIDAYS)
  const [declaredHolidays, setDeclaredHolidays] = useState<DeclaredHoliday[]>(() =>
    loadDeclaredHolidays(
      DEMO_HOLIDAYS.map((h) => ({
        holiday_date: h.holiday_date,
        holiday_name: h.holiday_name,
      }))
    )
  );
  const [showHolidayModal, setShowHolidayModal] = useState(false);
  const [holidayDraftRows, setHolidayDraftRows] = useState<DeclaredHoliday[]>([
    { holiday_date: new Date().toISOString().slice(0, 10), holiday_name: '' },
  ]);

  const [holidayVersion, setHolidayVersion] = useState(0);
  const [savingHolidays, setSavingHolidays] = useState(false);
  /** Waiting for a yes: delete this holiday, or move it when `updated` is given */
  const [holidayToConfirm, setHolidayToConfirm] = useState<{ holiday: DeclaredHoliday; updated?: DeclaredHoliday } | null>(null);

  /** The database list is the real one; returns null when it could not be read. */
  const reloadHolidays = useCallback(async (): Promise<DeclaredHoliday[] | null> => {
    const res = await apiGetTableResult<any>('staff_holidays', { orderBy: 'holiday_date', ascending: true });
    if (!res.success) return null;
    const rows = res.data
      .map((r: any) => ({
        holiday_date: String(r.holiday_date || r.date || '').slice(0, 10),
        holiday_name: String(r.holiday_name || r.name || ''),
      }))
      .filter((r) => Boolean(r.holiday_date));
    setDeclaredHolidays(rows);
    saveDeclaredHolidays(rows);
    setHolidayVersion((v) => v + 1);
    return rows;
  }, []);

  useEffect(() => {
    let active = true;
    void reloadHolidays();

    fetchOfficeLocationsFromDb()
      .then((dbLocs) => {
        if (!active || !dbLocs) return;
        setLocations(dbLocs);
        if (dbLocs.length > 0) {
          setSelectedGeoLocId((prev) =>
            dbLocs.some((l) => String(l.id) === prev) ? prev : String(dbLocs[0].id)
          );
        }
      })
      .catch(() => { });

    fetchAllAttendanceSettingsFromDb()
      .then((settings) => {
        if (!active || !settings) return;
        if (settings.deadlines) setDeadlines(settings.deadlines);
        if (settings.nationalHolidays) setNationalHolidays(settings.nationalHolidays);
        if (settings.leavePolicy) setLeavePolicy(settings.leavePolicy);
        if (settings.rules) setRules(settings.rules);
      })
      .catch(() => { });

    return () => {
      active = false;
    };
  }, []);

  // Access Deadlines State
  const [deadlines, setDeadlines] = useState(() => loadAccessDeadlines());

  // Office Locations & Geo-Fencing State
  const [locations, setLocations] = useState<OfficeLocationItem[]>(() => loadOfficeLocations());
  const [selectedGeoLocId, setSelectedGeoLocId] = useState<string>(() => {
    const first = loadOfficeLocations()[0];
    return first ? String(first.id) : '';
  });
  const [geoLat, setGeoLat] = useState<string>('');
  const [geoLng, setGeoLng] = useState<string>('');
  const [geoRadius, setGeoRadius] = useState<string>('100');
  const [showAddLocation, setShowAddLocation] = useState(false);
  const [newLocName, setNewLocName] = useState('');
  const [newLocLat, setNewLocLat] = useState('');
  const [newLocLng, setNewLocLng] = useState('');
  const [newLocRadius, setNewLocRadius] = useState('100');
  const [editingLoc, setEditingLoc] = useState<OfficeLocationItem | null>(null);

  useEffect(() => {
    const chosen = locations.find((l) => String(l.id) === selectedGeoLocId);
    if (chosen) {
      setGeoLat(chosen.latitude !== null ? String(chosen.latitude) : '');
      setGeoLng(chosen.longitude !== null ? String(chosen.longitude) : '');
      setGeoRadius(String(chosen.geofence_radius || 100));
    } else {
      setGeoLat('');
      setGeoLng('');
      setGeoRadius('100');
    }
  }, [selectedGeoLocId, locations]);

  // National Holidays
  const [nationalHolidays, setNationalHolidays] = useState<NationalHolidaysConfig>(() =>
    loadNationalHolidays()
  );

  // Leave Policy
  const [leavePolicy, setLeavePolicy] = useState<LeavePolicySettings>(() => loadLeavePolicy());
  const [resetElUserId, setResetElUserId] = useState('');

  // Complimentary leave allocations (Supabase app_settings attendance_cmpl_balances; IT Support / Super Admin write)
  const canAllocateCmpl = role === 'IT Support' || role === 'Super Admin';
  const [cmplBalances, setCmplBalances] = useState<Record<string, CmplBalanceEntry>>({});
  const [cmplDrafts, setCmplDrafts] = useState<Record<string, string>>({});
  const [cmplSaving, setCmplSaving] = useState(false);
  const cmplStaff = useMemo(
    () =>
      (usersList || [])
        .filter((u) => u.is_active !== false && CMPL_ELIGIBLE_ROLES.includes(u.role))
        .sort(
          (a, b) =>
            CMPL_ELIGIBLE_ROLES.indexOf(a.role) - CMPL_ELIGIBLE_ROLES.indexOf(b.role) ||
            String(a.full_name || '').localeCompare(String(b.full_name || ''))
        ),
    [usersList]
  );
  const applyCmplBalances = (map: Record<string, CmplBalanceEntry>) => {
    setCmplBalances(map);
    const drafts: Record<string, string> = {};
    Object.entries(map).forEach(([uid, entry]) => {
      drafts[uid] = entry && entry.balance > 0 ? String(entry.balance) : '0';
    });
    setCmplDrafts(drafts);
  };
  useEffect(() => {
    let active = true;
    loadCmplBalances()
      .then((map) => { if (active) applyCmplBalances(map); })
      .catch(() => { });
    return () => { active = false; };
  }, []);
  // ---- Earned-leave accrual (legacy it_attendance.php EL tools + it_leave_management.php probation cycles) ----
  const canManageEl = role === 'IT Support' || role === 'Super Admin';
  const [elCycles, setElCycles] = useState<Record<string, ElCycleEntry>>({});
  const [elBalances, setElBalances] = useState<Record<string, LeaveBalances>>({});
  const [elLoading, setElLoading] = useState(false);
  const [elBusy, setElBusy] = useState(false);
  const [cycleDrafts, setCycleDrafts] = useState<Record<string, string>>({});
  const elStaff = useMemo(
    () =>
      (usersList || [])
        .filter((u) => u.is_active !== false && EL_ELIGIBLE_ROLES.includes(u.role))
        .sort(
          (a, b) =>
            EL_ELIGIBLE_ROLES.indexOf(a.role) - EL_ELIGIBLE_ROLES.indexOf(b.role) ||
            String(a.full_name || '').localeCompare(String(b.full_name || ''))
        ),
    [usersList]
  );
  const refreshElBalances = async (cyclesOverride?: Record<string, ElCycleEntry>) => {
    setElLoading(true);
    try {
      const [policy, cycles] = await Promise.all([
        loadLeavePolicyFromDb(),
        cyclesOverride ? Promise.resolve(cyclesOverride) : loadElCycles(),
      ]);
      setElCycles(cycles);
      const drafts: Record<string, string> = {};
      Object.entries(cycles).forEach(([uid, entry]) => {
        if (entry?.start_date) drafts[uid] = entry.start_date;
      });
      setCycleDrafts(drafts);
      const results = await Promise.all(
        elStaff.map(async (u) => [String(u.id), await loadUserLeaveBalances(String(u.id), { policy, cycles })] as const)
      );
      const next: Record<string, LeaveBalances> = {};
      results.forEach(([uid, bal]) => {
        if (bal) next[uid] = bal;
      });
      setElBalances(next);
    } finally {
      setElLoading(false);
    }
  };
  useEffect(() => {
    if (elStaff.length > 0) void refreshElBalances();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [elStaff.length]);

  /** Legacy bulk_fix_it_support_el: correct rows saved with role 'Admin' for these roles, then re-sync EL. */
  const handleFixSyncEl = async () => {
    if (!canManageEl) return;
    setElBusy(true);
    try {
      const fixRoles = ['IT Support', 'Frontdesk', 'Front Desk', 'Super Admin'];
      const bulkUsers = (usersList || []).filter((u) => u.is_active !== false && fixRoles.includes(u.role));
      let fixedTotal = 0;
      let failed = 0;
      for (const u of bulkUsers) {
        const res = await apiGetTableResult<any>('staff_attendance', { eq: { user_id: String(u.id), role: 'Admin' } });
        if (!res.success) {
          failed++;
          continue;
        }
        for (const row of res.data) {
          const upd = await apiUpdateRecord('staff_attendance', Number(row.id), {
            role: u.role,
            updated_at: new Date().toISOString(),
          });
          if (upd.success) fixedTotal++;
          else failed++;
        }
      }
      await refreshElBalances();
      setBannerMsg({
        type: failed > 0 ? 'error' : 'success',
        text:
          `EL accrual fixed and synced for ${bulkUsers.length} IT Support/Frontdesk/Super Admin user(s). ` +
          `Corrected ${fixedTotal} attendance record(s) with wrong role.` +
          (failed > 0 ? ` ${failed} record(s) could not be updated.` : ' All balances are now up to date.'),
      });
    } finally {
      setElBusy(false);
    }
  };

  /** Legacy leave_policy_reset_user_el_accrual: personal cycle from today, no carry-forward. */
  const handleResetElAccrual = async () => {
    if (!canManageEl) return;
    if (!resetElUserId) {
      setBannerMsg({ type: 'error', text: 'Select a user to reset earned leave accrual.' });
      return;
    }
    const target = elStaff.find((u) => String(u.id) === resetElUserId);
    if (!target) {
      setBannerMsg({ type: 'error', text: 'Invalid user for EL accrual reset.' });
      return;
    }
    setElBusy(true);
    try {
      const latest = await loadElCycles();
      const today = accrualTodayYmd();
      const next = { ...latest, [resetElUserId]: { start_date: today, set_at: new Date().toISOString(), reason: 'reset' as const } };
      const res = await saveElCycles(next);
      if (!res.success) {
        setBannerMsg({ type: 'error', text: res.error || 'Could not reset earned leave accrual.' });
        return;
      }
      await refreshElBalances(next);
      const policy = await loadLeavePolicyFromDb();
      const range = formatLeaveCycleRange(userLeaveYearBounds(today, policy, today));
      setBannerMsg({
        type: 'success',
        text:
          'Earned leave accrual was reset for the selected user. Their EL balance now follows attendance from today ' +
          `within their leave year (${range}), with no carry-forward from the previous leave year.`,
      });
      setResetElUserId('');
    } finally {
      setElBusy(false);
    }
  };

  /** Legacy ajax_it_save_probation_cycle.php: set or clear personal cycle start dates. */
  const handleSaveElCycles = async () => {
    if (!canManageEl) return;
    setElBusy(true);
    try {
      const latest = await loadElCycles();
      const next: Record<string, ElCycleEntry> = { ...latest };
      const errors: string[] = [];
      let updated = 0;
      elStaff.forEach((u) => {
        const uid = String(u.id);
        const draft = String(cycleDrafts[uid] ?? '').trim();
        const current = latest[uid]?.start_date || '';
        if (draft === current) return;
        if (draft === '') {
          delete next[uid];
          updated++;
          return;
        }
        const parsed = parseDateInput(draft);
        if (!parsed) {
          errors.push(`Invalid date for ${u.full_name || u.username}.`);
          return;
        }
        next[uid] = { start_date: parsed, set_at: new Date().toISOString(), reason: 'probation' };
        updated++;
      });
      if (updated === 0) {
        setBannerMsg({ type: errors.length ? 'error' : 'success', text: errors.join(' ') || 'Nothing updated.' });
        return;
      }
      const res = await saveElCycles(next);
      if (!res.success) {
        setBannerMsg({ type: 'error', text: res.error || 'Could not save personal cycles.' });
        return;
      }
      await refreshElBalances(next);
      setBannerMsg({
        type: errors.length ? 'error' : 'success',
        text: `Updated personal cycle for ${updated} staff member(s). EL balances recalculated.${errors.length ? ' ' + errors.join(' ') : ''}`,
      });
    } finally {
      setElBusy(false);
    }
  };

  const handleSaveCmplBalances = async () => {
    if (!canAllocateCmpl) return;
    setCmplSaving(true);
    try {
      // Re-read first so allocations saved elsewhere since this page loaded are kept.
      const latest = await loadCmplBalances();
      const now = new Date();
      const next: Record<string, CmplBalanceEntry> = { ...latest };
      let changed = 0;
      cmplStaff.forEach((u) => {
        const uid = String(u.id);
        const raw = cmplDrafts[uid];
        if (raw === undefined || raw === '') return;
        next[uid] = buildCmplAllocation(Number(raw), now);
        changed++;
      });
      const res = await saveCmplBalances(next);
      if (!res.success) {
        setBannerMsg({ type: 'error', text: res.error || 'Could not save complimentary leave.' });
        return;
      }
      applyCmplBalances(next);
      setBannerMsg({
        type: 'success',
        text: changed > 0 ? `Updated complimentary leave for ${changed} staff member(s).` : 'Nothing updated.',
      });
    } finally {
      setCmplSaving(false);
    }
  };

  // Attendance Rules
  const [rules, setRules] = useState<AttendanceRuleItem[]>(() => loadAttendanceRules());
  const [showAddRule, setShowAddRule] = useState(false);
  const [editingRule, setEditingRule] = useState<AttendanceRuleItem | null>(null);
  const [ruleForm, setRuleForm] = useState<{
    rule_name: string;
    rule_description: string;
    applicable_to: AttendanceRuleItem['applicable_to'];
    rule_value: string;
  }>({
    rule_name: '',
    rule_description: '',
    applicable_to: 'All',
    rule_value: '',
  });

  const specialistUsers = useMemo(
    () =>
      usersList.filter((u) => {
        const r = (u.role || '').toLowerCase();
        return r.includes('specialist') || r.includes('centre head') || r.includes('department');
      }),
    [usersList]
  );

  // Non-IT/Super Admin roles (e.g., Front Desk Staff Presence Hub, Director, Centre Head) render the Staff Attendance Hub directly
  if (!isITConsole) {
    return <StaffAttendanceHub isITSupport={false} />;
  }

  if (subView === 'staff_hub') {
    return (
      <StaffAttendanceHub onBack={() => setSubView('main')} isITSupport={isITSupport} />
    );
  }

  if (subView === 'intern_hub') {
    return <InternAttendanceHub onBack={() => setSubView('main')} />;
  }

  // ---- Declared Holidays Handlers ----
  /** Adds the dates that are not declared yet. Returns an error message, or null when all were saved. */
  const declareHolidays = async (rows: DeclaredHoliday[], holidayType: string): Promise<string | null> => {
    const existing = await reloadHolidays();
    if (!existing) return 'The holiday list could not be read. Please try again.';
    const seen = new Set(existing.map((h) => h.holiday_date));
    const failed: string[] = [];
    let why = '';
    for (const h of rows) {
      if (seen.has(h.holiday_date)) continue;
      seen.add(h.holiday_date);
      const res = await apiInsertRecord('staff_holidays', {
        holiday_date: h.holiday_date,
        holiday_name: h.holiday_name || 'Declared Holiday',
        holiday_type: holidayType,
      });
      if (!res.success) {
        failed.push(h.holiday_date);
        why = res.error || '';
      }
    }
    await reloadHolidays();
    return failed.length > 0 ? `Not saved: ${failed.join(', ')}. ${why}`.trim() : null;
  };

  const handleSaveModalHolidays = async (e: React.FormEvent) => {
    e.preventDefault();
    const valid = holidayDraftRows
      .filter((r) => /^\d{4}-\d{2}-\d{2}$/.test(r.holiday_date))
      .map((r) => ({
        holiday_date: r.holiday_date,
        holiday_name: r.holiday_name.trim(),
      }));

    if (valid.length === 0) {
      setBannerMsg({ type: 'error', text: 'Please select at least one valid holiday date.' });
      return;
    }

    setSavingHolidays(true);
    const error = await declareHolidays(valid, 'Centre Mandatory');
    setSavingHolidays(false);
    setShowHolidayModal(false);
    if (error) {
      setBannerMsg({ type: 'error', text: error });
      return;
    }
    setHolidayDraftRows([{ holiday_date: new Date().toISOString().slice(0, 10), holiday_name: '' }]);
    setBannerMsg({
      type: 'success',
      text: 'Holidays declared. No one can book on these dates. Check "Appointments on closed days" below for bookings already made.',
    });
  };

  /** IT Support only: finds the saved row and changes or removes it. Returns an error message, or null when saved. */
  const changeHoliday = async (
    dateStr: string,
    change: (id: number) => Promise<{ success: boolean; error?: string; message?: string }>,
    success: string
  ): Promise<string | null> => {
    const found = await apiGetTableResult<any>('staff_holidays', { eq: { holiday_date: dateStr } });
    const id = found.success ? found.data[0]?.id : null;
    const res = id ? await change(id) : { success: false, error: 'This holiday was not found. The list has been refreshed.' };
    await reloadHolidays();
    const error = res.success ? null : res.error || 'The holiday was not changed. Please try again.';
    setBannerMsg(error ? { type: 'error', text: error } : { type: 'success', text: success });
    return error;
  };

  const saveDeclaredHoliday = (holiday: DeclaredHoliday, updated: DeclaredHoliday) =>
    changeHoliday(
      holiday.holiday_date,
      (id) =>
        apiUpdateRecord('staff_holidays', id, {
          holiday_date: updated.holiday_date,
          holiday_name: updated.holiday_name || 'Declared Holiday',
        }),
      'Declared holiday updated successfully.'
    );

  const handleUpdateDeclaredHoliday = (holiday: DeclaredHoliday, updated: DeclaredHoliday) => {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(updated.holiday_date)) {
      setBannerMsg({ type: 'error', text: 'Please choose a valid date.' });
      return;
    }
    // A new name changes nothing for bookings; a new date does
    if (updated.holiday_date === holiday.holiday_date) void saveDeclaredHoliday(holiday, updated);
    else setHolidayToConfirm({ holiday, updated });
  };

  const handleDeleteDeclaredHoliday = (holiday: DeclaredHoliday) =>
    changeHoliday(
      holiday.holiday_date,
      (id) => apiDeleteRecord('staff_holidays', id),
      `${holiday.holiday_name || 'Declared holiday'} was deleted. To bring it back, use "Declare holidays".`
    );

  // ---- Access Deadlines Handlers ----
  const handleToggleAfternoonUser = (uid: string) => {
    setDeadlines((prev) => {
      const exists = prev.afternoon_user_ids.includes(uid);
      return {
        ...prev,
        afternoon_user_ids: exists
          ? prev.afternoon_user_ids.filter((id) => id !== uid)
          : [...prev.afternoon_user_ids, uid],
      };
    });
  };

  const handleSaveDeadlines = (e: React.FormEvent) => {
    e.preventDefault();
    saveAccessDeadlines(deadlines);
    setBannerMsg({ type: 'success', text: 'Attendance access deadline settings saved.' });
  };

  // ---- Geo-Fencing & Locations Handlers ----
  const handleGetCurrentGps = () => {
    if (!navigator.geolocation) {
      setBannerMsg({ type: 'error', text: 'Geolocation is not supported in this browser.' });
      return;
    }
    navigator.geolocation.getCurrentPosition(
      (pos) => {
        setGeoLat(pos.coords.latitude.toFixed(6));
        setGeoLng(pos.coords.longitude.toFixed(6));
        setBannerMsg({ type: 'success', text: 'Fetched current device GPS co-ordinates.' });
      },
      () => {
        setBannerMsg({
          type: 'error',
          text: 'Could not read GPS location. Ensure browser location permission is enabled.',
        });
      }
    );
  };

  const handleSaveGeoFence = async () => {
    if (!selectedGeoLocId) {
      setBannerMsg({ type: 'error', text: 'Please select an office location first.' });
      return;
    }
    const lat = geoLat.trim() ? Number(geoLat) : null;
    const lng = geoLng.trim() ? Number(geoLng) : null;
    const rad = Math.max(10, Number(geoRadius) || 100);
    const targetId = Number(selectedGeoLocId);
    const existingLoc = locations.find((loc) => String(loc.id) === selectedGeoLocId);
    const next = locations.map((loc) =>
      String(loc.id) === selectedGeoLocId
        ? { ...loc, latitude: lat, longitude: lng, geofence_radius: rad }
        : loc
    );
    setLocations(next);
    saveOfficeLocations(next);
    if (!Number.isNaN(targetId)) {
      const dbRes = await updateOfficeLocationInDb(
        targetId,
        {
          latitude: lat,
          longitude: lng,
          geofence_radius: rad,
        },
        existingLoc
          ? {
            location_name: existingLoc.location_name,
            latitude: lat,
            longitude: lng,
            geofence_radius: rad,
            is_active: existingLoc.is_active,
          }
          : undefined
      );
      if (!dbRes.success) {
        setBannerMsg({ type: 'error', text: dbRes.error || 'Failed to save geo-fence to database.' });
        return;
      }
      if (dbRes.location) {
        const synced = next.map((l) => (String(l.id) === selectedGeoLocId ? dbRes.location! : l));
        setLocations(synced);
        saveOfficeLocations(synced);
        setSelectedGeoLocId(String(dbRes.location.id));
      }
    }
    setBannerMsg({ type: 'success', text: 'Geo-fence co-ordinates saved to database.' });
  };

  const handleAddLocation = async () => {
    if (!newLocName.trim()) {
      setBannerMsg({ type: 'error', text: 'Please enter a location name.' });
      return;
    }
    const payload = {
      location_name: newLocName.trim(),
      latitude: newLocLat.trim() ? Number(newLocLat) : null,
      longitude: newLocLng.trim() ? Number(newLocLng) : null,
      geofence_radius: Math.max(10, Number(newLocRadius) || 100),
      is_active: true,
    };
    const dbCreated = await createOfficeLocationInDb(payload);
    if (!dbCreated) {
      setBannerMsg({ type: 'error', text: 'Failed to save office location to database.' });
      return;
    }
    const existingIdx = locations.findIndex((l) => l.id === dbCreated.id);
    const next =
      existingIdx >= 0
        ? locations.map((l) => (l.id === dbCreated.id ? dbCreated : l))
        : [...locations, dbCreated];
    setLocations(next);
    saveOfficeLocations(next);
    setNewLocName('');
    setNewLocLat('');
    setNewLocLng('');
    setNewLocRadius('100');
    setShowAddLocation(false);
    setBannerMsg({
      type: 'success',
      text: 'Office location saved to database.',
    });
  };

  const handleToggleLocationActive = async (id: number) => {
    const current = locations.find((l) => l.id === id);
    const nextActive = current ? !current.is_active : true;
    const next = locations.map((l) => (l.id === id ? { ...l, is_active: nextActive } : l));
    setLocations(next);
    saveOfficeLocations(next);
    const dbRes = await updateOfficeLocationInDb(
      id,
      { is_active: nextActive },
      current
        ? {
          location_name: current.location_name,
          latitude: current.latitude,
          longitude: current.longitude,
          geofence_radius: current.geofence_radius,
          is_active: nextActive,
        }
        : undefined
    );
    if (!dbRes.success) {
      setBannerMsg({ type: 'error', text: dbRes.error || 'Failed to update location status in database.' });
      return;
    }
    if (dbRes.location) {
      const synced = next.map((l) => (l.id === id ? dbRes.location! : l));
      setLocations(synced);
      saveOfficeLocations(synced);
    }
  };

  const handleDeleteLocation = async (id: number) => {
    const ok = await deleteOfficeLocationInDb(id);
    if (!ok) {
      setBannerMsg({ type: 'error', text: 'Failed to delete location from database.' });
      return;
    }
    const next = locations.filter((l) => l.id !== id);
    setLocations(next);
    saveOfficeLocations(next);
  };

  // ---- National Holidays & Leave Policy ----
  const handleSaveNationalHolidays = async (e: React.FormEvent) => {
    e.preventDefault();
    // Also declared, so that booking follows these dates
    const error = await declareHolidays(
      [
        { holiday_date: nationalHolidays.republic_day, holiday_name: 'Republic Day' },
        { holiday_date: nationalHolidays.independence_day, holiday_name: 'Independence Day' },
        { holiday_date: nationalHolidays.gandhi_jayanti, holiday_name: 'Gandhi Jayanti' },
      ].filter((h) => Boolean(h.holiday_date)),
      'National'
    );
    const saved = error ? { success: false, error } : await saveNationalHolidays(nationalHolidays);
    setBannerMsg(
      saved.success
        ? { type: 'success', text: 'National holidays saved. No one can book on these dates.' }
        : { type: 'error', text: saved.error || 'National holidays were not saved. Please try again.' }
    );
  };

  const handleSaveLeavePolicy = async (e: React.FormEvent) => {
    e.preventDefault();
    const res = await saveLeavePolicy(leavePolicy);
    if (!res.success) {
      setBannerMsg({ type: 'error', text: res.error || 'Could not save leave policy.' });
      return;
    }
    setBannerMsg({ type: 'success', text: 'Leave policy updated successfully. EL balances recalculated.' });
    void refreshElBalances();
  };

  // ---- Attendance Rules ----
  const handleSaveNewRule = (e: React.FormEvent) => {
    e.preventDefault();
    if (!ruleForm.rule_name.trim()) return;
    if (editingRule) {
      const next = rules.map((r) =>
        r.id === editingRule.id
          ? {
            ...r,
            rule_name: ruleForm.rule_name.trim(),
            rule_description: ruleForm.rule_description.trim(),
            applicable_to: ruleForm.applicable_to,
            rule_value: ruleForm.rule_value.trim(),
            is_active: true,
          }
          : r
      );
      setRules(next);
      saveAttendanceRules(next);
      setEditingRule(null);
      setShowAddRule(false);
      setBannerMsg({ type: 'success', text: 'Attendance rule updated.' });
    } else {
      const created: AttendanceRuleItem = {
        id: Date.now(),
        rule_name: ruleForm.rule_name.trim(),
        rule_description: ruleForm.rule_description.trim(),
        applicable_to: ruleForm.applicable_to,
        applicable_college: '',
        rule_value: ruleForm.rule_value.trim(),
        is_active: true,
      };
      const next = [...rules, created];
      setRules(next);
      saveAttendanceRules(next);
      setShowAddRule(false);
      setBannerMsg({ type: 'success', text: 'Attendance rule added.' });
    }
    setRuleForm({
      rule_name: '',
      rule_description: '',
      applicable_to: 'All',
      rule_value: '',
    });
  };

  const handleToggleRule = (id: number) => {
    const next = rules.map((r) => (r.id === id ? { ...r, is_active: !r.is_active } : r));
    setRules(next);
    saveAttendanceRules(next);
  };

  const handleDeleteRule = (id: number) => {
    const next = rules.filter((r) => r.id !== id);
    setRules(next);
    saveAttendanceRules(next);
  };

  const tabs: Array<{ id: ITAttendanceTab; label: string }> = [
    { id: 'control', label: 'Attendance Control' },
    ...(isITSupport ? [{ id: 'lockout' as const, label: 'Access Deadlines' }] : []),
    { id: 'locations', label: 'Office Locations' },
    { id: 'national-holidays', label: 'National Holidays' },
    { id: 'leave-policies', label: 'Leave Policies' },
    { id: 'rules', label: 'Attendance Rules' },
  ];

  return (
    <div className="space-y-6 animate-in fade-in duration-300">
      {/* Header matching legacy-php/it_attendance.php */}
      <div>
        <h2 className="text-2xl font-black text-[#0a192f] tracking-tight">Attendance</h2>
        <p className="text-xs font-bold text-slate-400 mt-1">
          Control attendance for all roles and manage attendance rules.
        </p>
      </div>

      {bannerMsg && (
        <div
          className={`p-4 rounded-xl border text-xs font-bold flex items-center justify-between ${bannerMsg.type === 'success'
            ? 'bg-emerald-50 border-emerald-200 text-emerald-700'
            : 'bg-red-50 border-red-200 text-red-700'
            }`}
        >
          <span>{bannerMsg.text}</span>
          <button
            type="button"
            onClick={() => setBannerMsg(null)}
            className="text-current opacity-70 hover:opacity-100"
          >
            <X size={16} />
          </button>
        </div>
      )}

      {/* Horizontal Tabs Navigation matching legacy-php/it_attendance.php */}
      <div className="flex flex-wrap gap-2 bg-slate-100/80 p-1.5 rounded-xl border border-slate-200/70 w-fit">
        {tabs.map((tab) => (
          <button
            key={tab.id}
            type="button"
            onClick={() => setActiveTab(tab.id)}
            className={`px-4 py-2 text-xs font-bold uppercase tracking-wider transition-all cursor-pointer whitespace-nowrap rounded-lg ${activeTab === tab.id
              ? 'bg-white text-[#005af5] shadow-sm'
              : 'text-slate-500 hover:text-slate-800'
              }`}
          >
            {tab.label}
          </button>
        ))}
      </div>

      {/* =================================================================
          TAB 1: ATTENDANCE CONTROL
         ================================================================= */}
      {activeTab === 'control' && (
        <div className="bg-white rounded-2xl border border-slate-100 p-6 shadow-sm space-y-6">
          <div>
            <h3 className="text-lg font-black text-slate-800 border-b border-slate-100 pb-2 mb-3">
              Attendance control
            </h3>
            <p className="text-slate-500 text-sm mb-4">
              View and manage attendance by role. Use the links below to open the relevant
              attendance pages.
            </p>
            <div className="flex flex-wrap gap-3">
              <button
                type="button"
                onClick={() => setSubView('staff_hub')}
                className="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg transition text-sm font-semibold shadow-sm"
              >
                <Users size={16} />
                Admin / Staff Attendance
              </button>
              <button
                type="button"
                onClick={() => setSubView('intern_hub')}
                className="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg transition text-sm font-semibold shadow-sm"
              >
                <GraduationCap size={16} />
                Interns List &amp; Attendance
              </button>
            </div>
          </div>

          <div className="flex flex-wrap gap-4 items-center">
            {canDeclareHolidays && (
              <button
                type="button"
                onClick={() => setShowHolidayModal(true)}
                className="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-sm font-semibold transition shadow-sm"
              >
                Declare holidays
              </button>
            )}
            <p className="text-slate-400 text-sm">
              No one can book on a holiday. In Staff Attendance and its reports, the day shows as a holiday instead of Absent.
              {!isITSupport && ' Only IT Support can change or remove one.'}
            </p>
          </div>

          {/* All declared holidays list matching legacy-php/it_attendance.php lines 594-624 */}
          <div className="border border-slate-200 rounded-xl overflow-hidden">
            <div className="px-4 py-3 bg-slate-50 border-b border-slate-200 flex items-center justify-between gap-3">
              <h4 className="text-sm font-black text-slate-700">All declared holidays</h4>
              <span className="text-xs text-slate-500 font-semibold">
                {declaredHolidays.length} total
              </span>
            </div>

            {declaredHolidays.length === 0 ? (
              <div className="px-4 py-4 bg-white text-sm text-slate-500">
                No declared holidays yet.
              </div>
            ) : (
              <div className="divide-y divide-slate-100 bg-white">
                {declaredHolidays.map((h, idx) => (
                  <DeclaredHolidayRow
                    key={`${h.holiday_date}-${idx}`}
                    holiday={h}
                    canEdit={isITSupport}
                    onUpdate={(updated) => handleUpdateDeclaredHoliday(h, updated)}
                    onDelete={() => setHolidayToConfirm({ holiday: h })}
                  />
                ))}
              </div>
            )}
          </div>

          <BookingDaysPanel canOpen={isITSupport} refreshKey={holidayVersion} />
        </div>
      )}

      {/* =================================================================
          TAB 2: ACCESS DEADLINES (IT Support)
         ================================================================= */}
      {activeTab === 'lockout' && isITSupport && (
        <div className="bg-white rounded-2xl border border-slate-100 p-6 shadow-sm">
          <h3 className="text-lg font-black text-slate-800 border-b border-slate-100 pb-2 mb-4">
            Attendance Access Settings
          </h3>
          <p className="text-slate-500 text-sm mb-5">
            Configure the daily attendance deadline restriction for Specialists.
          </p>

          <form onSubmit={handleSaveDeadlines} className="space-y-5 max-w-xl">
            <div className="flex flex-col gap-1.5">
              <label className="text-xs font-semibold text-slate-600">
                Morning Shift Deadline (Daily Cutoff Time)
              </label>
              <input
                type="time"
                value={deadlines.deadline_time}
                onChange={(e) =>
                  setDeadlines((prev) => ({ ...prev, deadline_time: e.target.value }))
                }
                className="px-4 py-2 border border-slate-200 rounded-lg text-slate-700 bg-white text-sm"
              />
            </div>

            <div className="flex flex-col gap-1.5">
              <label className="text-xs font-semibold text-slate-600">
                Afternoon Shift Deadline (Daily Cutoff Time)
              </label>
              <input
                type="time"
                value={deadlines.afternoon_deadline_time}
                onChange={(e) =>
                  setDeadlines((prev) => ({ ...prev, afternoon_deadline_time: e.target.value }))
                }
                className="px-4 py-2 border border-slate-200 rounded-lg text-slate-700 bg-white text-sm"
              />
            </div>

            <div className="flex flex-col gap-2">
              <label className="text-xs font-semibold text-slate-600">
                Assign Specialists to Afternoon Shift
              </label>
              <div className="border border-slate-200 rounded-xl p-4 max-h-48 overflow-y-auto space-y-2.5 bg-slate-50/50">
                {specialistUsers.length === 0 ? (
                  <p className="text-xs text-slate-400">No Specialist records found.</p>
                ) : (
                  specialistUsers.map((sp) => {
                    const checked = deadlines.afternoon_user_ids.includes(String(sp.id));
                    return (
                      <label
                        key={sp.id}
                        className="flex items-center gap-3 text-xs font-medium text-slate-700 cursor-pointer select-none"
                      >
                        <input
                          type="checkbox"
                          checked={checked}
                          onChange={() => handleToggleAfternoonUser(String(sp.id))}
                          className="rounded border-slate-300 text-blue-600"
                        />
                        <span>
                          {sp.full_name} (ID: #{sp.id})
                        </span>
                      </label>
                    );
                  })
                )}
              </div>
            </div>

            <div className="flex flex-col gap-2">
              <label className="text-xs font-semibold text-slate-600">
                Weekly Cutoff Overrides (Leave blank to use default shift deadlines)
              </label>
              <div className="overflow-x-auto border border-slate-200 rounded-xl bg-white shadow-sm p-4">
                <table className="w-full text-left text-xs border-collapse">
                  <thead>
                    <tr className="border-b border-slate-100 text-[10px] font-black text-slate-400 uppercase tracking-widest">
                      <th className="pb-2">Day of Week</th>
                      <th className="pb-2 text-center">Morning Cutoff</th>
                      <th className="pb-2 text-center">Afternoon Cutoff</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100 font-medium text-slate-700">
                    {DEFAULT_WEEKDAYS.map((day) => (
                      <tr key={day}>
                        <td className="py-2.5 font-bold">{day}</td>
                        <td className="py-2.5 text-center">
                          <input
                            type="time"
                            value={deadlines.weekly_schedule.morning[day] || ''}
                            onChange={(e) =>
                              setDeadlines((prev) => ({
                                ...prev,
                                weekly_schedule: {
                                  ...prev.weekly_schedule,
                                  morning: {
                                    ...prev.weekly_schedule.morning,
                                    [day]: e.target.value,
                                  },
                                },
                              }))
                            }
                            className="px-2 py-1 text-xs border border-slate-200 rounded bg-white w-28 text-center"
                          />
                        </td>
                        <td className="py-2.5 text-center">
                          <input
                            type="time"
                            value={deadlines.weekly_schedule.afternoon[day] || ''}
                            onChange={(e) =>
                              setDeadlines((prev) => ({
                                ...prev,
                                weekly_schedule: {
                                  ...prev.weekly_schedule,
                                  afternoon: {
                                    ...prev.weekly_schedule.afternoon,
                                    [day]: e.target.value,
                                  },
                                },
                              }))
                            }
                            className="px-2 py-1 text-xs border border-slate-200 rounded bg-white w-28 text-center"
                          />
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </div>

            <div className="flex items-center justify-between p-4 bg-slate-50 border border-slate-100 rounded-xl">
              <div className="flex flex-col gap-0.5">
                <span className="text-xs font-semibold text-slate-800">
                  Enable Attendance Restriction
                </span>
                <span className="text-[10px] text-slate-400">
                  Lock Specialist dashboard if checked in late
                </span>
              </div>
              <label className="relative inline-flex items-center cursor-pointer">
                <input
                  type="checkbox"
                  checked={deadlines.restriction_enabled}
                  onChange={(e) =>
                    setDeadlines((prev) => ({ ...prev, restriction_enabled: e.target.checked }))
                  }
                  className="sr-only peer"
                />
                <div className="w-9 h-5 bg-slate-200 rounded-full peer peer-checked:after:translate-x-full after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-blue-600" />
              </label>
            </div>

            <div className="p-4 bg-blue-50 border border-blue-100 rounded-xl">
              <p className="text-xs text-blue-800 leading-relaxed font-semibold">
                Employees must mark their attendance before the configured deadline. If they fail to
                do so, attendance will be locked and dashboard access will be restricted until IT
                Support grants access.
              </p>
            </div>

            <button
              type="submit"
              className="px-5 py-2.5 bg-blue-600 hover:bg-blue-700 text-white font-bold text-xs rounded-xl shadow-sm transition-all uppercase tracking-wider"
            >
              Save Settings
            </button>
          </form>
        </div>
      )}

      {/* =================================================================
          TAB 3: OFFICE LOCATIONS & GEO-FENCING
         ================================================================= */}
      {activeTab === 'locations' && (
        <div className="space-y-6">
          {/* Geo-Fencing Card */}
          <div className="bg-white rounded-2xl border border-slate-100 overflow-hidden shadow-sm">
            <div className="p-6 border-b border-slate-100 bg-gradient-to-r from-blue-50/60 via-white to-slate-50">
              <div className="flex items-center gap-2 mb-1">
                <span className="inline-flex items-center justify-center w-7 h-7 rounded-lg bg-blue-600 text-white shadow-sm">
                  <MapPin size={14} />
                </span>
                <h3 className="text-lg font-black text-slate-800">Geo-Fencing Configuration</h3>
                <span className="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-blue-100 text-blue-700 border border-blue-200">
                  {geoRadius || 100}m Perimeter
                </span>
              </div>
              <p className="text-slate-500 text-sm">
                Select an office location and configure its GPS coordinates and allowed perimeter
                radius for In Office attendance validation.
              </p>
            </div>

            <div className="p-6 bg-slate-50/50 space-y-5">
              <div className="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
                <div className="md:col-span-4">
                  <label className="block text-slate-700 text-xs font-bold uppercase tracking-wider mb-1.5">
                    Select Office Location
                  </label>
                  <select
                    value={selectedGeoLocId}
                    onChange={(e) => setSelectedGeoLocId(e.target.value)}
                    className="w-full px-4 py-2.5 bg-white border border-slate-200 rounded-xl text-slate-800 font-semibold text-sm"
                  >
                    <option value="">— Select Location —</option>
                    {locations.map((ol) => (
                      <option key={ol.id} value={String(ol.id)}>
                        {ol.location_name}{' '}
                        {ol.latitude !== null
                          ? `(Configured - ${ol.geofence_radius || 100}m)`
                          : '(No GPS)'}
                      </option>
                    ))}
                  </select>
                </div>

                <div className="md:col-span-3">
                  <label className="block text-slate-700 text-xs font-bold uppercase tracking-wider mb-1.5">
                    Latitude Co-ordinate
                  </label>
                  <input
                    type="number"
                    step="any"
                    value={geoLat}
                    onChange={(e) => setGeoLat(e.target.value)}
                    placeholder="e.g. 12.971600"
                    className="w-full px-4 py-2.5 bg-white border border-slate-200 rounded-xl text-slate-800 font-mono text-sm"
                  />
                </div>

                <div className="md:col-span-3">
                  <label className="block text-slate-700 text-xs font-bold uppercase tracking-wider mb-1.5">
                    Longitude Co-ordinate
                  </label>
                  <input
                    type="number"
                    step="any"
                    value={geoLng}
                    onChange={(e) => setGeoLng(e.target.value)}
                    placeholder="e.g. 77.594600"
                    className="w-full px-4 py-2.5 bg-white border border-slate-200 rounded-xl text-slate-800 font-mono text-sm"
                  />
                </div>

                <div className="md:col-span-2">
                  <label className="block text-slate-700 text-xs font-bold uppercase tracking-wider mb-1.5">
                    Allowed Radius
                  </label>
                  <input
                    type="number"
                    min={10}
                    max={50000}
                    step={5}
                    value={geoRadius}
                    onChange={(e) => setGeoRadius(e.target.value)}
                    className="w-full px-4 py-2.5 bg-white border border-slate-200 rounded-xl text-slate-800 font-bold text-sm text-center"
                  />
                </div>
              </div>

              <div className="flex flex-wrap items-center justify-end gap-2 pt-3 border-t border-slate-200/70">
                <button
                  type="button"
                  onClick={handleGetCurrentGps}
                  className="px-4 py-2.5 bg-white hover:bg-slate-100 text-slate-700 border border-slate-200 rounded-xl font-bold text-xs shadow-sm transition inline-flex items-center gap-1.5"
                >
                  <LocateFixed size={14} />
                  Get Current Device GPS
                </button>
                <button
                  type="button"
                  onClick={handleSaveGeoFence}
                  className="px-5 py-2.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl font-bold text-xs shadow-sm transition inline-flex items-center gap-1.5 uppercase tracking-wider"
                >
                  <Save size={14} />
                  Save Geo-Fence Co-ordinates
                </button>
              </div>
            </div>
          </div>

          {/* In Office Locations Registry */}
          <div className="bg-white rounded-2xl border border-slate-100 overflow-hidden shadow-sm">
            <div className="p-6 border-b border-slate-100 flex flex-wrap justify-between items-center gap-4">
              <div>
                <h3 className="text-lg font-black text-slate-800">In Office Locations Registry</h3>
                <p className="text-slate-500 text-sm">
                  Manage the dropdown values and active status shown in My Attendance.
                </p>
              </div>
              <button
                type="button"
                onClick={() => setShowAddLocation((prev) => !prev)}
                className="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white font-semibold rounded-lg transition shadow-sm text-sm"
              >
                + Add location
              </button>
            </div>

            {showAddLocation && (
              <div className="p-6 border-b border-slate-100 bg-slate-50 space-y-3">
                <h4 className="text-sm font-bold text-slate-800">New location</h4>
                <div className="flex flex-wrap items-end gap-3">
                  <div className="flex-1 min-w-[200px]">
                    <label className="block text-slate-600 text-xs font-semibold mb-1">
                      Location name
                    </label>
                    <input
                      type="text"
                      value={newLocName}
                      onChange={(e) => setNewLocName(e.target.value)}
                      placeholder="e.g. CSS Koramangala"
                      className="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-sm"
                    />
                  </div>
                  <div className="w-32">
                    <label className="block text-slate-600 text-xs font-semibold mb-1">
                      Latitude
                    </label>
                    <input
                      type="number"
                      step="any"
                      value={newLocLat}
                      onChange={(e) => setNewLocLat(e.target.value)}
                      className="w-full px-3 py-2 bg-white border border-slate-200 rounded-lg text-sm font-mono"
                    />
                  </div>
                  <div className="w-32">
                    <label className="block text-slate-600 text-xs font-semibold mb-1">
                      Longitude
                    </label>
                    <input
                      type="number"
                      step="any"
                      value={newLocLng}
                      onChange={(e) => setNewLocLng(e.target.value)}
                      className="w-full px-3 py-2 bg-white border border-slate-200 rounded-lg text-sm font-mono"
                    />
                  </div>
                  <div className="w-28">
                    <label className="block text-slate-600 text-xs font-semibold mb-1">
                      Radius (m)
                    </label>
                    <input
                      type="number"
                      min={10}
                      value={newLocRadius}
                      onChange={(e) => setNewLocRadius(e.target.value)}
                      className="w-full px-3 py-2 bg-white border border-slate-200 rounded-lg text-sm font-bold text-center"
                    />
                  </div>
                  <button
                    type="button"
                    onClick={handleAddLocation}
                    className="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white font-semibold rounded-lg text-sm"
                  >
                    Save
                  </button>
                  <button
                    type="button"
                    onClick={() => setShowAddLocation(false)}
                    className="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-200 font-semibold rounded-lg text-sm"
                  >
                    Cancel
                  </button>
                </div>
              </div>
            )}

            <div className="divide-y divide-slate-100 bg-white">
              {locations.length === 0 ? (
                <div className="px-6 py-4 text-sm text-slate-500">
                  No office locations configured yet.
                </div>
              ) : (
                locations.map((ol) => (
                  <div
                    key={ol.id}
                    className="px-6 py-3.5 flex flex-wrap items-center justify-between gap-3"
                  >
                    <div className="flex items-center gap-3 flex-wrap">
                      <span className="font-semibold text-sm text-slate-700">
                        {ol.location_name}
                      </span>
                      <span
                        className={`px-2 py-0.5 rounded text-[11px] font-bold ${ol.is_active
                          ? 'bg-emerald-100 text-emerald-700'
                          : 'bg-slate-100 text-slate-500'
                          }`}
                      >
                        {ol.is_active ? 'Active' : 'Inactive'}
                      </span>
                      {ol.latitude !== null && ol.longitude !== null ? (
                        <span className="px-2.5 py-0.5 rounded text-[11px] font-mono font-bold bg-blue-50 text-blue-700 border border-blue-200">
                          {ol.latitude.toFixed(4)}, {ol.longitude.toFixed(4)} ({ol.geofence_radius}m)
                        </span>
                      ) : (
                        <span className="px-2 py-0.5 rounded text-[11px] font-medium bg-slate-100 text-slate-400">
                          No GPS co-ordinates
                        </span>
                      )}
                    </div>

                    <div className="flex items-center gap-2">
                      <button
                        type="button"
                        onClick={() => setEditingLoc(ol)}
                        className="px-3 py-1.5 text-xs rounded-lg border border-blue-200 bg-blue-50 text-blue-600 hover:bg-blue-100 font-semibold"
                      >
                        Edit
                      </button>
                      <button
                        type="button"
                        onClick={() => handleToggleLocationActive(ol.id)}
                        className={`px-3 py-1.5 text-xs rounded-lg border font-semibold ${ol.is_active
                          ? 'border-amber-200 bg-amber-50 text-amber-600 hover:bg-amber-100'
                          : 'border-emerald-200 bg-emerald-50 text-emerald-600 hover:bg-emerald-100'
                          }`}
                      >
                        {ol.is_active ? 'Deactivate' : 'Activate'}
                      </button>
                      <button
                        type="button"
                        onClick={() => handleDeleteLocation(ol.id)}
                        className="px-3 py-1.5 text-xs rounded-lg border border-red-200 bg-red-50 text-red-600 hover:bg-red-100 font-semibold"
                      >
                        Delete
                      </button>
                    </div>
                  </div>
                ))
              )}
            </div>
          </div>
        </div>
      )}

      {/* =================================================================
          TAB 4: NATIONAL HOLIDAYS
         ================================================================= */}
      {activeTab === 'national-holidays' && (
        <div className="bg-white rounded-2xl border border-slate-100 overflow-hidden shadow-sm">
          <div className="p-6 border-b border-slate-100 flex flex-wrap justify-between items-center gap-4">
            <div>
              <h3 className="text-lg font-black text-slate-800">Mandatory national holidays</h3>
              <p className="text-slate-500 text-sm">
                26 January, 15 August, 2 October and 25 December are closed every year. Dates saved here are closed for bookings too.
              </p>
            </div>
            <span className="px-3 py-1 rounded-full bg-amber-100 text-amber-700 text-xs font-bold uppercase tracking-widest">
              3 days
            </span>
          </div>

          <form onSubmit={handleSaveNationalHolidays} className="p-6 space-y-5">
            <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
              <div>
                <label className="block text-slate-600 text-sm font-semibold mb-1">
                  Republic Day
                </label>
                <input
                  type="date"
                  value={nationalHolidays.republic_day}
                  onChange={(e) =>
                    setNationalHolidays((prev) => ({ ...prev, republic_day: e.target.value }))
                  }
                  className="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-slate-700"
                />
              </div>
              <div>
                <label className="block text-slate-600 text-sm font-semibold mb-1">
                  Independence Day
                </label>
                <input
                  type="date"
                  value={nationalHolidays.independence_day}
                  onChange={(e) =>
                    setNationalHolidays((prev) => ({
                      ...prev,
                      independence_day: e.target.value,
                    }))
                  }
                  className="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-slate-700"
                />
              </div>
              <div>
                <label className="block text-slate-600 text-sm font-semibold mb-1">
                  Gandhi Jayanti
                </label>
                <input
                  type="date"
                  value={nationalHolidays.gandhi_jayanti}
                  onChange={(e) =>
                    setNationalHolidays((prev) => ({ ...prev, gandhi_jayanti: e.target.value }))
                  }
                  className="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-slate-700"
                />
              </div>
            </div>

            <div className="flex flex-wrap items-center gap-3">
              <button
                type="submit"
                disabled={!canDeclareHolidays}
                className="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-sm font-semibold transition shadow-sm disabled:opacity-50 disabled:cursor-not-allowed"
              >
                Save national holidays
              </button>
              <p className="text-slate-400 text-sm">
                These dates will be shown as holidays on all attendance pages.
              </p>
            </div>
          </form>
        </div>
      )}

      {/* =================================================================
          TAB 5: LEAVE POLICIES
         ================================================================= */}
      {activeTab === 'leave-policies' && (
        <div className="bg-white rounded-2xl border border-slate-100 overflow-hidden shadow-sm">
          <div className="p-6 border-b border-slate-100">
            <h3 className="text-lg font-black text-slate-800">Leave policies</h3>
            <p className="text-slate-500 text-sm mt-1">
              Edit the leave policy text and thresholds used by IT Support and staff leave forms.
            </p>
          </div>

          <div className="p-6 grid grid-cols-1 lg:grid-cols-2 gap-8">
            <form onSubmit={handleSaveLeavePolicy} className="space-y-4">
              <div>
                <label className="block text-slate-600 text-sm font-semibold mb-1">
                  Policy heading
                </label>
                <input
                  type="text"
                  value={leavePolicy.policy_heading}
                  onChange={(e) =>
                    setLeavePolicy((prev) => ({ ...prev, policy_heading: e.target.value }))
                  }
                  className="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-sm"
                />
              </div>
              <div>
                <label className="block text-slate-600 text-sm font-semibold mb-1">
                  Policy description
                </label>
                <textarea
                  rows={3}
                  value={leavePolicy.policy_description}
                  onChange={(e) =>
                    setLeavePolicy((prev) => ({ ...prev, policy_description: e.target.value }))
                  }
                  className="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-sm resize-none"
                />
              </div>

              <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                  <label className="block text-slate-600 text-sm font-semibold mb-1">
                    Annual entitlement days
                  </label>
                  <input
                    type="number"
                    step="0.5"
                    min={0}
                    value={leavePolicy.annual_entitlement_days}
                    onChange={(e) =>
                      setLeavePolicy((prev) => ({
                        ...prev,
                        annual_entitlement_days: Number(e.target.value),
                      }))
                    }
                    className="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-sm"
                  />
                </div>
                <div>
                  <label className="block text-slate-600 text-sm font-semibold mb-1">
                    Working days per EL day
                  </label>
                  <input
                    type="number"
                    min={1}
                    value={leavePolicy.working_days_per_leave_day}
                    onChange={(e) =>
                      setLeavePolicy((prev) => ({
                        ...prev,
                        working_days_per_leave_day: Math.max(1, Number(e.target.value)),
                      }))
                    }
                    className="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-sm"
                  />
                </div>
                <div>
                  <label className="block text-slate-600 text-sm font-semibold mb-1">
                    EL notice days
                  </label>
                  <input
                    type="number"
                    min={0}
                    value={leavePolicy.earned_leave_notice_days}
                    onChange={(e) =>
                      setLeavePolicy((prev) => ({
                        ...prev,
                        earned_leave_notice_days: Number(e.target.value),
                      }))
                    }
                    className="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-sm"
                  />
                </div>
              </div>

              <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                  <label className="block text-slate-600 text-sm font-semibold mb-1">
                    Restricted holidays
                  </label>
                  <input
                    type="number"
                    step="0.5"
                    min={0}
                    value={leavePolicy.restricted_holidays_days}
                    onChange={(e) =>
                      setLeavePolicy((prev) => ({
                        ...prev,
                        restricted_holidays_days: Number(e.target.value),
                      }))
                    }
                    className="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-sm"
                  />
                </div>
                <div>
                  <label className="block text-slate-600 text-sm font-semibold mb-1">
                    Leave year starts (month)
                  </label>
                  <select
                    value={leavePolicy.leave_cycle_start_month ?? 4}
                    onChange={(e) =>
                      setLeavePolicy((prev) => ({ ...prev, leave_cycle_start_month: Number(e.target.value) }))
                    }
                    className="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-sm"
                  >
                    {['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'].map(
                      (name, i) => (
                        <option key={name} value={i + 1}>
                          {name}
                        </option>
                      )
                    )}
                  </select>
                </div>
                <div>
                  <label className="block text-slate-600 text-sm font-semibold mb-1">
                    Leave year starts (day)
                  </label>
                  <input
                    type="number"
                    min={1}
                    max={31}
                    value={leavePolicy.leave_cycle_start_day ?? 1}
                    onChange={(e) =>
                      setLeavePolicy((prev) => ({
                        ...prev,
                        leave_cycle_start_day: Math.max(1, Math.min(31, Number(e.target.value) || 1)),
                      }))
                    }
                    className="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-sm"
                  />
                </div>
                <div>
                  <label className="block text-slate-600 text-sm font-semibold mb-1">
                    Max carry forward days
                  </label>
                  <input
                    type="number"
                    step="0.5"
                    min={0}
                    value={leavePolicy.max_carryforward_days}
                    onChange={(e) =>
                      setLeavePolicy((prev) => ({
                        ...prev,
                        max_carryforward_days: Number(e.target.value),
                      }))
                    }
                    className="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-sm"
                  />
                </div>
                <div>
                  <label className="block text-slate-600 text-sm font-semibold mb-1">
                    Sick/Casual leave/yr
                  </label>
                  <input
                    type="number"
                    step="0.5"
                    min={0}
                    value={leavePolicy.sick_leave_days}
                    onChange={(e) =>
                      setLeavePolicy((prev) => ({
                        ...prev,
                        sick_leave_days: Number(e.target.value),
                      }))
                    }
                    className="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-sm"
                  />
                </div>
              </div>

              <div>
                <label className="block text-slate-600 text-sm font-semibold mb-1">
                  SL requirement text
                </label>
                <input
                  type="text"
                  value={leavePolicy.sick_leave_requirement}
                  onChange={(e) =>
                    setLeavePolicy((prev) => ({
                      ...prev,
                      sick_leave_requirement: e.target.value,
                    }))
                  }
                  className="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-sm"
                />
              </div>

              <div>
                <label className="block text-slate-600 text-sm font-semibold mb-1">
                  Unscheduled / UPL note
                </label>
                <textarea
                  rows={2}
                  value={leavePolicy.unscheduled_note}
                  onChange={(e) =>
                    setLeavePolicy((prev) => ({ ...prev, unscheduled_note: e.target.value }))
                  }
                  className="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-sm resize-none"
                />
              </div>

              <button
                type="submit"
                className="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-sm font-semibold transition shadow-sm"
              >
                Save leave policy
              </button>
            </form>

            {/* Current Preview Box */}
            <div className="rounded-2xl border border-slate-200 bg-slate-50 p-5 h-fit">
              <h4 className="text-xs font-black uppercase tracking-widest text-slate-500 mb-4">
                Current preview
              </h4>
              <div className="space-y-3 text-sm text-slate-600 leading-relaxed">
                <p className="font-bold text-slate-800">{leavePolicy.policy_heading}</p>
                <p>{leavePolicy.policy_description}</p>
                <ul className="list-disc ml-5 space-y-1">
                  <li>Annual entitlement: {leavePolicy.annual_entitlement_days} days.</li>
                  <li>
                    Accrual: 1 EL day for every {leavePolicy.working_days_per_leave_day} working
                    days.
                  </li>
                  <li>Earned Leave notice: {leavePolicy.earned_leave_notice_days} days.</li>
                  <li>Restricted holidays: {leavePolicy.restricted_holidays_days} days/year.</li>
                  <li>
                    Carry forward: Max {leavePolicy.max_carryforward_days} days can be carried to
                    next year.
                  </li>
                  <li>Sick/Casual Leave: {leavePolicy.sick_leave_days} days/year.</li>
                  <li>SL requirement: {leavePolicy.sick_leave_requirement}.</li>
                  <li>UPL: {leavePolicy.unpaid_leave_text}.</li>
                </ul>
                <p className="text-slate-500">{leavePolicy.unscheduled_note}</p>
              </div>
            </div>

            {/* EL Maintenance Tools (legacy it_attendance.php + it_leave_management.php probation tab) */}
            <div className="lg:col-span-2 border-t border-slate-100 pt-6 space-y-5">
              <div className="p-4 rounded-xl border border-amber-200 bg-amber-50">
                <h4 className="text-sm font-black text-slate-800 mb-1">
                  Fix &amp; Sync EL for IT Support, Frontdesk &amp; Super Admin staff
                </h4>
                <p className="text-slate-500 text-sm mb-3">
                  Corrects attendance records saved with role &quot;Admin&quot; for IT Support, Frontdesk and Super
                  Admin users, then recalculates their Earned Leave from attendance.
                </p>
                <button
                  type="button"
                  disabled={!canManageEl || elBusy}
                  onClick={handleFixSyncEl}
                  className="px-4 py-2 bg-amber-600 hover:bg-amber-700 disabled:opacity-60 text-white rounded-lg text-sm font-semibold transition shadow-sm"
                >
                  Fix &amp; Sync EL for IT Support, Frontdesk &amp; Super Admin
                </button>
              </div>

              <div>
                <h4 className="text-sm font-black text-slate-800 mb-1">
                  Reset earned leave (EL) for a user
                </h4>
                <p className="text-slate-500 text-xs mb-2">
                  Stops counting earlier attendance toward EL in the current leave year, drops carry-forward from
                  the previous year, and accrues from today onward.
                </p>
                <div className="flex flex-wrap items-end gap-3">
                  <div className="min-w-[240px] flex-1">
                    <label className="block text-slate-600 text-xs font-semibold mb-1">User</label>
                    <select
                      value={resetElUserId}
                      onChange={(e) => setResetElUserId(e.target.value)}
                      className="w-full px-3 py-2 bg-white border border-slate-200 rounded-lg text-slate-700 text-sm"
                    >
                      <option value="">Select user...</option>
                      {elStaff.map((u) => (
                        <option key={u.id} value={u.id}>
                          {u.full_name} — {u.role}
                        </option>
                      ))}
                    </select>
                  </div>
                  <button
                    type="button"
                    disabled={!canManageEl || elBusy}
                    onClick={handleResetElAccrual}
                    className="px-4 py-2 bg-amber-600 hover:bg-amber-700 disabled:opacity-60 text-white rounded-lg text-sm font-semibold transition shadow-sm"
                  >
                    Reset EL accrual
                  </button>
                </div>
              </div>

              <div>
                <div className="flex flex-wrap items-start justify-between gap-3 mb-3">
                  <div>
                    <h4 className="text-sm font-black text-slate-800">Earned leave by staff &amp; personal cycles</h4>
                    <p className="text-slate-500 text-xs mt-1 max-w-3xl">
                      EL = 1 day per {leavePolicy.working_days_per_leave_day} days attended in the leave year (max{' '}
                      {leavePolicy.annual_entitlement_days}), plus carry-forward (max {leavePolicy.max_carryforward_days}),
                      minus pending/approved EL. A personal cycle start (probation) gives that person their own yearly
                      cycle from that date with no carry-forward; clear the date to return them to the global leave year.
                    </p>
                  </div>
                  <div className="flex gap-2">
                    <button
                      type="button"
                      disabled={elLoading}
                      onClick={() => void refreshElBalances()}
                      className="px-3 py-2 bg-white border border-slate-200 hover:bg-slate-50 disabled:opacity-60 text-slate-700 rounded-lg text-sm font-semibold"
                    >
                      {elLoading ? 'Loading…' : 'Refresh'}
                    </button>
                    {canManageEl && (
                      <button
                        type="button"
                        disabled={elBusy}
                        onClick={handleSaveElCycles}
                        className="px-4 py-2 bg-blue-600 hover:bg-blue-700 disabled:opacity-60 text-white rounded-lg text-sm font-semibold shadow-sm"
                      >
                        Save personal cycles
                      </button>
                    )}
                  </div>
                </div>
                <div className="overflow-x-auto border border-slate-100 rounded-xl">
                  <table className="min-w-full text-sm">
                    <thead>
                      <tr className="text-left text-xs font-black uppercase tracking-wider text-slate-500 bg-slate-50 border-b border-slate-200">
                        <th className="px-4 py-3">Staff</th>
                        <th className="px-4 py-3">Personal cycle start</th>
                        <th className="px-4 py-3">Leave year</th>
                        <th className="px-4 py-3 text-right">Days worked</th>
                        <th className="px-4 py-3 text-right">Earned</th>
                        <th className="px-4 py-3 text-right">Carried</th>
                        <th className="px-4 py-3 text-right">Used</th>
                        <th className="px-4 py-3 text-right">EL balance</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                      {elStaff.length === 0 && (
                        <tr>
                          <td colSpan={8} className="px-4 py-6 text-center text-slate-400">
                            No staff accounts.
                          </td>
                        </tr>
                      )}
                      {elStaff.map((u) => {
                        const uid = String(u.id);
                        const bal = elBalances[uid];
                        return (
                          <tr key={uid}>
                            <td className="px-4 py-3">
                              <div className="font-semibold text-slate-800">{u.full_name || u.username}</div>
                              <div className="text-xs text-slate-500">{u.role}</div>
                            </td>
                            <td className="px-4 py-3">
                              <div className="flex items-center gap-2">
                                <input
                                  type="date"
                                  disabled={!canManageEl}
                                  value={cycleDrafts[uid] ?? ''}
                                  onChange={(e) => setCycleDrafts((prev) => ({ ...prev, [uid]: e.target.value }))}
                                  className="px-2 py-1.5 bg-white border border-slate-200 rounded-lg text-sm disabled:bg-slate-50"
                                />
                                {canManageEl && cycleDrafts[uid] && (
                                  <button
                                    type="button"
                                    title="Clear personal cycle"
                                    onClick={() => setCycleDrafts((prev) => ({ ...prev, [uid]: '' }))}
                                    className="text-xs font-bold text-rose-600 hover:underline"
                                  >
                                    Clear
                                  </button>
                                )}
                              </div>
                              {elCycles[uid]?.reason === 'reset' && (
                                <div className="text-[0.65rem] text-amber-700 mt-1">EL reset</div>
                              )}
                            </td>
                            <td className="px-4 py-3 text-xs text-slate-600 whitespace-nowrap">
                              {bal ? formatLeaveCycleRange(bal.bounds) : '—'}
                            </td>
                            <td className="px-4 py-3 text-right font-mono">{bal ? bal.el.working_days : '—'}</td>
                            <td className="px-4 py-3 text-right font-mono">{bal ? bal.el.earned : '—'}</td>
                            <td className="px-4 py-3 text-right font-mono">{bal ? bal.el.carry_forward : '—'}</td>
                            <td className="px-4 py-3 text-right font-mono">{bal ? bal.el.used : '—'}</td>
                            <td className="px-4 py-3 text-right font-mono font-bold text-slate-800">
                              {bal ? bal.el.balance.toFixed(1) : '—'}
                            </td>
                          </tr>
                        );
                      })}
                    </tbody>
                  </table>
                </div>
              </div>
            </div>
          </div>

          {/* Complimentary leave (legacy it_leave_management.php "Complimentary Leave" tab) */}
          <div className="p-6 border-t border-slate-100">
            <div className="flex flex-wrap items-start justify-between gap-3 mb-4">
              <div>
                <h4 className="text-sm font-black text-slate-800">Complimentary leave</h4>
                <p className="text-slate-500 text-xs mt-1 max-w-2xl">
                  Enter days per person and save. Each save sets a new 1-month expiry; unused balance is cleared
                  after expiry. Balance is deducted when staff apply and restored if the request is rejected.
                </p>
              </div>
              {canAllocateCmpl && (
                <button
                  type="button"
                  disabled={cmplSaving}
                  onClick={handleSaveCmplBalances}
                  className="px-4 py-2 bg-blue-600 hover:bg-blue-700 disabled:opacity-60 text-white rounded-lg text-sm font-semibold transition shadow-sm"
                >
                  {cmplSaving ? 'Saving…' : 'Save complimentary leave'}
                </button>
              )}
            </div>
            <div className="overflow-x-auto border border-slate-100 rounded-xl">
              <table className="min-w-full text-sm">
                <thead>
                  <tr className="text-left text-xs font-black uppercase tracking-wider text-slate-500 bg-slate-50 border-b border-slate-200">
                    <th className="px-4 py-3">Staff</th>
                    <th className="px-4 py-3">Role</th>
                    <th className="px-4 py-3 w-40">Complimentary days</th>
                    <th className="px-4 py-3">Expires</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {cmplStaff.length === 0 && (
                    <tr>
                      <td colSpan={4} className="px-4 py-6 text-center text-slate-400">
                        No IT Support, Specialist, Centre Head or Department Head accounts.
                      </td>
                    </tr>
                  )}
                  {cmplStaff.map((u) => {
                    const entry = cmplBalances[String(u.id)];
                    const expired = Boolean(
                      entry && entry.balance > 0 && entry.expires_at && new Date(entry.expires_at).getTime() <= Date.now()
                    );
                    return (
                      <tr key={u.id}>
                        <td className="px-4 py-3 font-semibold text-slate-800">{u.full_name || u.username}</td>
                        <td className="px-4 py-3 text-slate-600">{u.role}</td>
                        <td className="px-4 py-3">
                          <input
                            type="number"
                            min={0}
                            max={99}
                            step={0.5}
                            disabled={!canAllocateCmpl}
                            value={cmplDrafts[String(u.id)] ?? ''}
                            onChange={(e) =>
                              setCmplDrafts((prev) => ({ ...prev, [String(u.id)]: e.target.value }))
                            }
                            className="w-full px-3 py-2 bg-white border border-slate-200 rounded-lg text-sm disabled:bg-slate-50"
                          />
                        </td>
                        <td className={`px-4 py-3 text-sm ${expired ? 'text-rose-600 font-semibold' : 'text-slate-600'}`}>
                          {!entry || entry.balance <= 0
                            ? '—'
                            : expired
                              ? `Expired ${String(entry.expires_at).slice(0, 10)}`
                              : String(entry.expires_at || '').slice(0, 10)}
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

      {/* =================================================================
          TAB 6: ATTENDANCE RULES
         ================================================================= */}
      {activeTab === 'rules' && (
        <div className="bg-white rounded-2xl border border-slate-100 overflow-hidden shadow-sm">
          <div className="p-6 border-b border-slate-100 flex flex-wrap justify-between items-center gap-4">
            <h3 className="text-lg font-black text-slate-800">Attendance rules</h3>
            <button
              type="button"
              onClick={() => {
                setEditingRule(null);
                setRuleForm({
                  rule_name: '',
                  rule_description: '',
                  applicable_to: 'All',
                  rule_value: '',
                });
                setShowAddRule((prev) => !prev);
              }}
              className="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white font-semibold rounded-lg transition shadow-sm text-sm"
            >
              Add Attendance rules
            </button>
          </div>

          {showAddRule && (
            <div className="p-6 border-b border-slate-100 bg-slate-50">
              <h4 className="text-md font-bold text-slate-800 mb-4">
                {editingRule ? 'Edit attendance rule' : 'New attendance rule'}
              </h4>
              <form onSubmit={handleSaveNewRule} className="space-y-4 max-w-xl">
                <div>
                  <label className="block text-slate-600 text-sm font-semibold mb-1">
                    Rule name
                  </label>
                  <input
                    type="text"
                    required
                    value={ruleForm.rule_name}
                    onChange={(e) =>
                      setRuleForm((prev) => ({ ...prev, rule_name: e.target.value }))
                    }
                    placeholder="e.g. Mark present window start"
                    className="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-sm"
                  />
                </div>
                <div>
                  <label className="block text-slate-600 text-sm font-semibold mb-1">
                    Description (optional)
                  </label>
                  <textarea
                    rows={2}
                    value={ruleForm.rule_description}
                    onChange={(e) =>
                      setRuleForm((prev) => ({ ...prev, rule_description: e.target.value }))
                    }
                    className="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-sm resize-none"
                  />
                </div>
                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                  <div>
                    <label className="block text-slate-600 text-sm font-semibold mb-1">
                      Applies to
                    </label>
                    <select
                      value={ruleForm.applicable_to}
                      onChange={(e) =>
                        setRuleForm((prev) => ({
                          ...prev,
                          applicable_to: e.target.value as AttendanceRuleItem['applicable_to'],
                        }))
                      }
                      className="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-sm"
                    >
                      <option value="All">All</option>
                      <option value="Interns">Interns</option>
                      <option value="Specialist">Specialist</option>
                      <option value="Admin">Admin</option>
                    </select>
                  </div>
                  <div>
                    <label className="block text-slate-600 text-sm font-semibold mb-1">
                      Value (optional)
                    </label>
                    <input
                      type="text"
                      value={ruleForm.rule_value}
                      onChange={(e) =>
                        setRuleForm((prev) => ({ ...prev, rule_value: e.target.value }))
                      }
                      placeholder="e.g. 08:55"
                      className="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-sm"
                    />
                  </div>
                </div>
                <div className="flex gap-3">
                  <button
                    type="submit"
                    className="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white font-semibold rounded-lg text-sm"
                  >
                    {editingRule ? 'Save changes' : 'Save rule'}
                  </button>
                  <button
                    type="button"
                    onClick={() => {
                      setShowAddRule(false);
                      setEditingRule(null);
                    }}
                    className="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-200 font-semibold rounded-lg text-sm"
                  >
                    Cancel
                  </button>
                </div>
              </form>
            </div>
          )}

          <div className="overflow-x-auto">
            <table className="w-full text-left border-collapse">
              <thead>
                <tr className="bg-slate-50 text-slate-500 text-xs uppercase tracking-wider border-b border-slate-100">
                  <th className="p-4 font-semibold">Rule name</th>
                  <th className="p-4 font-semibold">Description</th>
                  <th className="p-4 font-semibold">Applies to</th>
                  <th className="p-4 font-semibold">Value</th>
                  <th className="p-4 font-semibold">Status</th>
                  <th className="p-4 font-semibold text-right">Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100 text-sm">
                {rules.length === 0 ? (
                  <tr>
                    <td colSpan={6} className="p-8 text-center text-slate-500">
                      No attendance rules yet.
                    </td>
                  </tr>
                ) : (
                  rules.map((r) => (
                    <tr key={r.id} className="hover:bg-slate-50">
                      <td className="p-4 font-semibold text-slate-800">{r.rule_name}</td>
                      <td className="p-4 text-slate-500">{r.rule_description || '—'}</td>
                      <td className="p-4 text-slate-500">{r.applicable_to}</td>
                      <td className="p-4 text-slate-500">{r.rule_value || '—'}</td>
                      <td className="p-4">
                        <span
                          className={`px-2 py-1 rounded text-xs font-semibold ${r.is_active
                            ? 'bg-emerald-100 text-emerald-700'
                            : 'bg-slate-100 text-slate-500'
                            }`}
                        >
                          {r.is_active ? 'Active' : 'Inactive'}
                        </span>
                      </td>
                      <td className="p-4 text-right font-medium whitespace-nowrap">
                        <button
                          type="button"
                          onClick={() => {
                            setEditingRule(r);
                            setRuleForm({
                              rule_name: r.rule_name,
                              rule_description: r.rule_description,
                              applicable_to: r.applicable_to,
                              rule_value: r.rule_value,
                            });
                            setShowAddRule(true);
                          }}
                          className="text-amber-600 hover:text-amber-800 text-sm"
                        >
                          Edit
                        </button>
                        <button
                          type="button"
                          onClick={() => handleToggleRule(r.id)}
                          className="text-blue-600 hover:text-blue-800 text-sm ml-3"
                        >
                          {r.is_active ? 'Deactivate' : 'Activate'}
                        </button>
                        <button
                          type="button"
                          onClick={() => handleDeleteRule(r.id)}
                          className="text-red-600 hover:text-red-800 text-sm ml-3"
                        >
                          Remove
                        </button>
                      </td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {/* =================================================================
          DECLARE HOLIDAYS MODAL (matching legacy-php/it_attendance.php)
         ================================================================= */}
      {holidayToConfirm && (
        <HolidayChangeModal
          holiday={holidayToConfirm.holiday}
          newDate={holidayToConfirm.updated?.holiday_date}
          onConfirm={() =>
            holidayToConfirm.updated
              ? saveDeclaredHoliday(holidayToConfirm.holiday, holidayToConfirm.updated)
              : handleDeleteDeclaredHoliday(holidayToConfirm.holiday)
          }
          onClose={() => setHolidayToConfirm(null)}
        />
      )}

      {showHolidayModal && (
        <div
          className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4"
          onClick={() => setShowHolidayModal(false)}
        >
          <div
            className="bg-white rounded-2xl border border-slate-100 w-full max-w-lg shadow-2xl overflow-hidden"
            onClick={(e) => e.stopPropagation()}
          >
            <div className="px-5 py-4 border-b border-slate-100 flex justify-between items-center bg-slate-50">
              <h3 className="text-sm font-black text-slate-800">Declare holidays</h3>
              <button
                type="button"
                onClick={() => setShowHolidayModal(false)}
                className="text-slate-400 hover:text-slate-600"
              >
                <X size={18} />
              </button>
            </div>

            <form onSubmit={handleSaveModalHolidays} className="p-5 space-y-4">
              <div className="space-y-3 max-h-72 overflow-y-auto">
                {holidayDraftRows.map((row, idx) => (
                  <div key={idx} className="flex flex-wrap items-center gap-2">
                    <input
                      type="date"
                      required
                      value={row.holiday_date}
                      onChange={(e) =>
                        setHolidayDraftRows((prev) =>
                          prev.map((item, i) =>
                            i === idx ? { ...item, holiday_date: e.target.value } : item
                          )
                        )
                      }
                      className="px-3 py-2 text-xs border border-slate-200 rounded-lg text-slate-700"
                    />
                    <input
                      type="text"
                      value={row.holiday_name}
                      onChange={(e) =>
                        setHolidayDraftRows((prev) =>
                          prev.map((item, i) =>
                            i === idx ? { ...item, holiday_name: e.target.value } : item
                          )
                        )
                      }
                      placeholder="Festival / Holiday name"
                      className="flex-1 min-w-[160px] px-3 py-2 text-xs border border-slate-200 rounded-lg text-slate-700"
                    />
                    {holidayDraftRows.length > 1 && (
                      <button
                        type="button"
                        onClick={() =>
                          setHolidayDraftRows((prev) => prev.filter((_, i) => i !== idx))
                        }
                        className="px-2.5 py-2 text-xs text-red-600 hover:bg-red-50 rounded-lg font-bold"
                      >
                        ×
                      </button>
                    )}
                  </div>
                ))}
              </div>

              <button
                type="button"
                onClick={() =>
                  setHolidayDraftRows((prev) => [
                    ...prev,
                    { holiday_date: new Date().toISOString().slice(0, 10), holiday_name: '' },
                  ])
                }
                className="inline-flex items-center gap-1.5 text-xs font-bold text-blue-600 hover:text-blue-700"
              >
                <Plus size={14} />
                Add another date
              </button>

              <div className="flex justify-end gap-2 pt-3 border-t border-slate-100">
                <button
                  type="button"
                  onClick={() => setShowHolidayModal(false)}
                  className="px-4 py-2 text-xs font-bold text-slate-600 border border-slate-200 rounded-lg hover:bg-slate-50"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  disabled={savingHolidays}
                  className="px-4 py-2 text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 rounded-lg"
                >
                  {savingHolidays ? 'Saving…' : 'Save Holidays'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* =================================================================
          EDIT LOCATION MODAL
         ================================================================= */}
      {editingLoc && (
        <div
          className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4"
          onClick={() => setEditingLoc(null)}
        >
          <div
            className="bg-white rounded-2xl border border-slate-100 w-full max-w-sm shadow-2xl overflow-hidden"
            onClick={(e) => e.stopPropagation()}
          >
            <div className="px-5 py-4 border-b border-slate-100 flex justify-between items-center bg-slate-50">
              <h3 className="text-sm font-bold text-slate-800">Edit location</h3>
              <button
                type="button"
                onClick={() => setEditingLoc(null)}
                className="text-slate-400 hover:text-slate-600"
              >
                <X size={16} />
              </button>
            </div>
            <div className="p-5 space-y-4">
              <div>
                <label className="block text-slate-600 text-xs font-semibold mb-1">
                  Location name
                </label>
                <input
                  type="text"
                  value={editingLoc.location_name}
                  onChange={(e) =>
                    setEditingLoc((prev) =>
                      prev ? { ...prev, location_name: e.target.value } : null
                    )
                  }
                  className="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-sm"
                />
              </div>
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-slate-600 text-xs font-semibold mb-1">
                    Latitude
                  </label>
                  <input
                    type="number"
                    step="any"
                    value={editingLoc.latitude ?? ''}
                    onChange={(e) =>
                      setEditingLoc((prev) =>
                        prev
                          ? { ...prev, latitude: e.target.value ? Number(e.target.value) : null }
                          : null
                      )
                    }
                    className="w-full px-3 py-2 bg-white border border-slate-200 rounded-lg text-xs font-mono"
                  />
                </div>
                <div>
                  <label className="block text-slate-600 text-xs font-semibold mb-1">
                    Longitude
                  </label>
                  <input
                    type="number"
                    step="any"
                    value={editingLoc.longitude ?? ''}
                    onChange={(e) =>
                      setEditingLoc((prev) =>
                        prev
                          ? { ...prev, longitude: e.target.value ? Number(e.target.value) : null }
                          : null
                      )
                    }
                    className="w-full px-3 py-2 bg-white border border-slate-200 rounded-lg text-xs font-mono"
                  />
                </div>
              </div>
              <div>
                <label className="block text-slate-600 text-xs font-semibold mb-1">
                  Allowed Radius (meters)
                </label>
                <input
                  type="number"
                  min={10}
                  value={editingLoc.geofence_radius}
                  onChange={(e) =>
                    setEditingLoc((prev) =>
                      prev ? { ...prev, geofence_radius: Math.max(10, Number(e.target.value)) } : null
                    )
                  }
                  className="w-full px-3 py-2 bg-white border border-slate-200 rounded-lg text-xs font-bold"
                />
              </div>
              <div className="flex justify-end gap-2">
                <button
                  type="button"
                  onClick={() => setEditingLoc(null)}
                  className="px-4 py-2 rounded-lg border border-slate-200 text-slate-600 text-sm font-semibold"
                >
                  Cancel
                </button>
                <button
                  type="button"
                  onClick={async () => {
                    if (!editingLoc) return;
                    const original = locations.find((l) => l.id === editingLoc.id) || editingLoc;
                    const next = locations.map((l) => (l.id === editingLoc.id ? editingLoc : l));
                    setLocations(next);
                    saveOfficeLocations(next);
                    const dbRes = await updateOfficeLocationInDb(
                      editingLoc.id,
                      {
                        location_name: editingLoc.location_name,
                        latitude: editingLoc.latitude,
                        longitude: editingLoc.longitude,
                        geofence_radius: editingLoc.geofence_radius,
                      },
                      {
                        location_name: editingLoc.location_name || original.location_name,
                        latitude: editingLoc.latitude,
                        longitude: editingLoc.longitude,
                        geofence_radius: editingLoc.geofence_radius,
                        is_active: editingLoc.is_active,
                      }
                    );
                    if (!dbRes.success) {
                      setBannerMsg({ type: 'error', text: dbRes.error || 'Failed to update office location in database.' });
                      return;
                    }
                    if (dbRes.location) {
                      const synced = next.map((l) => (l.id === editingLoc.id ? dbRes.location! : l));
                      setLocations(synced);
                      saveOfficeLocations(synced);
                      if (selectedGeoLocId === String(editingLoc.id)) {
                        setSelectedGeoLocId(String(dbRes.location.id));
                      }
                    }
                    setEditingLoc(null);
                    setBannerMsg({ type: 'success', text: 'Office location updated in database.' });
                  }}
                  className="px-4 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold"
                >
                  Save changes
                </button>
              </div>
            </div>
          </div>
        </div>
      )}
    </div>
  );
};

interface DeclaredHolidayRowProps {
  holiday: DeclaredHoliday;
  canEdit: boolean;
  onUpdate: (updated: DeclaredHoliday) => void;
  onDelete: () => void;
}

const DeclaredHolidayRow: React.FC<DeclaredHolidayRowProps> = ({
  holiday,
  canEdit,
  onUpdate,
  onDelete,
}) => {
  const [dateVal, setDateVal] = useState(holiday.holiday_date);
  const [nameVal, setNameVal] = useState(holiday.holiday_name);

  useEffect(() => {
    setDateVal(holiday.holiday_date);
    setNameVal(holiday.holiday_name);
  }, [holiday.holiday_date, holiday.holiday_name]);

  const changed = dateVal !== holiday.holiday_date || nameVal.trim() !== holiday.holiday_name;

  if (!canEdit) {
    return (
      <div className="px-4 py-3 text-xs text-slate-700">
        <strong>{holiday.holiday_date}</strong> · {holiday.holiday_name || 'Declared Holiday'}
      </div>
    );
  }

  return (
    <div className="px-4 py-3 flex flex-wrap items-center justify-between gap-3">
      <div className="min-w-0 flex-1 flex flex-wrap items-center gap-2">
        <input
          type="date"
          value={dateVal}
          onChange={(e) => setDateVal(e.target.value)}
          className="px-3 py-1.5 text-xs border border-slate-200 rounded-lg text-slate-700 bg-white"
        />
        <input
          type="text"
          value={nameVal}
          onChange={(e) => setNameVal(e.target.value)}
          maxLength={120}
          placeholder="Festival name"
          className="min-w-[170px] flex-1 px-3 py-1.5 text-xs border border-slate-200 rounded-lg text-slate-700 bg-white"
        />
        <button
          type="button"
          disabled={!changed}
          onClick={() => onUpdate({ holiday_date: dateVal, holiday_name: nameVal.trim() })}
          className="px-3 py-1.5 text-xs rounded-lg border border-blue-200 bg-blue-50 text-blue-600 hover:bg-blue-100 font-semibold transition disabled:opacity-50 disabled:cursor-not-allowed"
        >
          Update
        </button>
      </div>
      <button
        type="button"
        onClick={onDelete}
        className="px-3 py-1.5 text-xs rounded-lg border border-red-200 bg-red-50 text-red-600 hover:bg-red-100 font-semibold transition shrink-0"
      >
        Delete
      </button>
    </div>
  );
};
