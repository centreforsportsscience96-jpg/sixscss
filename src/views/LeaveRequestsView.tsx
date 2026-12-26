import React, { useState, useEffect } from 'react';
import { useAuth } from '../context/AuthContext';
import { apiGetTableResult, apiInsertRecord, apiUpdateRecord } from '../lib/db';
import { countLeaveWorkingDays } from '../lib/leaveAccrual';
import { FrontdeskLeaveRequests } from '../components/FrontdeskLeaveRequests';
import {
  CalendarDays,
  Plus,
  CheckCircle2,
  XCircle,
  Clock,
  User,
  Building2,
  Calendar,
  AlertTriangle
} from 'lucide-react';

interface LeaveApplication {
  id: number;
  user_id?: string;
  staff_name: string;
  department: string;
  leave_type: 'Casual' | 'Sick' | 'Earned' | 'Emergency';
  start_date: string;
  end_date: string;
  total_days: number;
  reason: string;
  status: 'Pending' | 'Approved' | 'Rejected';
  substitute_staff?: string;
  branch_name: string;
  applied_at: string;
}

const DEMO_LEAVES: LeaveApplication[] = [];

export const LeaveRequestsView: React.FC = () => {
  const { user, role, activeBranch } = useAuth();
  if (['Admin', 'Admin/Frontdesk', 'Frontdesk', 'Front Desk'].includes(role)) {
    return <FrontdeskLeaveRequests />;
  }
  const [activeTab, setActiveTab] = useState<'pending' | 'apply' | 'history' | 'calendar'>('pending');
  const [leaves, setLeaves] = useState<LeaveApplication[]>([]);

  // Sync leaves mirror to localStorage
  useEffect(() => {
    try {
      localStorage.setItem('sixs_leave_requests', JSON.stringify(leaves));
    } catch (e) {
      console.warn('Error saving leave requests to localStorage:', e);
    }
  }, [leaves]);

  // Load leaves from Supabase leave_requests table on mount (authoritative DB state)
  useEffect(() => {
    let isMounted = true;
    apiGetTableResult<any>('leave_requests', { orderBy: 'id', ascending: false }).then((res) => {
      if (!isMounted) return;
      if (res.success) {
        const formatted: LeaveApplication[] = res.data.map((r: any) => ({
          id: r.id,
          user_id: String(r.user_id || ''),
          staff_name: r.staff_name || 'Staff User',
          department: r.department || r.applicant_role || 'Physiotherapy & Rehabilitation',
          leave_type: r.leave_type || 'Casual',
          start_date: r.start_date,
          end_date: r.end_date,
          total_days: Number(r.no_of_days || 1),
          reason: r.reason || '',
          status: (r.status ? (r.status.charAt(0).toUpperCase() + r.status.slice(1).toLowerCase()) : 'Pending') as LeaveApplication['status'],
          substitute_staff: r.substitute_staff || r.handover_name || 'None',
          branch_name: r.branch_name || activeBranch?.name || 'Bengaluru - Main High Performance Centre',
          applied_at: r.created_at ? new Date(r.created_at).toISOString().replace('T', ' ').substring(0, 16) : new Date().toISOString().substring(0, 16)
        }));
        setLeaves(formatted);
      } else {
        try {
          const saved = localStorage.getItem('sixs_leave_requests');
          if (saved) setLeaves(JSON.parse(saved));
        } catch {
          // Ignore offline cache errors
        }
      }
    }).catch(err => console.warn('Could not fetch leave requests from DB:', err));
    return () => { isMounted = false; };
  }, [activeBranch?.name]);

  // Application form state
  const [leaveType, setLeaveType] = useState<LeaveApplication['leave_type']>('Casual');
  const [startDate, setStartDate] = useState('');
  const [endDate, setEndDate] = useState('');
  const [reason, setReason] = useState('');
  const [substitute, setSubstitute] = useState('');
  const [isSuccess, setIsSuccess] = useState(false);

  // IT Support applies in My Attendance, which checks the balance and counts the days
  const canApplyHere = role !== 'IT Support';
  const [actionError, setActionError] = useState<string | null>(null);
  const [busyId, setBusyId] = useState<number | null>(null);
  const canApprove = ['Centre Head', 'Director', 'Super Admin'].includes(role);

  const handleApply = async (e: React.FormEvent) => {
    e.preventDefault();
    const staffName = user?.full_name || user?.name || 'Staff User';
    const days = countLeaveWorkingDays(startDate, endDate);
    setActionError(null);
    if (days <= 0) {
      setActionError('Choose a valid date range with at least one working day (Sundays are not counted as leave).');
      return;
    }
    const deptName = role === 'Specialist' ? 'Physiotherapy' : 'Administration';
    const branchName = activeBranch?.name || 'Bengaluru - Main High Performance Centre';
    // The database fills in the staff number of the signed-in person
    const staffIdNum = Number(user?.id) > 0 ? Number(user?.id) : null;

    const dbRes = await apiInsertRecord<any>('leave_requests', {
      user_id: String(user?.id || ''),
      staff_id: staffIdNum,
      staff_name: staffName,
      applicant_role: role,
      department: deptName,
      start_date: startDate,
      end_date: endDate,
      leave_type: leaveType,
      no_of_days: days,
      handover_name: substitute,
      substitute_staff: substitute,
      branch_name: branchName,
      reason,
      status: 'Pending'
    });

    if (!dbRes.success) {
      setActionError(`The application was not saved: ${dbRes.error || 'please try again'}`);
      return;
    }

    const created: LeaveApplication = {
      user_id: String(user?.id || ''),
      id: dbRes.data?.id ?? Date.now(),
      staff_name: staffName,
      department: deptName,
      leave_type: leaveType,
      start_date: startDate,
      end_date: endDate,
      total_days: days,
      reason,
      status: 'Pending',
      substitute_staff: substitute,
      branch_name: branchName,
      applied_at: new Date().toISOString().replace('T', ' ').substring(0, 16),
    };
    setLeaves([created, ...leaves]);
    setIsSuccess(true);
    setReason('');
    setStartDate('');
    setEndDate('');
    setSubstitute('');

    setTimeout(() => {
      setIsSuccess(false);
      setActiveTab('pending');
    }, 1200);
  };

  const handleDecision = async (id: number, decision: 'Approved' | 'Rejected') => {
    setActionError(null);
    setBusyId(id);
    const res = await apiUpdateRecord('leave_requests', id, {
      status: decision,
      reviewed_by_name: user?.full_name || user?.name || role,
      updated_at: new Date().toISOString()
    });
    setBusyId(null);
    if (!res.success || res.updatedCount === 0) {
      setActionError(`The request was not ${decision.toLowerCase()}: ${res.error || 'please refresh and try again'}`);
      return;
    }
    setLeaves((prev) => prev.map((l) => (l.id === id ? { ...l, status: decision } : l)));
  };

  const pendingLeaves = leaves.filter((l) => l.status === 'Pending');
  const pastLeaves = leaves.filter((l) => l.status !== 'Pending');

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="bg-white rounded-2xl border border-slate-200/80 p-6 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
          <div className="flex items-center gap-2">
            <span className="p-2 bg-blue-50 text-blue-600 rounded-xl">
              <CalendarDays className="w-5 h-5" />
            </span>
            <div>
              <h1 className="text-xl font-black text-slate-800 tracking-tight">Staff Leave Management & Approvals</h1>
              <p className="text-xs text-slate-500 mt-0.5">
                Specialist leave applications, Centre Head approvals, clinical duty substitutions, and presence records
              </p>
            </div>
          </div>
        </div>

        {canApplyHere ? (
          <button
            onClick={() => setActiveTab('apply')}
            className="px-4 py-2.5 rounded-xl bg-blue-600 text-white text-xs font-bold hover:bg-blue-700 transition flex items-center gap-2 shadow-sm"
          >
            <Plus className="w-4 h-4" />
            Apply for Leave
          </button>
        ) : (
          <p className="text-xs text-slate-500">To apply for your own leave, open My Attendance.</p>
        )}
      </div>

      {actionError && (
        <p role="alert" className="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-semibold text-rose-700">
          {actionError}
        </p>
      )}

      {/* Tabs */}
      <div className="flex border-b border-slate-200 bg-white rounded-t-2xl px-4 pt-3 overflow-x-auto gap-2">
        <button
          onClick={() => setActiveTab('pending')}
          className={`px-4 py-2.5 text-xs font-bold border-b-2 transition flex items-center gap-2 ${
            activeTab === 'pending'
              ? 'border-blue-600 text-blue-600'
              : 'border-transparent text-slate-500 hover:text-slate-800'
          }`}
        >
          <Clock className="w-4 h-4" />
          <span>Pending Approvals ({pendingLeaves.length})</span>
        </button>

        {canApplyHere && <button
          onClick={() => setActiveTab('apply')}
          className={`px-4 py-2.5 text-xs font-bold border-b-2 transition flex items-center gap-2 ${
            activeTab === 'apply'
              ? 'border-blue-600 text-blue-600'
              : 'border-transparent text-slate-500 hover:text-slate-800'
          }`}
        >
          <Plus className="w-4 h-4" />
          <span>Apply for Leave</span>
        </button>}

        <button
          onClick={() => setActiveTab('history')}
          className={`px-4 py-2.5 text-xs font-bold border-b-2 transition flex items-center gap-2 ${
            activeTab === 'history'
              ? 'border-blue-600 text-blue-600'
              : 'border-transparent text-slate-500 hover:text-slate-800'
          }`}
        >
          <CheckCircle2 className="w-4 h-4" />
          <span>Past Decisions History</span>
        </button>

        <button
          onClick={() => setActiveTab('calendar')}
          className={`px-4 py-2.5 text-xs font-bold border-b-2 transition flex items-center gap-2 ${
            activeTab === 'calendar'
              ? 'border-blue-600 text-blue-600'
              : 'border-transparent text-slate-500 hover:text-slate-800'
          }`}
        >
          <Calendar className="w-4 h-4" />
          <span>Department Leave Calendar</span>
        </button>
      </div>

      {/* Tab 1: Pending */}
      {activeTab === 'pending' && (
        <div className="bg-white rounded-b-2xl border border-t-0 border-slate-200/80 shadow-xs p-6 space-y-4">
          <h3 className="text-sm font-bold text-slate-800">Pending Specialist Leave Requests Awaiting Authorization</h3>
          {pendingLeaves.length === 0 ? (
            <p className="text-xs text-slate-400 py-6 text-center">No pending leave requests at this time.</p>
          ) : (
            <div className="space-y-3">
              {pendingLeaves.map((l) => (
                <div
                  key={l.id}
                  className="p-4 rounded-xl border border-slate-200/80 flex flex-col md:flex-row md:items-center justify-between gap-4 hover:bg-slate-50 transition"
                >
                  <div className="space-y-1">
                    <div className="flex items-center gap-2">
                      <h4 className="text-xs font-bold text-slate-800">{l.staff_name}</h4>
                      <span className="text-3xs font-semibold px-2 py-0.5 rounded-full bg-slate-100 text-slate-600">
                        {l.department}
                      </span>
                      <span className="text-3xs font-black uppercase px-2 py-0.5 rounded-full bg-amber-100 text-amber-800">
                        {l.leave_type} Leave ({l.total_days} day{l.total_days > 1 ? 's' : ''})
                      </span>
                    </div>
                    <p className="text-2xs text-slate-600">
                      Duration: <b>{l.start_date}</b> to <b>{l.end_date}</b> · Substitute: <b>{l.substitute_staff || 'None designated'}</b>
                    </p>
                    <p className="text-2xs text-slate-500 italic">"{l.reason}"</p>
                  </div>

                  {canApprove && l.user_id === String(user?.id || '') && (
                    <p className="text-xs text-slate-500 shrink-0">Your own request: someone else must review it.</p>
                  )}
                  {canApprove && l.user_id !== String(user?.id || '') && (
                    <div className="flex items-center gap-2 shrink-0">
                      <button
                        disabled={busyId !== null}
                        onClick={() => void handleDecision(l.id, 'Approved')}
                        className="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold flex items-center gap-1.5 transition"
                      >
                        <CheckCircle2 className="w-4 h-4" />
                        Approve
                      </button>
                      <button
                        disabled={busyId !== null}
                        onClick={() => void handleDecision(l.id, 'Rejected')}
                        className="px-3 py-1.5 border border-red-200 text-red-600 hover:bg-red-50 rounded-xl text-xs font-bold flex items-center gap-1.5 transition"
                      >
                        <XCircle className="w-4 h-4" />
                        Reject
                      </button>
                    </div>
                  )}
                </div>
              ))}
            </div>
          )}
        </div>
      )}

      {/* Tab 2: Apply */}
      {canApplyHere && activeTab === 'apply' && (
        <div className="bg-white rounded-b-2xl border border-t-0 border-slate-200/80 shadow-xs p-6 max-w-xl">
          <form onSubmit={handleApply} className="space-y-4">
            {isSuccess && (
              <div className="p-3 bg-emerald-50 border border-emerald-200 rounded-xl text-emerald-800 text-xs font-bold flex items-center gap-2">
                <CheckCircle2 className="w-4 h-4 text-emerald-600" />
                Leave application submitted to Centre Head!
              </div>
            )}

            <div>
              <label className="text-3xs uppercase font-bold text-slate-500">Leave Type</label>
              <select
                value={leaveType}
                onChange={(e) => setLeaveType(e.target.value as any)}
                className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold mt-1 bg-white"
              >
                <option value="Casual">Casual Leave (CL)</option>
                <option value="Sick">Sick / Medical Leave (SL)</option>
                <option value="Earned">Earned / Annual Leave (EL)</option>
                <option value="Emergency">Emergency Compassionate Leave</option>
              </select>
            </div>

            <div className="grid grid-cols-2 gap-3">
              <div>
                <label className="text-3xs uppercase font-bold text-slate-500">From Date</label>
                <input
                  type="date"
                  required
                  value={startDate}
                  onChange={(e) => setStartDate(e.target.value)}
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold mt-1"
                />
              </div>

              <div>
                <label className="text-3xs uppercase font-bold text-slate-500">To Date</label>
                <input
                  type="date"
                  required
                  value={endDate}
                  onChange={(e) => setEndDate(e.target.value)}
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold mt-1"
                />
              </div>
            </div>

            <div>
              <label className="text-3xs uppercase font-bold text-slate-500">Substitute Specialist for Session Coverage</label>
              <input
                type="text"
                placeholder="e.g. Dr. Rahul Verma (Physio)"
                value={substitute}
                onChange={(e) => setSubstitute(e.target.value)}
                className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold mt-1"
              />
            </div>

            <div>
              <label className="text-3xs uppercase font-bold text-slate-500">Reason for Leave</label>
              <textarea
                rows={3}
                required
                placeholder="State clinical or personal reason..."
                value={reason}
                onChange={(e) => setReason(e.target.value)}
                className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold mt-1"
              />
            </div>

            <button
              type="submit"
              className="px-5 py-2.5 bg-blue-600 text-white rounded-xl text-xs font-bold hover:bg-blue-700 transition"
            >
              Submit Application
            </button>
          </form>
        </div>
      )}

      {/* Tab 3: History */}
      {activeTab === 'history' && (
        <div className="bg-white rounded-b-2xl border border-t-0 border-slate-200/80 shadow-xs p-6 space-y-3">
          <h3 className="text-sm font-bold text-slate-800">Approved & Concluded Leaves Ledger</h3>
          {pastLeaves.map((l) => (
            <div key={l.id} className="p-4 rounded-xl border border-slate-200/70 flex items-center justify-between">
              <div>
                <div className="flex items-center gap-2">
                  <h4 className="text-xs font-bold text-slate-800">{l.staff_name}</h4>
                  <span className="text-3xs text-slate-500">({l.department})</span>
                </div>
                <p className="text-2xs text-slate-600 mt-0.5">
                  {l.start_date} to {l.end_date} · {l.leave_type} Leave
                </p>
              </div>
              <span
                className={`px-2.5 py-0.5 rounded-full text-3xs font-black uppercase ${
                  l.status === 'Approved' ? 'bg-emerald-100 text-emerald-700' : 'bg-red-100 text-red-700'
                }`}
              >
                {l.status}
              </span>
            </div>
          ))}
        </div>
      )}

      {/* Tab 4: Calendar */}
      {activeTab === 'calendar' && (
        <div className="bg-white rounded-b-2xl border border-t-0 border-slate-200/80 shadow-xs p-6 space-y-4">
          <h3 className="text-sm font-bold text-slate-800">Department Roster & Planned Staff Absences</h3>
          <p className="text-xs text-slate-500">Ensure at least 2 specialists remain on duty in each OPD wing.</p>
          <div className="grid grid-cols-1 md:grid-cols-5 gap-3">
            {['Mon 16 Nov', 'Tue 17 Nov', 'Wed 18 Nov', 'Thu 19 Nov', 'Fri 20 Nov'].map((day, idx) => (
              <div key={idx} className="p-3 bg-slate-50 rounded-xl border border-slate-200 space-y-2">
                <p className="text-xs font-bold text-slate-800">{day}</p>
                {idx === 2 || idx === 3 ? (
                  <div className="p-2 bg-amber-100 text-amber-800 rounded-lg text-3xs font-bold">
                    Dr. Sarah Jenkins (On Leave)
                  </div>
                ) : (
                  <div className="p-2 bg-emerald-100 text-emerald-800 rounded-lg text-3xs font-bold">
                    Full Coverage Active
                  </div>
                )}
              </div>
            ))}
          </div>
        </div>
      )}
    </div>
  );
};

