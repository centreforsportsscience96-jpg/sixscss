import React, { useEffect, useMemo, useState } from 'react';
import {
  ArrowLeft,
  Calendar,
  Download,
  LockOpen,
  Search,
  Upload,
  UserCheck,
  Users,
} from 'lucide-react';
import { useAuth } from '../context/AuthContext';
import { apiGetTableResult } from '../lib/db';
import { loadDayAttendanceMap } from '../lib/attendanceService';
import {
  fetchAllAttendanceSettingsFromDb,
  loadAccessDeadlines,
  loadAttendanceGrants,
  loadInternDailyStatusMap,
  loadLunchLockClears,
  loadSuperAdminAsStaff,
  saveAttendanceGrants,
  saveInternDailyStatusMap,
  saveLunchLockClears,
  saveSuperAdminAsStaff,
} from '../lib/attendanceRegistryService';
import { isSupabaseConfigured, supabase } from '../lib/supabase';

export function formatLogIntervalTime(value?: string | null): string {
  if (!value) return '--:--';
  const trimmed = String(value).trim();
  if (!trimmed || trimmed === '--:--') return '--:--';

  if (/^\d{1,2}:\d{2}(:\d{2})?(\s?[AP]M)?$/i.test(trimmed)) {
    const m = trimmed.match(/^(\d{1,2}):(\d{2})(?::\d{2})?\s*([AP]M)?$/i);
    if (m) {
      let h = Number(m[1]);
      const min = m[2];
      const mer = m[3]?.toUpperCase();
      if (mer) {
        return `${h}:${min} ${mer}`;
      }
      const suffix = h >= 12 ? 'PM' : 'AM';
      h = h % 12 === 0 ? 12 : h % 12;
      return `${h}:${min} ${suffix}`;
    }
    return trimmed;
  }

  const parsed = new Date(trimmed);
  if (!Number.isNaN(parsed.getTime())) {
    return parsed.toLocaleTimeString('en-US', {
      hour: 'numeric',
      minute: '2-digit',
      hour12: true,
    });
  }

  return trimmed;
}

interface StaffPresenceRow {
  user_id: number | string;
  staff_name: string;
  role: string;
  status: 'Present' | 'Absent' | 'On Leave';
  start_ts: string | null;
  end_ts: string | null;
  working_days: number;
  is_afternoon_shift: boolean;
  has_lunch_lock: boolean;
}

interface StaffAttendanceHubProps {
  onBack?: () => void;
  isITSupport: boolean;
}

