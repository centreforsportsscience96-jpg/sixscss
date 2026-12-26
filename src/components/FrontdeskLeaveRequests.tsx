import React, { useEffect, useMemo, useState } from 'react';
import { useAuth } from '../context/AuthContext';
import { apiGetTableResult, apiInsertRecord, apiUpdateRecord } from '../lib/db';
import {
  CmplBalanceEntry,
  effectiveCmplBalance,
  ElCycleEntry,
  loadCmplBalances,
  loadElCycles,
  loadLeavePolicy,
  loadLeavePolicyFromDb,
  loadUserLeaveInputs,
  LeavePolicySettings,
} from '../lib/attendanceRegistryService';
import {
  AttendanceDay,
  canWithdrawLeave,
  computeLeaveBalances,
  countLeaveWorkingDays as countWorkingDays,
  formatLeaveCycleRange,
} from '../lib/leaveAccrual';
import { FileText, X, Printer } from 'lucide-react';

export interface LegacyLeaveRecord {
  id: number;
  user_id?: string | number;
  staff_id?: number;
  staff_name: string;
  applicant_role?: string;
  department?: string;
  leave_type: string; // 'EL' | 'SL' | 'RH' | 'CMPL' | 'UPL' | legacy values
  leave_sub_type?: 'SL' | 'CL' | '';
  start_date: string;
  end_date: string;
  no_of_days: number;
  total_days?: number;
  status: string; // 'pending' | 'approved' | 'rejected' | 'withdrawn' | capitalized
  handover_name?: string;
  substitute_staff?: string;
  request_leave_from_id?: string;
  request_leave_from_name?: string;
  reviewed_by_name?: string;
  reason: string;
  application_mode?: 'scheduled' | 'unscheduled';
  half_day?: boolean;
  half_day_session?: 'first' | 'last';
  medical_certificate_name?: string;
  branch_name?: string;
  applied_at?: string;
  created_at?: string;
}

const STORAGE_KEY = 'sixs_leave_requests';

function todayYmd(): string {
  const d = new Date();
  const y = d.getFullYear();
  const m = String(d.getMonth() + 1).padStart(2, '0');
  const day = String(d.getDate()).padStart(2, '0');
  return `${y}-${m}-${day}`;
}

function offsetYmd(days: number): string {
  const d = new Date();
  d.setHours(0, 0, 0, 0);
  d.setDate(d.getDate() + days);
  const y = d.getFullYear();
  const m = String(d.getMonth() + 1).padStart(2, '0');
  const day = String(d.getDate()).padStart(2, '0');
  return `${y}-${m}-${day}`;
}

function formatDaysValue(days: number): string {
  const val = Number(days || 0);
  if (!Number.isFinite(val)) return '0';
  return Number.isInteger(val) ? String(val) : val.toFixed(1).replace(/\.0$/, '');
}

function formatHistoryDateRange(start: string, end: string): string {
  if (!start && !end) return '—';
  const fmt = (ymd: string, withYear: boolean) => {
    const d = new Date(`${ymd}T00:00:00`);
    if (Number.isNaN(d.getTime())) return ymd;
    return d.toLocaleDateString('en-US', {
      month: 'short',
      day: 'numeric',
      ...(withYear ? { year: 'numeric' } : {}),
    });
  };
  return `${fmt(start, false)} - ${fmt(end || start, true)}`;
}

function formatAppliedOn(value?: string): string {
  if (!value) return '—';
  const normalized = value.includes('T') ? value : value.replace(' ', 'T');
  const d = new Date(normalized);
  if (Number.isNaN(d.getTime())) return value;
  return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric' }) +
    ', ' +
    d.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit', hour12: true });
}

function normalizeStatus(status?: string): 'pending' | 'approved' | 'rejected' | 'withdrawn' {
  const s = (status || '').trim().toLowerCase();
  if (s === 'approved') return 'approved';
  if (s === 'rejected') return 'rejected';
  if (s === 'withdrawn') return 'withdrawn';
  return 'pending';
}

function formatLeaveTypeShort(rec: LegacyLeaveRecord): string {
  const lt = (rec.leave_type || '').trim();
  const sub = (rec.leave_sub_type || '').trim().toUpperCase();
  if (lt === 'SL' && sub === 'SL') return 'SL (Sick)';
  if (lt === 'SL' && sub === 'CL') return 'SL (Casual)';
  if (lt === 'CMPL') return 'Complimentary';
  return lt || '—';
}

function trimDecimalZero(val: number): string {
  const s = Number(val || 0).toFixed(2).replace(/\.?0+$/, '');
  return s === '' ? '0' : s;
}

