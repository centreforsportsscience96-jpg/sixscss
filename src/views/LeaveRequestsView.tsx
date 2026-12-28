import React, { useState, useEffect } from 'react';
import { useAuth } from '../context/AuthContext';
import { apiGetTableResult, apiInsertRecord, apiUpdateRecord } from '../lib/db';
import { countLeaveWorkingDays } from '../lib/leaveAccrual';
import { AllLeaveRequests } from '../components/AllLeaveRequests';
import { ApproveLeaveModal } from '../components/ApproveLeaveModal';
import { FrontdeskLeaveRequests } from '../components/FrontdeskLeaveRequests';
import { LEAVE_STATUS_STYLES, LeaveAppointment, leaveDepartment, leaveTypeLabel, loadLeaveAppointments } from '../lib/leaveRequests';
import {
  CalendarDays,
  Plus,
  CheckCircle2,
  XCircle,
  Clock,
  User
} from 'lucide-react';

interface LeaveApplication {
  id: number;
  user_id?: string;
  staff_id?: number | null;
  staff_name: string;
  department: string;
  leave_type: string;
  start_date: string;
  end_date: string;
  total_days: number;
  reason: string;
  status: 'Pending' | 'Approved' | 'Rejected' | 'Withdrawn';
  reviewed_by_name?: string;
  substitute_staff?: string;
  branch_name: string;
  applied_at: string;
}

const DEMO_LEAVES: LeaveApplication[] = [];

export const LeaveRequestsView: React.FC = () => {
  const { role } = useAuth();
  if (['Admin', 'Admin/Frontdesk', 'Frontdesk', 'Front Desk'].includes(role)) return <FrontdeskLeaveRequests />;
  if (role === 'IT Support') return <AllLeaveRequests />;
  return <LeaveApprovals />;
};

const LeaveApprovals: React.FC = () => {
  const { user, role, activeBranch } = useAuth();
  const [activeTab, setActiveTab] = useState<'pending' | 'apply' | 'history'>('pending');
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
          staff_id: r.staff_id,
          department: leaveDepartment(r),
          leave_type: leaveTypeLabel(r),
          reviewed_by_name: r.reviewed_by_name || '',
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
  const [leaveType, setLeaveType] = useState('Casual');
  const [startDate, setStartDate] = useState('');
  const [endDate, setEndDate] = useState('');
  const [reason, setReason] = useState('');
  const [substitute, setSubstitute] = useState('');
  const [isSuccess, setIsSuccess] = useState(false);

  const [actionError, setActionError] = useState<string | null>(null);
  const [busyId, setBusyId] = useState<number | null>(null);
  /** Leave that needs a second look, because patients are booked on those days */
  const [approveTarget, setApproveTarget] = useState<{ leave: LeaveApplication; appointments: LeaveAppointment[] | null } | null>(null);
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
      leave_type: leaveTypeLabel({ leave_type: leaveType }),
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

  const handleApprove = async (leave: LeaveApplication) => {
    setActionError(null);
    setBusyId(leave.id);
    const appointments = await loadLeaveAppointments(leave);
    setBusyId(null);
    if (appointments && appointments.length === 0) await handleDecision(leave.id, 'Approved');
    else setApproveTarget({ leave, appointments });
  };

  /** Returns an error message, or null when saved. */
  const handleDecision = async (id: number, decision: 'Approved' | 'Rejected'): Promise<string | null> => {
    setActionError(null);
    setBusyId(id);
    const res = await apiUpdateRecord('leave_requests', id, {
      status: decision,
      reviewed_by_name: user?.full_name || user?.name || role,
      updated_at: new Date().toISOString()
    });
    setBusyId(null);
    if (!res.success || res.updatedCount === 0) {
      const message = `The request was not ${decision.toLowerCase()}: ${res.error || 'please refresh and try again'}`;
      setActionError(message);
      return message;
    }
    const reviewer = user?.full_name || user?.name || role;
    setLeaves((prev) => prev.map((l) => (l.id === id ? { ...l, status: decision, reviewed_by_name: reviewer } : l)));
    return null;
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

        <button
          onClick={() => setActiveTab('apply')}
          className="px-4 py-2.5 rounded-xl bg-blue-600 text-white text-xs font-bold hover:bg-blue-700 transition flex items-center gap-2 shadow-sm"
        >
          <Plus className="w-4 h-4" />
          Apply for Leave
        </button>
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

        <button
          onClick={() => setActiveTab('apply')}
          className={`px-4 py-2.5 text-xs font-bold border-b-2 transition flex items-center gap-2 ${
            activeTab === 'apply'
              ? 'border-blue-600 text-blue-600'
              : 'border-transparent text-slate-500 hover:text-slate-800'
          }`}
        >
          <Plus className="w-4 h-4" />
          <span>Apply for Leave</span>
        </button>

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
                        {l.leave_type} ({l.total_days} day{l.total_days > 1 ? 's' : ''})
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
                        onClick={() => void handleApprove(l)}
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
      {activeTab === 'apply' && (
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
                onChange={(e) => setLeaveType(e.target.value)}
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
          {pastLeaves.length === 0 && <p className="text-xs text-slate-500 py-6 text-center">No past decisions yet.</p>}
          {pastLeaves.map((l) => (
            <div key={l.id} className="p-4 rounded-xl border border-slate-200/70 flex items-center justify-between">
              <div>
                <div className="flex items-center gap-2">
                  <h4 className="text-xs font-bold text-slate-800">{l.staff_name}</h4>
                  <span className="text-3xs text-slate-500">({l.department})</span>
                </div>
                <p className="text-2xs text-slate-600 mt-0.5">
                  {l.start_date} to {l.end_date} · {l.leave_type}
                  {l.reviewed_by_name && l.status !== 'Withdrawn' ? ` · ${l.status} by ${l.reviewed_by_name}` : ''}
                </p>
              </div>
              <span
                className={`px-2.5 py-0.5 rounded-full border text-3xs font-black uppercase ${LEAVE_STATUS_STYLES[l.status.toLowerCase()] || ''}`}
              >
                {l.status}
              </span>
            </div>
          ))}
        </div>
      )}

      {approveTarget && (
        <ApproveLeaveModal
          name={approveTarget.leave.staff_name}
          appointments={approveTarget.appointments}
          onConfirm={() => handleDecision(approveTarget.leave.id, 'Approved')}
          onClose={() => setApproveTarget(null)}
        />
      )}
    </div>
  );
};