export const StaffAttendanceHub: React.FC<StaffAttendanceHubProps> = ({
  onBack,
  isITSupport,
}) => {
  const { usersList } = useAuth();
  const [cycleDate, setCycleDate] = useState(new Date().toISOString().slice(0, 10));
  const [statusFilter, setStatusFilter] = useState<'all' | 'present' | 'absent'>('all');
  const [superAdminEnabled, setSuperAdminEnabled] = useState(() => loadSuperAdminAsStaff());
  const [grants, setGrants] = useState(() => loadAttendanceGrants());
  const [clearedLocks, setClearedLocks] = useState(() => loadLunchLockClears());
  const [dbRecords, setDbRecords] = useState<any[]>([]);
  const [dayMap, setDayMap] = useState<Map<number, any>>(new Map());
  const [toast, setToast] = useState<string | null>(null);

  useEffect(() => {
    let active = true;
    apiGetTableResult<any>('staff_attendance')
      .then((res) => {
        if (active && res.success) setDbRecords(res.data);
      })
      .catch(() => {});

    fetchAllAttendanceSettingsFromDb()
      .then((settings) => {
        if (!active || !settings) return;
        if (settings.superAdminAsStaff !== undefined) setSuperAdminEnabled(settings.superAdminAsStaff);
        if (settings.accessGrants) setGrants(settings.accessGrants);
        if (settings.lunchLockClears) setClearedLocks(settings.lunchLockClears);
      })
      .catch(() => {});

    loadDayAttendanceMap(cycleDate)
      .then((m) => {
        if (active) setDayMap(m);
      })
      .catch(() => {});

    return () => {
      active = false;
    };
  }, [cycleDate]);

  const deadlines = useMemo(() => loadAccessDeadlines(), []);

  const staffRows: StaffPresenceRow[] = useMemo(() => {
    const excluded = new Set([
      'intern',
      'interns',
      'athlete',
      'athletes',
      'visitor',
      'visitors',
      'coach',
      'coaches',
    ]);

    const eligibleUsers = usersList.filter((u) => {
      const r = (u.role || '').trim().toLowerCase();
      if (excluded.has(r)) return false;
      if (!superAdminEnabled && r === 'super admin') return false;
      return true;
    });

    return eligibleUsers.map((u) => {
      const numericUserId = Number(u.id);
      const dayState = Number.isFinite(numericUserId) && numericUserId > 0 ? dayMap.get(numericUserId) : undefined;
      const uNameLower = (u.full_name || '').trim().toLowerCase();
      const dbMatch = dbRecords.find(
        (rec) =>
          (String(rec.user_id || '') === String(u.id) ||
            (Number(rec.staff_id) > 0 && Number(rec.staff_id) === numericUserId) ||
            (uNameLower && (rec.staff_name || '').trim().toLowerCase() === uNameLower)) &&
          (!rec.attendance_date || rec.attendance_date === cycleDate) &&
          (!rec.date || rec.date === cycleDate)
      );

      let status: StaffPresenceRow['status'] = 'Absent';
      let startTs: string | null = null;
      let endTs: string | null = null;
      let hasLunchLock = false;

      if (dayState && dayState.status !== 'not_marked') {
        status = dayState.status === 'on_leave' ? 'On Leave' : 'Present';
        startTs = dayState.clock_in || null;
        endTs = dayState.clock_out || null;
        hasLunchLock = dayState.status === 'out_of_office';
      } else if (dbMatch) {
        const dbStatusLower = String(dbMatch.status || '').trim().toLowerCase();
        status =
          dbStatusLower === 'on leave'
            ? 'On Leave'
            : dbStatusLower === 'absent'
            ? 'Absent'
            : 'Present';
        const dbLogs = Array.isArray(dbMatch.logs) ? dbMatch.logs : [];
        const endLog = dbLogs.find((l: any) => l?.action === 'end_of_day');
        startTs = dbMatch.start_ts || dbMatch.clock_in || dbLogs[0]?.time || null;
        endTs = dbMatch.end_ts || dbMatch.clock_out || endLog?.time || null;
        if (String(dbMatch.start_type || '').toLowerCase() === 'out_of_office' && !endTs) {
          hasLunchLock = true;
        }
      }

      const workingDays = dbRecords.filter(
        (rec) =>
          (String(rec.user_id || '') === String(u.id) ||
            (Number(rec.staff_id) > 0 && Number(rec.staff_id) === numericUserId) ||
            (uNameLower && (rec.staff_name || '').trim().toLowerCase() === uNameLower)) &&
          ['present', 'completed', 'out of office', 'in_office', 'out_of_office'].includes(
            String(rec.status || '').trim().toLowerCase()
          )
      ).length;

      const grantKey = `${u.id}_${cycleDate}`;
      if (grants[grantKey] && status === 'Absent') {
        status = 'Present';
      }

      const clearKey = `${u.id}_${cycleDate}`;
      if (clearedLocks[clearKey]) {
        hasLunchLock = false;
      }

      return {
        user_id: u.id,
        staff_name: u.full_name || u.username,
        role: u.role,
        status,
        start_ts: startTs,
        end_ts: endTs,
        working_days: workingDays || (status === 'Present' ? 1 : 0),
        is_afternoon_shift: deadlines.afternoon_user_ids.includes(String(u.id)),
        has_lunch_lock: hasLunchLock,
      };
    });
  }, [
    usersList,
    superAdminEnabled,
    dayMap,
    dbRecords,
    cycleDate,
    grants,
    clearedLocks,
    deadlines.afternoon_user_ids,
  ]);

  const filteredRows = useMemo(() => {
    if (statusFilter === 'present') return staffRows.filter((r) => r.status === 'Present');
    if (statusFilter === 'absent') return staffRows.filter((r) => r.status === 'Absent');
    return staffRows;
  }, [staffRows, statusFilter]);

  const handleToggleSuperAdmin = () => {
    const next = !superAdminEnabled;
    setSuperAdminEnabled(next);
    saveSuperAdminAsStaff(next);
    setToast(`Super Admin as Staff is now ${next ? 'ON' : 'OFF'}.`);
  };

  const handleGrantAccess = (userId: number | string) => {
    const key = `${userId}_${cycleDate}`;
    const next = { ...grants, [key]: true };
    setGrants(next);
    saveAttendanceGrants(next);
    setToast('Attendance access granted / restored for selected staff member.');
  };

  const handleClearLunchLock = (userId: number | string) => {
    const key = `${userId}_${cycleDate}`;
    const next = { ...clearedLocks, [key]: true };
    setClearedLocks(next);
    saveLunchLockClears(next);
    setToast('Lunch break lock cleared.');
  };

  const handleDownloadCsv = () => {
    const headers = ['UID', 'Staff Identity', 'Role', 'Status', 'In', 'Out', 'Working Days'];
    const rows = filteredRows.map((r) => [
      r.user_id,
      r.staff_name,
      r.role,
      r.status,
      formatLogIntervalTime(r.start_ts),
      formatLogIntervalTime(r.end_ts),
      r.working_days,
    ]);
    const csv = [headers.join(','), ...rows.map((r) => r.map((v) => `"${v}"`).join(','))].join('\n');
    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `staff_attendance_${cycleDate}.csv`;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
  };

  return (
    <div className="space-y-6 animate-in fade-in duration-300">
      <div className="flex flex-wrap items-center justify-between gap-4">
        <div>
          <h2 className="text-2xl font-black text-[#0a192f] tracking-tight">Staff Attendance Hub</h2>
          <p className="text-xs font-bold text-slate-400 mt-0.5">
            Cross-departmental presence monitoring for specialists and administrative teams.
          </p>
        </div>

        {onBack && (
          <button
            type="button"
            onClick={onBack}
            className="inline-flex items-center gap-2 px-4 py-2.5 bg-white hover:bg-slate-50 text-slate-600 border border-slate-200 rounded-xl font-bold text-xs shadow-sm transition-all"
          >
            <ArrowLeft size={14} />
            Back to Attendance Control
          </button>
        )}
      </div>

      {toast && (
        <div className="p-3.5 bg-emerald-50 border border-emerald-200 text-emerald-700 rounded-xl text-xs font-bold flex items-center justify-between">
          <span>{toast}</span>
          <button type="button" onClick={() => setToast(null)} className="text-emerald-900">
            ×
          </button>
        </div>
      )}

      {/* Control Strip matching legacy-php/it_staff_attendance.php */}
      <div className="bg-white/80 backdrop-blur-xl border border-slate-200/80 p-4 rounded-2xl shadow-sm inline-flex flex-wrap items-center gap-5">
        <div className="flex items-center gap-2.5">
          <label className="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">
            Cycle Date
          </label>
          <input
            type="date"
            value={cycleDate}
            onChange={(e) => setCycleDate(e.target.value)}
            className="bg-transparent border-none text-sm font-bold text-[#0a192f] focus:ring-0 cursor-pointer"
          />
        </div>

        <div className="hidden md:block h-6 w-px bg-slate-200" />

        <div className="flex items-center gap-2.5">
          <label className="text-[10px] font-black text-slate-400 uppercase tracking-widest">
            Status Filter
          </label>
          <select
            value={statusFilter}
            onChange={(e) => setStatusFilter(e.target.value as 'all' | 'present' | 'absent')}
            className="bg-transparent border-none text-sm font-bold text-[#0a192f] focus:ring-0 cursor-pointer outline-none"
          >
            <option value="all">All Staff</option>
            <option value="present">Present Only</option>
            <option value="absent">Absent Only</option>
          </select>
        </div>

        <div className="hidden md:block h-6 w-px bg-slate-200" />

        <button
          type="button"
          onClick={handleDownloadCsv}
          className="px-4 py-2 bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200 rounded-xl text-[10px] font-black uppercase tracking-widest transition-all flex items-center gap-2"
        >
          <Download size={13} />
          Download Report
        </button>

        {isITSupport && (
          <>
            <div className="hidden md:block h-6 w-px bg-slate-200" />
            <button
              type="button"
              onClick={handleToggleSuperAdmin}
              className={`px-4 py-2 border rounded-xl text-[10px] font-black uppercase tracking-widest transition-all flex items-center gap-2 ${
                superAdminEnabled
                  ? 'bg-purple-50 hover:bg-purple-100 text-purple-700 border-purple-200'
                  : 'bg-slate-100 hover:bg-slate-200 text-slate-600 border-slate-300'
              }`}
            >
              <span
                className={`w-2 h-2 rounded-full ${
                  superAdminEnabled ? 'bg-purple-600' : 'bg-slate-400'
                }`}
              />
              Super Admin as Staff: {superAdminEnabled ? 'ON' : 'OFF'}
            </button>
          </>
        )}
      </div>

      {/* Presence Manifest Table */}
      <div className="bg-white/90 border border-slate-200/80 rounded-3xl shadow-sm overflow-hidden">
        <div className="p-6 border-b border-slate-100 flex items-center justify-between">
          <div>
            <h3 className="text-lg font-black text-[#0a192f]">Presence Manifest</h3>
            <p className="text-slate-400 text-[10px] font-black uppercase tracking-widest mt-1">
              Diagnostic Log • {cycleDate} ({filteredRows.length} staff)
            </p>
          </div>
        </div>

        <div className="overflow-x-auto">
          <table className="w-full text-left">
            <thead>
              <tr className="bg-slate-50/70 border-b border-slate-100 text-[10px] font-black text-slate-400 uppercase tracking-widest">
                <th className="p-4">Staff Identity</th>
                <th className="p-4 text-center">Authorization</th>
                <th className="p-4 text-center">Current Status</th>
                <th className="p-4 text-center">Log Intervals</th>
                <th className="p-4 text-center">Working Days</th>
                {isITSupport && <th className="p-4 text-center">Attendance Access</th>}
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {filteredRows.length === 0 ? (
                <tr>
                  <td colSpan={isITSupport ? 6 : 5} className="p-16 text-center text-sm font-bold text-slate-400">
                    No staff data records found for this cycle.
                  </td>
                </tr>
              ) : (
                filteredRows.map((row) => {
                  const statusStyle =
                    row.status === 'Present'
                      ? 'bg-emerald-50 text-emerald-600 border-emerald-100 font-black'
                      : row.status === 'Absent'
                      ? 'bg-red-50 text-red-600 border-red-100 font-black'
                      : 'bg-amber-50 text-amber-700 border-amber-100 font-black';

                  const granted = Boolean(grants[`${row.user_id}_${cycleDate}`]);

                  return (
                    <tr key={String(row.user_id)} className="hover:bg-slate-50/50 transition-colors">
                      <td className="p-4">
                        <div className="flex items-center gap-3">
                          <div className="w-10 h-10 bg-slate-100 rounded-xl flex items-center justify-center text-slate-500 font-bold text-xs uppercase">
                            {row.staff_name.slice(0, 1)}
                          </div>
                          <div>
                            <p className="text-sm font-bold text-[#0a192f] uppercase tracking-tight">
                              {row.staff_name}
                            </p>
                            <div className="flex flex-wrap items-center gap-2 mt-0.5">
                              <span className="text-[10px] text-slate-400 font-bold uppercase tracking-widest">
                                UID: #{String(row.user_id).padStart(3, '0')}
                              </span>
                              {(row.role === 'Specialist' || row.role === 'Centre Head') && (
                                <span
                                  className={`px-1.5 py-0.5 rounded text-[8px] font-bold uppercase tracking-wider border ${
                                    row.is_afternoon_shift
                                      ? 'bg-amber-50 text-amber-600 border-amber-200/50'
                                      : 'bg-sky-50 text-sky-600 border-sky-200/50'
                                  }`}
                                >
                                  {row.is_afternoon_shift ? 'Afternoon Shift' : 'Morning Shift'}
                                </span>
                              )}
                            </div>
                          </div>
                        </div>
                      </td>

                      <td className="p-4 text-center">
                        <span className="px-3 py-1 bg-slate-100 text-slate-500 rounded-lg text-[9px] font-black uppercase tracking-widest border border-slate-200">
                          {row.role}
                        </span>
                      </td>

                      <td className="p-4 text-center">
                        <div className="flex flex-col items-center gap-1.5">
                          <span
                            className={`px-3 py-1 rounded-lg text-[9px] font-black uppercase tracking-widest border ${statusStyle}`}
                          >
                            {row.status.toUpperCase()}
                          </span>
                          {isITSupport && row.has_lunch_lock && (
                            <button
                              type="button"
                              onClick={() => handleClearLunchLock(row.user_id)}
                              className="px-2.5 py-1 bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 rounded-lg text-[9px] font-black uppercase tracking-widest"
                            >
                              Clear Lock
                            </button>
                          )}
                        </div>
                      </td>

                      <td className="p-4 text-center whitespace-nowrap">
                        <div className="text-[10px] font-black text-[#0a192f] tracking-wider uppercase inline-flex items-center justify-center gap-2 whitespace-nowrap">
                          <span className="text-slate-400">IN</span>
                          <span>{formatLogIntervalTime(row.start_ts)}</span>
                          <span className="text-slate-200">|</span>
                          <span className="text-slate-400">OUT</span>
                          <span>{formatLogIntervalTime(row.end_ts)}</span>
                        </div>
                      </td>

                      <td className="p-4 text-center">
                        <span className="inline-flex items-center px-3 py-1 bg-slate-50 text-slate-600 border border-slate-200 rounded-lg text-[10px] font-black uppercase tracking-widest">
                          {row.working_days} days
                        </span>
                      </td>

                      {isITSupport && (
                        <td className="p-4 text-center">
                          {granted ? (
                            <span className="inline-flex items-center gap-1 px-3 py-1 bg-emerald-50 text-emerald-700 border border-emerald-200 rounded-lg text-[10px] font-black uppercase tracking-wider">
                              Access Granted
                            </span>
                          ) : (
                            <button
                              type="button"
                              onClick={() => handleGrantAccess(row.user_id)}
                              className="inline-flex items-center gap-1 px-3 py-1.5 bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200 rounded-lg text-[10px] font-black uppercase tracking-wider transition"
                            >
                              <LockOpen size={12} />
                              Grant Access
                            </button>
                          )}
                        </td>
                      )}
                    </tr>
                  );
                })
              )}
            </tbody>
          </table>
        </div>
      </div>
    </div>
  );
};