export const FrontdeskLeaveRequests: React.FC = () => {
  const { user, role, usersList, activeBranch } = useAuth();
  const policy: LeavePolicySettings = useMemo(() => loadLeavePolicy(), []);

  const currentUserId = String(user?.id ?? '');
  const currentUserName = user?.full_name || user?.name || user?.email || 'Front Desk';

  const [leaves, setLeaves] = useState<LegacyLeaveRecord[]>([]);
  const [cmplBalances, setCmplBalances] = useState<Record<string, CmplBalanceEntry>>({});
  const [elCycles, setElCycles] = useState<Record<string, ElCycleEntry>>({});
  const [accrualPolicy, setAccrualPolicy] = useState<LeavePolicySettings>(policy);
  const [myAttendance, setMyAttendance] = useState<AttendanceDay[]>([]);

  useEffect(() => {
    let mounted = true;
    loadCmplBalances()
      .then((map) => { if (mounted) setCmplBalances(map); })
      .catch(() => { /* no allocation visible: balance stays 0, as in legacy */ });
    loadElCycles()
      .then((map) => { if (mounted) setElCycles(map); })
      .catch(() => { });
    loadLeavePolicyFromDb()
      .then((p) => { if (mounted) setAccrualPolicy(p); })
      .catch(() => { });
    if (currentUserId) {
      loadUserLeaveInputs(currentUserId)
        .then((res) => { if (mounted && res.success) setMyAttendance(res.attendance); })
        .catch(() => { });
    }
    return () => { mounted = false; };
  }, [currentUserId]);

  // Sync mirror to localStorage
  useEffect(() => {
    try {
      localStorage.setItem(STORAGE_KEY, JSON.stringify(leaves));
    } catch (e) {
      console.warn('Error saving leave requests to localStorage:', e);
    }
  }, [leaves]);

  // Fetch leave requests from Supabase (authoritative DB state)
  useEffect(() => {
    let mounted = true;
    apiGetTableResult<any>('leave_requests', { orderBy: 'id', ascending: false })
      .then((res) => {
        if (!mounted) return;
        if (res.success) {
          const formatted: LegacyLeaveRecord[] = res.data.map((r: any) => {
            const idNum = Number(r.id);
            const start = r.start_date || '';
            const end = r.end_date || start;
            const days =
              r.no_of_days !== undefined && r.no_of_days !== null
                ? Number(r.no_of_days)
                : countWorkingDays(start, end) || 1;
            return {
              id: idNum,
              user_id: r.user_id ? String(r.user_id) : (r.staff_id !== undefined ? String(r.staff_id) : undefined),
              staff_id: r.staff_id,
              staff_name: r.staff_name || 'Staff User',
              applicant_role: r.applicant_role || r.role || r.department || '',
              department: r.department || '',
              leave_type: r.leave_type || 'EL',
              leave_sub_type: r.leave_sub_type || '',
              start_date: start,
              end_date: end,
              no_of_days: days,
              total_days: days,
              status: r.status || 'pending',
              handover_name: r.handover_name || r.substitute_staff || '',
              substitute_staff: r.substitute_staff || r.handover_name || '',
              request_leave_from_name: r.request_leave_from_name || '',
              reviewed_by_name: r.reviewed_by_name || '',
              reason: r.reason || '',
              half_day: Boolean(r.half_day),
              half_day_session: r.half_day_session,
              application_mode: r.application_mode,
              branch_name: r.branch_name,
              applied_at: r.created_at ? new Date(r.created_at).toISOString() : new Date().toISOString(),
              created_at: r.created_at || new Date().toISOString(),
            };
          });
          setLeaves(formatted);
        } else {
          try {
            const saved = localStorage.getItem(STORAGE_KEY);
            if (saved) setLeaves(JSON.parse(saved));
          } catch {
            // Ignore offline cache errors
          }
        }
      })
      .catch((err) => console.warn('Could not fetch leave requests from DB:', err));
    return () => {
      mounted = false;
    };
  }, []);

  // Approver (Super Admin / Director) options
  const superAdminOptions = useMemo(() => {
    const matches = (usersList || []).filter((u) => {
      const r = (u.role || '').trim().toLowerCase();
      return (r === 'super admin' || r === 'director') && (u.is_active ?? true);
    });
    return matches.map((u) => ({
      id: String(u.id),
      name: u.full_name || u.username,
    }));
  }, [usersList]);

  // Handover Staff Member options (active staff/admin/IT, excluding non-staff & current user)
  const staffHandoverOptions = useMemo(() => {
    const excludedRoles = new Set([
      'athlete',
      'intern',
      'coach',
      'college',
      'company',
      'visitor',
      'special athlete',
    ]);
    return (usersList || [])
      .filter((u) => {
        if (String(u.id) === currentUserId) return false;
        if (u.is_active === false) return false;
        const r = (u.role || '').trim().toLowerCase();
        if (excludedRoles.has(r)) return false;
        return true;
      })
      .map((u) => ({
        id: String(u.id),
        name: u.full_name || u.username,
      }))
      .sort((a, b) => a.name.localeCompare(b.name));
  }, [usersList, currentUserId]);

  // Helper to determine whether a record belongs to current logged-in user
  const isOwnLeave = (rec: LegacyLeaveRecord): boolean => {
    if (rec.user_id !== undefined && String(rec.user_id) !== '') {
      return String(rec.user_id) === currentUserId;
    }
    if (rec.staff_id !== undefined && String(rec.staff_id) === currentUserId) {
      return true;
    }
    return (rec.staff_name || '').trim().toLowerCase() === currentUserName.trim().toLowerCase();
  };

  const myLeaves = useMemo(() => {
    return leaves
      .filter(isOwnLeave)
      .sort((a, b) => {
        const ta = new Date(a.applied_at || a.created_at || 0).getTime();
        const tb = new Date(b.applied_at || b.created_at || 0).getTime();
        return tb - ta;
      });
  }, [leaves, currentUserId, currentUserName]);

  // Calculate live balances synced with user's pending/approved applications
  // EL / SL / RH for the current leave year, from the legacy accrual rules (src/lib/leaveAccrual.ts):
  // EL is earned from attended days, plus capped carry-forward, minus pending/approved EL in the leave year.
  const accrual = useMemo(
    () =>
      computeLeaveBalances({
        policy: accrualPolicy,
        personalStart: elCycles[currentUserId]?.start_date || null,
        attendance: myAttendance,
        leaves: myLeaves,
      }),
    [accrualPolicy, elCycles, currentUserId, myAttendance, myLeaves]
  );

  const balances = useMemo(() => {
    // Complimentary leave is allocated by IT Support and stored in Supabase (app_settings attendance_cmpl_balances).
    const cmplEntry = cmplBalances[currentUserId];
    const cmplAvailable = effectiveCmplBalance(cmplEntry, myLeaves);
    const cmplExpiresAt = cmplAvailable > 0 ? String(cmplEntry?.expires_at || '').slice(0, 10) : '';

    return {
      el: accrual.el.balance,
      sl: accrual.sl.balance,
      rh: accrual.rh.balance,
      cmpl: cmplAvailable,
      cmplExpiresAt,
    };
  }, [accrual, myLeaves, currentUserId, cmplBalances]);

  // Sorted All Staff Leave Requests matching legacy ORDER BY FIELD(status, 'pending','approved','rejected','withdrawn'), created_at DESC
  const sortedAllLeaves = useMemo(() => {
    const rank: Record<string, number> = {
      pending: 0,
      approved: 1,
      rejected: 2,
      withdrawn: 3,
    };
    return [...leaves].sort((a, b) => {
      const ra = rank[normalizeStatus(a.status)] ?? 4;
      const rb = rank[normalizeStatus(b.status)] ?? 4;
      if (ra !== rb) return ra - rb;
      const ta = new Date(a.applied_at || a.created_at || 0).getTime();
      const tb = new Date(b.applied_at || b.created_at || 0).getTime();
      return tb - ta;
    });
  }, [leaves]);

  // Modal visibility state
  const [applyModalOpen, setApplyModalOpen] = useState(false);
  const [unscheduledModalOpen, setUnscheduledModalOpen] = useState(false);
  const [policyModalOpen, setPolicyModalOpen] = useState(false);

  // Apply for Leave Modal state
  const [leaveType, setLeaveType] = useState<'EL' | 'SL' | 'RH' | 'CMPL' | 'UPL'>('EL');
  const [slSubType, setSlSubType] = useState<'SL' | 'CL'>('SL');
  const [startDate, setStartDate] = useState('');
  const [endDate, setEndDate] = useState('');
  const [leaveDuration, setLeaveDuration] = useState<'full' | 'half'>('full');
  const [halfDaySession, setHalfDaySession] = useState<'first' | 'last'>('first');
  const [requestLeaveFromId, setRequestLeaveFromId] = useState('');
  const [handoverUserId, setHandoverUserId] = useState('');
  const [medicalCertFileName, setMedicalCertFileName] = useState('');
  const [reason, setReason] = useState('');
  const [submitMessage, setSubmitMessage] = useState<{ ok: boolean; text: string } | null>(null);

  // Unscheduled Leave Modal state
  const [uplStartDate, setUplStartDate] = useState(todayYmd());
  const [uplEndDate, setUplEndDate] = useState(todayYmd());
  const [uplDuration, setUplDuration] = useState<'full' | 'half'>('full');
  const [uplHalfDaySession, setUplHalfDaySession] = useState<'first' | 'last'>('first');
  const [uplRequestLeaveFromId, setUplRequestLeaveFromId] = useState('');
  const [uplHandoverUserId, setUplHandoverUserId] = useState('');
  const [uplReason, setUplReason] = useState('');

  const earnedNoticeDays = Math.max(0, Number(policy.earned_leave_notice_days ?? 7));
  const minApplyStartDate = leaveType === 'EL' ? offsetYmd(earnedNoticeDays) : todayYmd();

  const isTodaySelected = (startDate || todayYmd()) === todayYmd();
  const isAfterSickCutoff = new Date().getHours() >= 9;
  const sickDisabledForToday = isTodaySelected && isAfterSickCutoff;

  const computedDays = useMemo(() => {
    if (!startDate || !endDate) return 0;
    if (leaveDuration === 'half') return 0.5;
    return countWorkingDays(startDate, endDate);
  }, [startDate, endDate, leaveDuration]);

  const needsMedicalCert = leaveType === 'SL' && slSubType === 'SL' && computedDays > 2;

  const currentTypeBalance =
    leaveType === 'EL'
      ? balances.el
      : leaveType === 'SL'
      ? balances.sl
      : leaveType === 'RH'
      ? balances.rh
      : leaveType === 'CMPL'
      ? balances.cmpl
      : 999;

  const exceedsBalance =
    computedDays > currentTypeBalance && ['EL', 'SL', 'RH', 'CMPL'].includes(leaveType);

  const openApplyModal = () => {
    const defaultType: 'EL' | 'SL' | 'RH' | 'CMPL' | 'UPL' =
      balances.el > 0 ? 'EL' : 'SL';
    setLeaveType(defaultType);
    setSlSubType(isAfterSickCutoff ? 'CL' : 'SL');
    setStartDate('');
    setEndDate('');
    setLeaveDuration('full');
    setHalfDaySession('first');
    setRequestLeaveFromId(superAdminOptions[0]?.id || '');
    setHandoverUserId('');
    setMedicalCertFileName('');
    setReason('');
    setApplyModalOpen(true);
  };

  const openUnscheduledModal = () => {
    const today = todayYmd();
    setUplStartDate(today);
    setUplEndDate(today);
    setUplDuration('full');
    setUplHalfDaySession('first');
    setUplRequestLeaveFromId(superAdminOptions[0]?.id || '');
    setUplHandoverUserId('');
    setUplReason('');
    setUnscheduledModalOpen(true);
  };

  const handleLeaveTypeChange = (nextType: 'EL' | 'SL' | 'RH' | 'CMPL' | 'UPL') => {
    setLeaveType(nextType);
    const minD = nextType === 'EL' ? offsetYmd(earnedNoticeDays) : todayYmd();
    if (startDate && startDate < minD) {
      setStartDate(minD);
      if (endDate && endDate < minD) setEndDate(minD);
    }
    if (nextType === 'SL' && isTodaySelected && isAfterSickCutoff) {
      setSlSubType('CL');
    }
  };

  const handleStartDateChange = (val: string) => {
    setStartDate(val);
    if (leaveDuration === 'half') {
      setEndDate(val);
    } else if (!endDate || (val && endDate < val)) {
      setEndDate(val);
    }
    if (val === todayYmd() && isAfterSickCutoff && slSubType === 'SL') {
      setSlSubType('CL');
    }
  };

  const handleDurationChange = (dur: 'full' | 'half') => {
    setLeaveDuration(dur);
    if (dur === 'half' && startDate) {
      setEndDate(startDate);
    }
  };

  const handleMedicalFileChange = (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    if (!file) {
      setMedicalCertFileName('');
      return;
    }
    if (file.size > 51200) {
      alert('Medical certificate must be 50 KB or smaller.');
      e.target.value = '';
      setMedicalCertFileName('');
      return;
    }
    setMedicalCertFileName(file.name);
  };

  const handleApplySubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!startDate || !endDate) {
      alert('Start date and end date are required.');
      return;
    }
    if (endDate < startDate) {
      alert('Invalid dates. End date must be on or after start date.');
      return;
    }
    if (leaveDuration === 'half' && startDate !== endDate) {
      alert('Half day leave can only be applied for a single date.');
      return;
    }
    const days = leaveDuration === 'half' ? 0.5 : countWorkingDays(startDate, endDate);
    if (days <= 0) {
      alert('Selected date range contains no working days (Sundays are not counted as leave).');
      return;
    }
    if (leaveType === 'RH' && (startDate !== endDate || days !== 1)) {
      alert('Restricted Holiday can only be applied for one day at a time.');
      return;
    }
    if (leaveType === 'CMPL' && balances.cmpl <= 0) {
      alert('You have no complimentary leave balance. Contact IT Support to allocate complimentary leave.');
      return;
    }
    if (['EL', 'SL', 'RH', 'CMPL'].includes(leaveType) && days > currentTypeBalance) {
      alert(`Insufficient ${leaveType} leave balance (${currentTypeBalance.toFixed(1)} days remaining).`);
      return;
    }
    if (needsMedicalCert && !medicalCertFileName) {
      alert('Medical certificate is mandatory when Sick Leave exceeds 2 days.');
      return;
    }

    const handoverObj = staffHandoverOptions.find((s) => s.id === handoverUserId);
    const approverObj = superAdminOptions.find((s) => s.id === requestLeaveFromId);
    const nowIso = new Date().toISOString();

    // The database fills in the staff number of the signed-in person
    const staffIdNum = Number(currentUserId) > 0 ? Number(currentUserId) : null;
    const dbRes = await apiInsertRecord<any>('leave_requests', {
      user_id: currentUserId,
      staff_id: staffIdNum,
      staff_name: currentUserName,
      applicant_role: role || 'Frontdesk',
      department: 'Administration',
      leave_type: leaveType,
      leave_sub_type: leaveType === 'SL' ? slSubType : '',
      start_date: startDate,
      end_date: endDate,
      no_of_days: days,
      handover_name: handoverObj?.name || '',
      substitute_staff: handoverObj?.name || '',
      request_leave_from_name: approverObj?.name || '',
      reason: reason.trim(),
      status: 'pending',
      half_day: leaveDuration === 'half',
      half_day_session: leaveDuration === 'half' ? halfDaySession : null,
      application_mode: 'scheduled',
      medical_certificate_name: medicalCertFileName || null,
      branch_name: activeBranch?.name || 'Bengaluru - Main High Performance Centre',
    });

    if (!dbRes.success) {
      alert(`The leave application was not saved: ${dbRes.error || 'please try again'}`);
      return;
    }

    const record: LegacyLeaveRecord = {
      id: dbRes.data?.id ?? Date.now(),
      user_id: currentUserId,
      staff_id: staffIdNum ?? undefined,
      staff_name: currentUserName,
      applicant_role: role || 'Frontdesk',
      department: 'Administration',
      leave_type: leaveType,
      leave_sub_type: leaveType === 'SL' ? slSubType : '',
      start_date: startDate,
      end_date: endDate,
      no_of_days: days,
      total_days: days,
      status: 'pending',
      handover_name: handoverObj?.name || '',
      substitute_staff: handoverObj?.name || '',
      request_leave_from_id: approverObj?.id || requestLeaveFromId,
      request_leave_from_name: approverObj?.name || '',
      reviewed_by_name: '',
      reason: reason.trim(),
      application_mode: 'scheduled',
      half_day: leaveDuration === 'half',
      half_day_session: leaveDuration === 'half' ? halfDaySession : undefined,
      medical_certificate_name: medicalCertFileName || undefined,
      branch_name: activeBranch?.name || 'Bengaluru - Main High Performance Centre',
      applied_at: nowIso,
      created_at: nowIso,
    };

    setLeaves((prev) => [record, ...prev]);

    setApplyModalOpen(false);
    setSubmitMessage({
      ok: true,
      text: 'Leave application submitted for approval.',
    });
    setTimeout(() => setSubmitMessage(null), 4000);
  };

  const handleUnscheduledSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!uplStartDate || !uplEndDate) {
      alert('Start date and end date are required.');
      return;
    }
    if (uplEndDate < uplStartDate) {
      alert('End date must be on or after start date.');
      return;
    }
    const days = uplDuration === 'half' ? 0.5 : countWorkingDays(uplStartDate, uplEndDate);
    if (days <= 0) {
      alert('Selected date range contains no working days (Sundays are not counted as leave).');
      return;
    }

    const handoverObj = staffHandoverOptions.find((s) => s.id === uplHandoverUserId);
    const approverObj = superAdminOptions.find((s) => s.id === uplRequestLeaveFromId);
    const nowIso = new Date().toISOString();
    // The database fills in the staff number of the signed-in person
    const staffIdNum = Number(currentUserId) > 0 ? Number(currentUserId) : null;
    const effectiveEnd = uplDuration === 'half' ? uplStartDate : uplEndDate;

    const dbRes = await apiInsertRecord<any>('leave_requests', {
      user_id: currentUserId,
      staff_id: staffIdNum,
      staff_name: currentUserName,
      applicant_role: role || 'Frontdesk',
      department: 'Administration',
      leave_type: 'UPL',
      leave_sub_type: '',
      start_date: uplStartDate,
      end_date: effectiveEnd,
      no_of_days: days,
      handover_name: handoverObj?.name || '',
      substitute_staff: handoverObj?.name || '',
      request_leave_from_name: approverObj?.name || '',
      reason: uplReason.trim(),
      status: 'pending',
      half_day: uplDuration === 'half',
      half_day_session: uplDuration === 'half' ? uplHalfDaySession : null,
      application_mode: 'unscheduled',
      branch_name: activeBranch?.name || 'Bengaluru - Main High Performance Centre',
    });

    if (!dbRes.success) {
      alert(`The leave application was not saved: ${dbRes.error || 'please try again'}`);
      return;
    }

    const record: LegacyLeaveRecord = {
      id: dbRes.data?.id ?? Date.now(),
      user_id: currentUserId,
      staff_id: staffIdNum ?? undefined,
      staff_name: currentUserName,
      applicant_role: role || 'Frontdesk',
      department: 'Administration',
      leave_type: 'UPL',
      leave_sub_type: '',
      start_date: uplStartDate,
      end_date: effectiveEnd,
      no_of_days: days,
      total_days: days,
      status: 'pending',
      handover_name: handoverObj?.name || '',
      substitute_staff: handoverObj?.name || '',
      request_leave_from_id: approverObj?.id || uplRequestLeaveFromId,
      request_leave_from_name: approverObj?.name || '',
      reviewed_by_name: '',
      reason: uplReason.trim(),
      application_mode: 'unscheduled',
      half_day: uplDuration === 'half',
      half_day_session: uplDuration === 'half' ? uplHalfDaySession : undefined,
      branch_name: activeBranch?.name || 'Bengaluru - Main High Performance Centre',
      applied_at: nowIso,
      created_at: nowIso,
    };

    setLeaves((prev) => [record, ...prev]);

    setUnscheduledModalOpen(false);
    setSubmitMessage({
      ok: true,
      text: 'Unscheduled Leave (UPL) submitted for approval.',
    });
    setTimeout(() => setSubmitMessage(null), 4000);
  };

  const handleWithdraw = async (id: number) => {
    const target = leaves.find((l) => l.id === id);
    if (!target || !canWithdrawLeave(target)) {
      alert('This request cannot be withdrawn: only pending requests can be withdrawn, until 9:30 AM on the first leave day.');
      return;
    }
    if (!window.confirm('Withdraw this pending leave application? Its quota will be restored.')) {
      return;
    }
    const res = await apiUpdateRecord('leave_requests', id, { status: 'Withdrawn' });
    if (!res.success || res.updatedCount === 0) {
      alert(`The request was not withdrawn: ${res.error || 'please try again'}`);
      return;
    }
    setLeaves((prev) =>
      prev.map((l) => (l.id === id ? { ...l, status: 'withdrawn' } : l))
    );
  };

  const annualDisplay = trimDecimalZero(policy.annual_entitlement_days ?? 12);
  const sickDisplay = trimDecimalZero(Math.max(8, policy.sick_leave_days ?? 8));
  const rhDisplay = trimDecimalZero(policy.restricted_holidays_days ?? 2);
  const workingDaysPerEl = Math.max(1, Number(policy.working_days_per_leave_day ?? 20));

  const modalInputClass =
    'w-full px-5 py-3.5 bg-slate-50 border border-slate-200 rounded-2xl font-semibold text-sm text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none';
  const modalLabelClass =
    'block text-[0.6rem] font-black uppercase tracking-widest text-slate-400 mb-2 ml-1';

  return (
    <div className="max-w-6xl mx-auto">
      {/* Page Description Note matching legacy header subtitle */}
      <p className="text-xs text-slate-500 mb-5">
        Apply for your own leave above; every staff member&apos;s leave applications and their status are listed below.
      </p>

      {submitMessage && (
        <div
          className={`mb-5 px-4 py-3 rounded-xl border text-xs font-bold ${
            submitMessage.ok
              ? 'bg-emerald-50 border-emerald-200 text-emerald-800'
              : 'bg-rose-50 border-rose-200 text-rose-700'
          }`}
        >
          {submitMessage.text}
        </div>
      )}

      {/* Action Buttons Row */}
      <div className="flex flex-wrap gap-3 mb-6">
        <button
          type="button"
          onClick={openApplyModal}
          className="px-5 py-2.5 rounded-xl font-black text-xs uppercase tracking-widest border-2 transition bg-white/80 text-blue-600 border-blue-100 hover:bg-blue-50 shadow-sm"
        >
          Apply for Leave
        </button>
        <button
          type="button"
          onClick={openUnscheduledModal}
          className="px-5 py-2.5 rounded-xl font-black text-xs uppercase tracking-widest border-2 transition bg-white/80 text-blue-600 border-blue-100 hover:bg-blue-50 shadow-sm"
        >
          Unscheduled Leave
        </button>
        <button
          type="button"
          onClick={() => setPolicyModalOpen(true)}
          className="px-5 py-2.5 rounded-xl font-black text-xs uppercase tracking-widest border-2 transition bg-green-600 border-green-500 text-white hover:bg-green-700 shadow-sm flex items-center gap-2"
        >
          <FileText className="w-4 h-4" />
          View Leave Policies
        </button>
      </div>

      {/* Leave Status and History Section */}
      <div className="grid grid-cols-1 lg:grid-cols-12 gap-8 mb-8">
        {/* Leave Quota Balances */}
        <div className="lg:col-span-4 space-y-4">
          <div className="bg-white/95 backdrop-blur-3xl border border-white/50 rounded-[2rem] p-6 shadow-sm">
            <h3 className="text-[0.65rem] font-black text-slate-500 uppercase tracking-widest mb-4">
              Leave Quota Balances
            </h3>
            <div className="grid grid-cols-2 gap-4">
              <div className="p-4 rounded-2xl bg-blue-50/50 border border-blue-100">
                <p className="text-[0.55rem] font-black uppercase tracking-widest text-blue-500 mb-1">
                  Earned (EL)
                </p>
                <p className="text-2xl font-black text-slate-800">
                  {balances.el.toFixed(1)}{' '}
                  <span className="text-[0.65rem] font-bold opacity-50">days</span>
                </p>
                <p className="text-[0.6rem] text-slate-500 mt-1 leading-snug">
                  {accrual.el.working_days} days worked → {accrual.el.earned} earned
                  {accrual.el.carry_forward > 0 ? ` + ${trimDecimalZero(accrual.el.carry_forward)} carried` : ''}
                  {accrual.el.used > 0 ? ` − ${trimDecimalZero(accrual.el.used)} used` : ''}
                </p>
              </div>
              <div className="p-4 rounded-2xl bg-emerald-50/50 border border-emerald-100">
                <p className="text-[0.55rem] font-black uppercase tracking-widest text-emerald-600 mb-1">
                  Sick/Casual (SL/CL)
                </p>
                <p className="text-2xl font-black text-slate-800">
                  {balances.sl.toFixed(1)}{' '}
                  <span className="text-[0.65rem] font-bold opacity-50">days</span>
                </p>
              </div>
              <div className="p-4 rounded-2xl bg-violet-50/50 border border-violet-100 col-span-2">
                <p className="text-[0.55rem] font-black uppercase tracking-widest text-violet-600 mb-1">
                  Complimentary (CMPL)
                </p>
                <p className="text-2xl font-black text-slate-800">
                  {balances.cmpl.toFixed(1)}{' '}
                  <span className="text-[0.65rem] font-bold opacity-50">days</span>
                </p>
                {balances.cmpl > 0 && balances.cmplExpiresAt ? (
                  <p className="text-[0.6rem] text-slate-500 mt-1">
                    Expires {balances.cmplExpiresAt} (1 month from allocation).
                  </p>
                ) : (
                  <p className="text-[0.6rem] text-slate-500 mt-1">
                    Allocated by IT Support only. Unused balance expires 1 month after allocation.
                  </p>
                )}
              </div>
            </div>
            <p className="text-[0.6rem] font-bold text-slate-600 mt-4">
              Leave year: {formatLeaveCycleRange(accrual.bounds)}
              {accrual.bounds.personal_start ? ' (personal cycle set by IT Support)' : ''}
            </p>
            <p className="text-[0.6rem] text-slate-500 mt-2 leading-relaxed">
              {policy.entitlement_note ||
                'Earned gradually: 1 day of EL for every 20 working days completed. Example: 100 working days = 5 days of EL.'}
            </p>
            <p className="text-[0.6rem] text-slate-500 mt-2 leading-relaxed">
              Counts decrease upon application. If rejected, the count is restored.
            </p>
          </div>
        </div>

        {/* Previous Leaves History */}
        <div className="lg:col-span-8">
          <div className="bg-white/95 backdrop-blur-3xl border border-white/50 rounded-[2rem] p-6 shadow-sm h-full flex flex-col">
            <h3 className="text-[0.65rem] font-black text-slate-500 uppercase tracking-widest mb-4">
              Previous Leaves History
            </h3>
            <div className="flex-1 overflow-x-auto">
              <table className="w-full text-left">
                <thead>
                  <tr className="text-[0.55rem] font-black uppercase tracking-widest text-slate-500 border-b border-slate-100">
                    <th className="pb-3 px-2">Type</th>
                    <th className="pb-3 px-2">Dates</th>
                    <th className="pb-3 px-2">Days</th>
                    <th className="pb-3 px-2">Status</th>
                    <th className="pb-3 px-2">Applied On</th>
                  </tr>
                </thead>
                <tbody className="text-xs">
                  {myLeaves.length === 0 ? (
                    <tr>
                      <td colSpan={5} className="py-10 text-center text-slate-500 italic">
                        No leave applications found.
                      </td>
                    </tr>
                  ) : (
                    myLeaves.slice(0, 10).map((h) => {
                      const st = normalizeStatus(h.status);
                      const statusCls =
                        st === 'approved'
                          ? 'text-emerald-500'
                          : st === 'rejected'
                          ? 'text-rose-500'
                          : st === 'withdrawn'
                          ? 'text-slate-500'
                          : 'text-amber-500';
                      const days = Number(h.no_of_days ?? h.total_days ?? 0);
                      return (
                        <tr
                          key={h.id}
                          className="border-b border-slate-100/80 last:border-0 hover:bg-black/[0.02] transition-colors"
                        >
                          <td className="py-3 px-2 font-bold text-slate-800">
                            {formatLeaveTypeShort(h)}
                          </td>
                          <td className="py-3 px-2 text-slate-500">
                            {formatHistoryDateRange(h.start_date, h.end_date)}
                          </td>
                          <td className="py-3 px-2 font-bold text-slate-700">
                            {formatDaysValue(days)}
                          </td>
                          <td className="py-3 px-2">
                            <span className={`font-black uppercase tracking-tighter ${statusCls}`}>
                              {st}
                            </span>
                          </td>
                          <td className="py-3 px-2 text-slate-500 opacity-70">
                            {formatAppliedOn(h.applied_at || h.created_at)}
                          </td>
                        </tr>
                      );
                    })
                  )}
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>

      {/* All Staff Leave Requests Section */}
      <div className="mb-3">
        <h2 className="text-sm font-black uppercase tracking-wider text-slate-500">
          All Staff Leave Requests
        </h2>
      </div>
      <div className="bg-white/90 border border-slate-200 rounded-2xl shadow-sm overflow-hidden">
        <div className="overflow-x-auto">
          <table className="min-w-full text-sm">
            <thead>
              <tr className="text-left text-xs font-black uppercase tracking-wider text-slate-500 border-b border-slate-200 bg-slate-50">
                <th className="px-4 py-3">Applicant</th>
                <th className="px-4 py-3">Type</th>
                <th className="px-4 py-3">From</th>
                <th className="px-4 py-3">To</th>
                <th className="px-4 py-3">Days</th>
                <th className="px-4 py-3">Status</th>
                <th className="px-4 py-3">Handover</th>
                <th className="px-4 py-3">Reviewed By</th>
                <th className="px-4 py-3">Reason</th>
                <th className="px-4 py-3"></th>
              </tr>
            </thead>
            <tbody>
              {sortedAllLeaves.length === 0 ? (
                <tr>
                  <td colSpan={10} className="px-4 py-10 text-center text-slate-500">
                    No leave applications have been submitted yet.
                  </td>
                </tr>
              ) : (
                sortedAllLeaves.map((r) => {
                  const st = normalizeStatus(r.status);
                  const statusLabel = st.charAt(0).toUpperCase() + st.slice(1);
                  const statusClass =
                    st === 'approved'
                      ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                      : st === 'rejected'
                      ? 'bg-rose-50 text-rose-700 border-rose-200'
                      : st === 'withdrawn'
                      ? 'bg-slate-100 text-slate-500 border-slate-200'
                      : 'bg-amber-50 text-amber-700 border-amber-200';
                  const own = isOwnLeave(r);
                  const days = Number(r.no_of_days ?? r.total_days ?? 0);
                  const handover = r.handover_name || r.substitute_staff || '—';
                  const reviewedBy = r.reviewed_by_name || '—';

                  return (
                    <tr
                      key={r.id}
                      className="border-b border-slate-100 hover:bg-slate-50/80"
                    >
                      <td className="px-4 py-3 font-semibold text-slate-800">
                        {r.staff_name}
                        {(r.applicant_role || r.department) && (
                          <span className="block text-[10px] font-normal text-slate-400">
                            {r.applicant_role || r.department}
                          </span>
                        )}
                      </td>
                      <td className="px-4 py-3 font-semibold text-slate-800">
                        {r.leave_type}
                      </td>
                      <td className="px-4 py-3 text-slate-600">{r.start_date}</td>
                      <td className="px-4 py-3 text-slate-600">{r.end_date}</td>
                      <td className="px-4 py-3 text-slate-700">{formatDaysValue(days)}</td>
                      <td className="px-4 py-3">
                        <span
                          className={`inline-flex items-center px-2.5 py-1 rounded-full border text-[11px] font-bold ${statusClass}`}
                        >
                          {statusLabel}
                        </span>
                      </td>
                      <td className="px-4 py-3 text-slate-600">{handover}</td>
                      <td className="px-4 py-3 text-slate-600">{reviewedBy}</td>
                      <td
                        className="px-4 py-3 text-slate-600 max-w-xs truncate"
                        title={r.reason || ''}
                      >
                        {r.reason && r.reason.trim() !== '' ? r.reason : '—'}
                      </td>
                      <td className="px-4 py-3 text-right">
                        {own && canWithdrawLeave(r) && (
                          <button
                            type="button"
                            onClick={() => handleWithdraw(r.id)}
                            className="px-3 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-600 border border-rose-200 text-xs font-bold"
                          >
                            Withdraw
                          </button>
                        )}
                      </td>
                    </tr>
                  );
                })
              )}
            </tbody>
          </table>
        </div>
      </div>

      {/* Apply for Leave Modal */}
      {applyModalOpen && (
        <div className="fixed inset-0 z-50 overflow-y-auto">
          <div className="flex min-h-full items-center justify-center p-4">
            <div
              className="fixed inset-0 bg-black/60"
              onClick={() => setApplyModalOpen(false)}
            />
            <div className="relative bg-white/95 backdrop-blur-3xl border border-white/50 rounded-2xl shadow-2xl max-w-lg w-full max-h-[90vh] overflow-y-auto">
              <div className="p-6">
                <h2 className="text-xl font-black text-slate-800 border-b border-slate-100 pb-4 mb-5">
                  Apply for Leave
                </h2>
                <p className="text-xs text-slate-500 mb-6 leading-relaxed">
                  {policy.policy_heading}: {policy.policy_description}
                </p>

                <form onSubmit={handleApplySubmit} className="space-y-4">
                  <div>
                    <label className={modalLabelClass}>Leave type</label>
                    <select
                      value={leaveType}
                      onChange={(e) => handleLeaveTypeChange(e.target.value as any)}
                      className={modalInputClass}
                    >
                      <option value="EL" disabled={balances.el <= 0}>
                        Earned Leave (EL) – {annualDisplay} days/year, earned 1 day per{' '}
                        {workingDaysPerEl} working days
                        {balances.el <= 0 ? ' (Insufficient balance)' : ''}
                      </option>
                      <option value="SL">
                        Sick/Casual Leave (SL/CL) – {sickDisplay} days/year,{' '}
                        {policy.sick_leave_requirement}
                      </option>
                      <option value="RH" disabled={balances.rh <= 0}>
                        Restricted Holiday (RH) – {rhDisplay} days/year,{' '}
                        {policy.restricted_holidays_note}
                        {balances.rh <= 0 ? ' (Insufficient balance)' : ''}
                      </option>
                      <option value="CMPL" disabled={balances.cmpl <= 0}>
                        Complimentary Leave (CMPL) – {balances.cmpl.toFixed(1)} days available
                        {balances.cmpl <= 0 ? ' (Not allocated)' : ''}
                      </option>
                      <option value="UPL">Unpaid Leave (UPL)</option>
                    </select>

                    {leaveType === 'EL' && (
                      <p className="text-xs text-amber-500 mt-1">
                        Earned gradually: 1 day for every {workingDaysPerEl} working days.{' '}
                        {earnedNoticeDays} days notice required for EL.
                      </p>
                    )}
                    {leaveType === 'SL' && (
                      <p className="text-xs text-amber-500 mt-1">
                        {policy.sick_leave_requirement}. Select Sick or Casual below.
                      </p>
                    )}
                    {leaveType === 'RH' && (
                      <p className="text-xs text-amber-500 mt-1">
                        {policy.restricted_holidays_note} Use for festival leave only. Declared
                        holidays cannot be selected.
                      </p>
                    )}
                    {leaveType === 'CMPL' && (
                      <p className="text-xs text-amber-500 mt-1">
                        Complimentary leave is allocated by IT Support. No notice or certificate
                        rules apply.
                      </p>
                    )}
                  </div>

                  {leaveType === 'SL' && (
                    <div>
                      <label className={modalLabelClass}>
                        Sick/Casual choice <span className="text-red-500">*</span>
                      </label>
                      <div className="flex flex-wrap gap-4 text-xs font-semibold text-slate-700">
                        <label className="inline-flex items-center gap-2">
                          <input
                            type="radio"
                            name="sl_sub_type"
                            value="SL"
                            checked={slSubType === 'SL'}
                            disabled={sickDisabledForToday}
                            onChange={() => setSlSubType('SL')}
                          />
                          Sick Leave
                        </label>
                        <label className="inline-flex items-center gap-2">
                          <input
                            type="radio"
                            name="sl_sub_type"
                            value="CL"
                            checked={slSubType === 'CL'}
                            onChange={() => setSlSubType('CL')}
                          />
                          Casual Leave
                        </label>
                      </div>
                      {sickDisabledForToday && (
                        <p className="text-xs text-amber-500 mt-1">
                          Sick Leave for today can be applied before 9:00 AM only.
                        </p>
                      )}
                    </div>
                  )}

                  <div>
                    <label className={modalLabelClass}>
                      From date <span className="text-red-500">*</span>
                    </label>
                    <input
                      type="date"
                      required
                      min={minApplyStartDate}
                      value={startDate}
                      onChange={(e) => handleStartDateChange(e.target.value)}
                      className={modalInputClass}
                    />
                  </div>

                  <div>
                    <label className={modalLabelClass}>
                      To date <span className="text-red-500">*</span>
                    </label>
                    <input
                      type="date"
                      required
                      min={startDate || minApplyStartDate}
                      value={endDate}
                      onChange={(e) => setEndDate(e.target.value)}
                      className={modalInputClass}
                    />
                  </div>

                  <div>
                    <label className={modalLabelClass}>No. of days</label>
                    <input
                      type="text"
                      readOnly
                      value={formatDaysValue(computedDays)}
                      className={`${modalInputClass} opacity-60 cursor-not-allowed ${
                        exceedsBalance ? 'text-rose-500 border-rose-300' : ''
                      }`}
                    />
                  </div>

                  <div>
                    <label className={modalLabelClass}>Leave duration</label>
                    <select
                      value={leaveDuration}
                      onChange={(e) => handleDurationChange(e.target.value as 'full' | 'half')}
                      className={modalInputClass}
                    >
                      <option value="full">Full day leave</option>
                      <option value="half">Apply as half day leave</option>
                    </select>
                  </div>

                  {leaveDuration === 'half' && (
                    <div className="rounded-2xl border border-slate-100 px-4 py-3 bg-slate-50/70">
                      <label className={modalLabelClass}>Half day session</label>
                      <div className="flex flex-wrap gap-4 text-xs font-semibold text-slate-700">
                        <label className="inline-flex items-center gap-2">
                          <input
                            type="radio"
                            name="half_day_session"
                            value="first"
                            checked={halfDaySession === 'first'}
                            onChange={() => setHalfDaySession('first')}
                          />
                          First half of the day
                        </label>
                        <label className="inline-flex items-center gap-2">
                          <input
                            type="radio"
                            name="half_day_session"
                            value="last"
                            checked={halfDaySession === 'last'}
                            onChange={() => setHalfDaySession('last')}
                          />
                          Last half of the day
                        </label>
                      </div>
                    </div>
                  )}

                  <div>
                    <label className={modalLabelClass}>
                      Request leave from <span className="text-red-500">*</span>
                    </label>
                    <select
                      required={superAdminOptions.length > 0}
                      value={requestLeaveFromId}
                      onChange={(e) => setRequestLeaveFromId(e.target.value)}
                      className={modalInputClass}
                    >
                      <option value="">- Select Super Admin -</option>
                      {superAdminOptions.map((sa) => (
                        <option key={sa.id} value={sa.id}>
                          {sa.name}
                        </option>
                      ))}
                    </select>
                  </div>

                  <div>
                    <label className={modalLabelClass}>Handover duties</label>
                    <select
                      value={handoverUserId}
                      onChange={(e) => setHandoverUserId(e.target.value)}
                      className={modalInputClass}
                    >
                      <option value="">- Select Staff Member -</option>
                      {staffHandoverOptions.map((st) => (
                        <option key={st.id} value={st.id}>
                          {st.name}
                        </option>
                      ))}
                    </select>
                  </div>

                  {needsMedicalCert && (
                    <div>
                      <label className={modalLabelClass}>
                        Medical certificate (PDF, JPG, PNG, max 50 KB)
                      </label>
                      <input
                        type="file"
                        accept=".pdf,.jpg,.jpeg,.png"
                        required
                        onChange={handleMedicalFileChange}
                        className="block text-sm w-full text-slate-500 file:bg-blue-50 file:text-blue-600 file:font-semibold file:px-4 file:py-2 file:rounded-xl file:border-0 file:mr-4"
                      />
                    </div>
                  )}

                  <div>
                    <label className={modalLabelClass}>Reason / remarks</label>
                    <textarea
                      rows={3}
                      value={reason}
                      onChange={(e) => setReason(e.target.value)}
                      placeholder="Brief reason for leave"
                      className={`${modalInputClass} resize-none`}
                    />
                  </div>

                  <div className="flex flex-wrap gap-3 mt-7 pt-5 border-slate-100 border-t">
                    <button
                      type="submit"
                      className="px-6 py-3 font-black text-[0.65rem] uppercase tracking-widest rounded-xl transition bg-blue-600 hover:bg-blue-700 text-white shadow-lg shadow-blue-500/20"
                    >
                      Submit application
                    </button>
                    <button
                      type="button"
                      onClick={() => setApplyModalOpen(false)}
                      className="px-6 py-3 font-black text-[0.65rem] uppercase tracking-widest rounded-xl transition bg-slate-100 hover:bg-slate-200 text-slate-600 border border-slate-200"
                    >
                      Cancel
                    </button>
                  </div>
                </form>
              </div>
            </div>
          </div>
        </div>
      )}

      {/* Unscheduled Leave Modal */}
      {unscheduledModalOpen && (
        <div className="fixed inset-0 z-50 overflow-y-auto">
          <div className="flex min-h-full items-center justify-center p-4">
            <div
              className="fixed inset-0 bg-black/60"
              onClick={() => setUnscheduledModalOpen(false)}
            />
            <div className="relative bg-white/95 backdrop-blur-3xl border border-white/50 rounded-2xl shadow-2xl max-w-lg w-full max-h-[90vh] overflow-y-auto">
              <div className="p-6">
                <h2 className="text-xl font-black text-slate-800 border-b border-slate-100 pb-4 mb-5">
                  Unscheduled Leave (Unpaid Leave)
                </h2>
                <p className="text-xs text-slate-500 mb-6 leading-relaxed">
                  {policy.unscheduled_note} Submit a request for record-keeping.
                </p>

                <form onSubmit={handleUnscheduledSubmit} className="space-y-4">
                  <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                      <label className={modalLabelClass}>
                        From date <span className="text-red-500">*</span>
                      </label>
                      <input
                        type="date"
                        required
                        value={uplStartDate}
                        onChange={(e) => {
                          const v = e.target.value;
                          setUplStartDate(v);
                          if (uplDuration === 'half' || !uplEndDate || uplEndDate < v) {
                            setUplEndDate(v);
                          }
                        }}
                        className={modalInputClass}
                      />
                    </div>
                    <div>
                      <label className={modalLabelClass}>
                        To date <span className="text-red-500">*</span>
                      </label>
                      <input
                        type="date"
                        required
                        min={uplStartDate}
                        value={uplEndDate}
                        onChange={(e) => setUplEndDate(e.target.value)}
                        className={modalInputClass}
                      />
                    </div>
                  </div>

                  <div>
                    <label className={modalLabelClass}>Leave duration</label>
                    <select
                      value={uplDuration}
                      onChange={(e) => {
                        const d = e.target.value as 'full' | 'half';
                        setUplDuration(d);
                        if (d === 'half' && uplStartDate) setUplEndDate(uplStartDate);
                      }}
                      className={modalInputClass}
                    >
                      <option value="full">Full day leave</option>
                      <option value="half">Apply as half day leave</option>
                    </select>
                  </div>

                  {uplDuration === 'half' && (
                    <div className="rounded-2xl border border-slate-100 px-4 py-3 bg-slate-50/70">
                      <label className={modalLabelClass}>Half day session</label>
                      <div className="flex flex-wrap gap-4 text-xs font-semibold text-slate-700">
                        <label className="inline-flex items-center gap-2">
                          <input
                            type="radio"
                            name="upl_half_day_session"
                            value="first"
                            checked={uplHalfDaySession === 'first'}
                            onChange={() => setUplHalfDaySession('first')}
                          />
                          First half of the day
                        </label>
                        <label className="inline-flex items-center gap-2">
                          <input
                            type="radio"
                            name="upl_half_day_session"
                            value="last"
                            checked={uplHalfDaySession === 'last'}
                            onChange={() => setUplHalfDaySession('last')}
                          />
                          Last half of the day
                        </label>
                      </div>
                    </div>
                  )}

                  <div>
                    <label className={modalLabelClass}>
                      Request leave from <span className="text-red-500">*</span>
                    </label>
                    <select
                      required={superAdminOptions.length > 0}
                      value={uplRequestLeaveFromId}
                      onChange={(e) => setUplRequestLeaveFromId(e.target.value)}
                      className={modalInputClass}
                    >
                      <option value="">- Select Super Admin -</option>
                      {superAdminOptions.map((sa) => (
                        <option key={sa.id} value={sa.id}>
                          {sa.name}
                        </option>
                      ))}
                    </select>
                  </div>

                  <div>
                    <label className={modalLabelClass}>Handover duties</label>
                    <select
                      value={uplHandoverUserId}
                      onChange={(e) => setUplHandoverUserId(e.target.value)}
                      className={modalInputClass}
                    >
                      <option value="">- Select Staff Member -</option>
                      {staffHandoverOptions.map((st) => (
                        <option key={st.id} value={st.id}>
                          {st.name}
                        </option>
                      ))}
                    </select>
                  </div>

                  <div>
                    <label className={modalLabelClass}>Reason</label>
                    <textarea
                      rows={2}
                      value={uplReason}
                      onChange={(e) => setUplReason(e.target.value)}
                      placeholder="Reason for unscheduled leave"
                      className={`${modalInputClass} resize-none`}
                    />
                  </div>

                  <div className="flex flex-wrap gap-3 mt-7 pt-5 border-slate-100 border-t">
                    <button
                      type="submit"
                      className="px-6 py-3 font-black text-[0.65rem] uppercase tracking-widest rounded-xl transition bg-blue-600 hover:bg-blue-700 text-white shadow-lg shadow-blue-500/20"
                    >
                      Apply for Unscheduled Leave (Unpaid Leave)
                    </button>
                    <button
                      type="button"
                      onClick={() => setUnscheduledModalOpen(false)}
                      className="px-6 py-3 font-black text-[0.65rem] uppercase tracking-widest rounded-xl transition bg-slate-100 hover:bg-slate-200 text-slate-600 border border-slate-200"
                    >
                      Cancel
                    </button>
                  </div>
                </form>
              </div>
            </div>
          </div>
        </div>
      )}

      {/* View Leave Policies Modal */}
      {policyModalOpen && (
        <div className="fixed inset-0 z-50 overflow-y-auto">
          <div className="flex min-h-full items-center justify-center p-4">
            <div
              className="fixed inset-0 bg-black/60"
              onClick={() => setPolicyModalOpen(false)}
            />
            <div className="relative bg-white border border-slate-200 rounded-2xl shadow-2xl max-w-2xl w-full max-h-[90vh] overflow-y-auto p-6">
              <div className="flex items-start justify-between border-b border-slate-100 pb-4 mb-5">
                <div>
                  <h2 className="text-xl font-black text-slate-800">
                    {policy.policy_heading}
                  </h2>
                  <p className="text-xs text-slate-500 mt-1">
                    {policy.policy_description}
                  </p>
                </div>
                <button
                  type="button"
                  onClick={() => setPolicyModalOpen(false)}
                  className="p-2 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100"
                >
                  <X className="w-4 h-4" />
                </button>
              </div>

              <div className="space-y-4 text-sm text-slate-700">
                <div className="p-4 rounded-xl bg-blue-50/60 border border-blue-100">
                  <p className="text-xs font-black uppercase tracking-wider text-blue-700 mb-1">
                    Earned Leave (EL) – {annualDisplay} Days / Year
                  </p>
                  <p className="text-xs text-slate-600 leading-relaxed">
                    {policy.entitlement_note} Minimum {earnedNoticeDays} days advance notice
                    required.
                  </p>
                  <p className="text-xs text-slate-600 leading-relaxed mt-1">
                    {policy.carryforward_note}
                  </p>
                </div>

                <div className="p-4 rounded-xl bg-emerald-50/60 border border-emerald-100">
                  <p className="text-xs font-black uppercase tracking-wider text-emerald-700 mb-1">
                    Sick / Casual Leave (SL/CL) – {sickDisplay} Days / Year
                  </p>
                  <p className="text-xs text-slate-600 leading-relaxed">
                    Requirement: {policy.sick_leave_requirement}; {policy.unpaid_leave_text}. Sick
                    Leave for today can be applied before 9:00 AM only, and a medical certificate
                    is mandatory when Sick Leave exceeds 2 days.
                  </p>
                </div>

                <div className="p-4 rounded-xl bg-amber-50/60 border border-amber-100">
                  <p className="text-xs font-black uppercase tracking-wider text-amber-700 mb-1">
                    Restricted Holidays (RH) – {rhDisplay} Days / Year
                  </p>
                  <p className="text-xs text-slate-600 leading-relaxed">
                    {policy.restricted_holidays_note} Applied 1 day at a time on non-declared
                    holidays.
                  </p>
                </div>

                <div className="p-4 rounded-xl bg-slate-50 border border-slate-200">
                  <p className="text-xs font-black uppercase tracking-wider text-slate-700 mb-1">
                    Unscheduled Leave (UPL) &amp; Complimentary Leave (CMPL)
                  </p>
                  <p className="text-xs text-slate-600 leading-relaxed">
                    {policy.unscheduled_note} Complimentary Leave (CMPL) is allocated by IT
                    Support and expires 1 month from allocation.
                  </p>
                </div>
              </div>

              <div className="flex justify-end gap-3 mt-6 pt-4 border-t border-slate-100">
                <button
                  type="button"
                  onClick={() => window.print()}
                  className="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold flex items-center gap-1.5"
                >
                  <Printer className="w-3.5 h-3.5" />
                  Print Policy
                </button>
                <button
                  type="button"
                  onClick={() => setPolicyModalOpen(false)}
                  className="px-5 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold"
                >
                  Close
                </button>
              </div>
            </div>
          </div>
        </div>
      )}
    </div>
  );
};