interface InternAttendanceHubProps {
  onBack: () => void;
}

export const InternAttendanceHub: React.FC<InternAttendanceHubProps> = ({ onBack }) => {
  const [cycleDate, setCycleDate] = useState(new Date().toISOString().slice(0, 10));
  const [monthFilter, setMonthFilter] = useState(new Date().toISOString().slice(0, 7));
  const [searchTerm, setSearchTerm] = useState('');
  const [interns, setInterns] = useState<any[]>([]);
  const [statusMap, setStatusMap] = useState<Record<string, string>>(() =>
    loadInternDailyStatusMap()
  );

  useEffect(() => {
    let active = true;
    const loadInterns = async () => {
      if (!isSupabaseConfigured) return;
      try {
        const { data } = await supabase
          .from('registrations')
          .select('*')
          .ilike('category', '%intern%')
          .order('reg_date', { ascending: false });
        if (active && data) setInterns(data);
      } catch (err) {
        console.warn('Could not load interns registry:', err);
      }
    };
    void loadInterns();
    return () => {
      active = false;
    };
  }, []);

  const filteredInterns = useMemo(() => {
    const q = searchTerm.trim().toLowerCase();
    return interns.filter((row) => {
      const regMonth = String(row.reg_date || row.created_at || '').slice(0, 7);
      if (monthFilter && regMonth && regMonth !== monthFilter) return false;
      if (!q) return true;
      return (
        String(row.full_name || '').toLowerCase().includes(q) ||
        String(row.batch_code || '').toLowerCase().includes(q) ||
        String(row.batch_number || '').includes(q)
      );
    });
  }, [interns, monthFilter, searchTerm]);

  const handleStatusChange = (rid: number | string, status: string) => {
    const key = `${rid}_${cycleDate}`;
    const next = { ...statusMap, [key]: status };
    setStatusMap(next);
    saveInternDailyStatusMap(next);
  };

  return (
    <div className="space-y-6 animate-in fade-in duration-300">
      <div className="flex flex-wrap items-center justify-between gap-4">
        <div>
          <h2 className="text-2xl font-black text-[#0a192f] tracking-tight">Internship Registry</h2>
          <p className="text-xs font-bold text-slate-400 mt-0.5">
            Managed tracking for academic and clinical intern cohorts.
          </p>
        </div>

        <button
          type="button"
          onClick={onBack}
          className="inline-flex items-center gap-2 px-4 py-2.5 bg-white hover:bg-slate-50 text-slate-600 border border-slate-200 rounded-xl font-bold text-xs shadow-sm transition-all"
        >
          <ArrowLeft size={14} />
          Back to Attendance Control
        </button>
      </div>

      {/* Filters matching legacy-php/it_interns_attendance.php */}
      <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div className="bg-white border border-slate-200 p-4 rounded-2xl shadow-sm flex items-center gap-3">
          <label className="text-[10px] font-black text-slate-400 uppercase tracking-widest">
            Cycle Date
          </label>
          <input
            type="date"
            value={cycleDate}
            onChange={(e) => setCycleDate(e.target.value)}
            className="flex-1 bg-transparent text-sm font-bold text-[#0a192f] outline-none"
          />
        </div>

        <div className="bg-white border border-slate-200 p-4 rounded-2xl shadow-sm flex items-center gap-3">
          <label className="text-[10px] font-black text-slate-400 uppercase tracking-widest whitespace-nowrap">
            Reg. Month
          </label>
          <input
            type="month"
            value={monthFilter}
            onChange={(e) => setMonthFilter(e.target.value)}
            className="flex-1 bg-transparent text-sm font-bold text-[#0a192f] outline-none"
          />
        </div>

        <div className="bg-white border border-slate-200 p-4 rounded-2xl shadow-sm flex items-center gap-3">
          <Search size={16} className="text-slate-400" />
          <input
            type="text"
            value={searchTerm}
            onChange={(e) => setSearchTerm(e.target.value)}
            placeholder="Filter by Name, ID, or Cluster..."
            className="flex-1 bg-transparent text-sm font-bold text-[#0a192f] placeholder:text-slate-300 outline-none"
          />
        </div>
      </div>

      <div className="bg-white border border-slate-200 rounded-3xl shadow-sm overflow-hidden">
        <div className="p-6 border-b border-slate-100 flex items-center justify-between">
          <div>
            <h3 className="text-lg font-black text-[#0a192f]">Current Enrollment</h3>
            <p className="text-slate-400 text-[10px] font-black uppercase tracking-widest mt-1">
              Registry Log • {filteredInterns.length} Active Entities
            </p>
          </div>
        </div>

        <div className="overflow-x-auto">
          <table className="w-full text-left">
            <thead>
              <tr className="bg-slate-50/70 border-b border-slate-100 text-[10px] font-black text-slate-400 uppercase tracking-widest">
                <th className="p-4 w-14 text-center">Sl.No</th>
                <th className="p-4">Registration Date</th>
                <th className="p-4">Intern Manifest</th>
                <th className="p-4 text-center">Batch Mapping</th>
                <th className="p-4 text-center">Daily Status</th>
                <th className="p-4 text-center">Credit Meter</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {filteredInterns.length === 0 ? (
                <tr>
                  <td colSpan={6} className="p-16 text-center text-sm font-bold text-slate-400">
                    No intern data records found.
                  </td>
                </tr>
              ) : (
                filteredInterns.map((intern, idx) => {
                  const key = `${intern.id}_${cycleDate}`;
                  const todayStatus = statusMap[key] || 'absent';
                  return (
                    <tr key={String(intern.id)} className="hover:bg-slate-50/50 transition-colors">
                      <td className="p-4 text-center text-sm font-bold text-slate-500">{idx + 1}</td>
                      <td className="p-4 text-sm font-semibold text-slate-700">
                        {String(intern.reg_date || intern.created_at || '—').slice(0, 10)}
                      </td>
                      <td className="p-4">
                        <p className="text-sm font-bold text-[#0a192f] uppercase tracking-tight">
                          {intern.full_name}
                        </p>
                        <p className="text-[10px] text-slate-400 font-bold uppercase tracking-widest">
                          {intern.batch_code || 'GENERAL'}
                        </p>
                      </td>
                      <td className="p-4 text-center">
                        <span className="text-[10px] font-black text-blue-600 bg-blue-50 border border-blue-100 px-3 py-1 rounded-lg uppercase tracking-widest">
                          CLUSTER #{Number(intern.batch_number || 0)}
                        </span>
                      </td>
                      <td className="p-4 text-center">
                        <select
                          value={todayStatus}
                          onChange={(e) => handleStatusChange(intern.id, e.target.value)}
                          className="px-3 py-1.5 rounded-xl text-[10px] font-black uppercase tracking-widest border border-slate-200 bg-white text-[#0a192f] cursor-pointer"
                        >
                          <option value="absent">Absent</option>
                          <option value="present">Present</option>
                          <option value="on_leave">On Leave</option>
                        </select>
                      </td>
                      <td className="p-4 text-center">
                        <span className="text-xs font-black text-emerald-600">
                          {todayStatus === 'present' ? '100%' : '0%'}
                        </span>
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
  );
};
