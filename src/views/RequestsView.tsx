import React, { useState, useEffect, useMemo } from 'react';
import { useAuth } from '../context/AuthContext';
import { supabase, isSupabaseConfigured, DEMO_STAFF } from '../lib/supabase';
import { logAuditEvent } from '../lib/auditLogger';
import { readLocalRecords, STORAGE_KEYS, writeLocalRecords } from '../lib/departmentHelpers';
import { 
  ShieldCheck, 
  Clock, 
  CheckCircle2, 
  XCircle, 
  AlertCircle, 
  Search, 
  Filter, 
  Plus, 
  ChevronRight, 
  ArrowLeft, 
  User, 
  Stethoscope, 
  Dumbbell, 
  Activity, 
  Brain, 
  Apple, 
  Check, 
  X, 
  FileText, 
  Lock, 
  Unlock, 
  Sparkles,
  Building2,
  Calendar,
  Layers,
  Inbox
} from 'lucide-react';

export interface ReportEditRequest {
  id: number;
  requester_user_id?: number | string;
  requester_name: string;
  department?: string;
  context_type: 'physio_session_report' | 'snc_session_report' | 'biomech_case' | 'nutrition_report' | 'psychology_report' | string;
  context_id: number;
  athlete_name: string;
  athlete_uid?: string;
  subject: string;
  description: string;
  status: 'pending' | 'approved' | 'declined';
  created_at: string;
  resolved_at?: string | null;
  resolved_by_user_id?: number | string | null;
  resolved_by_name?: string | null;
  decline_reason?: string | null;
}

export const RequestsView: React.FC = () => {
  const { user, role } = useAuth();
  
  // Requests list state (merges both sixs_report_unlock_requests and sixs_report_edit_requests_v1)
  const [requests, setRequests] = useState<ReportEditRequest[]>(() => {
    try {
      const unlockRaw = localStorage.getItem('sixs_report_unlock_requests');
      const editRaw = readLocalRecords<any>(STORAGE_KEYS.REPORT_EDIT_REQUESTS, []);
      const unlockList: ReportEditRequest[] = unlockRaw ? JSON.parse(unlockRaw) : [];
      const convertedEditList: ReportEditRequest[] = editRaw.map((r: any) => ({
        id: Number(r.id),
        requester_user_id: r.requester_staff_id,
        requester_name: r.requester_name,
        department: r.department || 'Clinical Department',
        context_type: r.context_type,
        context_id: Number(r.context_id),
        athlete_name: r.athlete_name || `Record #${r.context_id}`,
        athlete_uid: r.athlete_uid,
        subject: r.subject,
        description: r.description,
        status:
          String(r.status).toLowerCase() === 'granted'
            ? 'approved'
            : String(r.status).toLowerCase() === 'rejected'
            ? 'declined'
            : 'pending',
        created_at: r.created_at
      }));

      const merged = [...unlockList];
      convertedEditList.forEach((ce) => {
        if (!merged.some((m) => Number(m.id) === Number(ce.id))) {
          merged.push(ce);
        }
      });
      return merged;
    } catch (e) {
      console.warn('Error reading saved requests:', e);
    }
    return [];
  });

  // Filter & Search State
  const [statusFilter, setStatusFilter] = useState<'all' | 'pending' | 'approved' | 'declined'>('all');
  const [contextFilter, setContextFilter] = useState<string>('all');
  const [searchTerm, setSearchTerm] = useState('');

  // Selected Detail Modal
  const [selectedRequest, setSelectedRequest] = useState<ReportEditRequest | null>(null);

  // New Request Modal State
  const [showCreateModal, setShowCreateModal] = useState(false);
  const [declineReasonModal, setDeclineReasonModal] = useState<{ open: boolean; requestId: number; reason: string }>({
    open: false,
    requestId: 0,
    reason: ''
  });

  // Real staff and athletes lists from Supabase
  const [staffList, setStaffList] = useState<any[]>(DEMO_STAFF);
  const [athletesList, setAthletesList] = useState<any[]>([]);

  // Create form state
  const [createForm, setCreateForm] = useState({
    specialist_name: DEMO_STAFF[0]?.full_name || 'Test Specialist',
    department: 'Physiotherapy & Rehabilitation',
    athlete_name: 'Test Athlete',
    athlete_uid: 'ATH-TEST-01',
    context_type: 'physio_session_report',
    context_id: 1,
    subject: 'Request to amend range of motion measurements and ultrasound notes',
    description: 'Specialist finalized the evaluation before recording post-intervention bilateral knee flexion and ultrasound diagnostic notes. One-time amendment authorization requested.'
  });

  // Toast notification
  const [toast, setToast] = useState<{ message: string; type: 'success' | 'error' } | null>(null);

  const showToast = (message: string, type: 'success' | 'error' = 'success') => {
    setToast({ message, type });
    setTimeout(() => setToast(null), 4000);
  };

  // Sync to localStorage
  useEffect(() => {
    try {
      localStorage.setItem('sixs_report_unlock_requests', JSON.stringify(requests));
    } catch (e) {
      console.warn('Error saving requests:', e);
    }
  }, [requests]);

  // Load real records from Supabase on mount
  useEffect(() => {
    let isMounted = true;
    const loadSupabaseData = async () => {
      if (isSupabaseConfigured) {
        try {
          // 1. Fetch report edit requests from PostgreSQL table
          const { data: dbRequests, error: rErr } = await supabase
            .from('report_unlock_requests')
            .select('*')
            .order('created_at', { ascending: false });

          if (!rErr && dbRequests && isMounted) {
            const mapped: ReportEditRequest[] = dbRequests.map((r: any) => ({
              id: r.id,
              requester_user_id: r.specialist_id,
              requester_name: r.specialist_name,
              department: r.department || 'Sports Science & Medicine',
              context_type: r.context_type,
              context_id: r.context_id || 1,
              athlete_name: r.athlete_name,
              athlete_uid: r.athlete_uid,
              subject: r.subject,
              description: r.description,
              status: (r.status || 'pending').toLowerCase() as any,
              created_at: r.created_at,
              resolved_at: r.resolved_at,
              resolved_by_name: r.resolved_by,
              decline_reason: r.decline_reason
            }));
            setRequests(mapped);
          }

          // 2. Fetch staff for dropdown
          const { data: dbStaff } = await supabase.from('staff').select('*');
          if (dbStaff && dbStaff.length > 0 && isMounted) {
            setStaffList(dbStaff);
            setCreateForm(prev => ({
              ...prev,
              specialist_name: dbStaff[0].full_name,
              department: dbStaff[0].designation || 'Specialist'
            }));
          }

          // 3. Fetch registered athletes for dropdown
          const { data: dbRegs } = await supabase.from('registrations').select('*');
          if (dbRegs && dbRegs.length > 0 && isMounted) {
            setAthletesList(dbRegs);
            setCreateForm(prev => ({
              ...prev,
              athlete_name: dbRegs[0].full_name,
              athlete_uid: dbRegs[0].uhid || `ATH-${dbRegs[0].id}`
            }));
          }
        } catch (err) {
          console.warn('Could not sync requests from Supabase:', err);
        }
      }
    };
    loadSupabaseData();
    return () => { isMounted = false; };
  }, []);

  // Context label formatting matching legacy PHP report_edit_context_label
  const getContextLabel = (type: string, id: number) => {
    switch (type) {
      case 'physio_session_report':
        return `Physiotherapy report — Report #${id}`;
      case 'snc_session_report':
        return `Strength & Conditioning report — Report #${id}`;
      case 'biomech_case':
        return `Biomechanics report — Case #${id}`;
      case 'nutrition_report':
        return `Nutrition report — Report #${id}`;
      case 'psychology_report':
        return `Psychology report — Report #${id}`;
      default:
        return `${type.replace(/_/g, ' ')} #${id}`;
    }
  };

  const getContextIcon = (type: string) => {
    switch (type) {
      case 'physio_session_report':
        return <Stethoscope className="w-4 h-4 text-emerald-600" />;
      case 'snc_session_report':
        return <Dumbbell className="w-4 h-4 text-sky-600" />;
      case 'biomech_case':
        return <Activity className="w-4 h-4 text-purple-600" />;
      case 'nutrition_report':
        return <Apple className="w-4 h-4 text-amber-600" />;
      case 'psychology_report':
        return <Brain className="w-4 h-4 text-rose-600" />;
      default:
        return <FileText className="w-4 h-4 text-blue-600" />;
    }
  };

  // KPI Calculations
  const totalCount = requests.length;
  const pendingCount = requests.filter(r => r.status === 'pending').length;
  const approvedCount = requests.filter(r => r.status === 'approved').length;
  const declinedCount = requests.filter(r => r.status === 'declined').length;

  // Filtered requests list
  const filteredRequests = useMemo(() => {
    return requests.filter(r => {
      // Status filter
      if (statusFilter !== 'all' && r.status !== statusFilter) return false;
      // Context filter
      if (contextFilter !== 'all' && r.context_type !== contextFilter) return false;
      // Search term
      if (searchTerm.trim() !== '') {
        const term = searchTerm.toLowerCase();
        const matchAthlete = (r.athlete_name || '').toLowerCase().includes(term);
        const matchSpecialist = (r.requester_name || '').toLowerCase().includes(term);
        const matchSubject = (r.subject || '').toLowerCase().includes(term);
        const matchDesc = (r.description || '').toLowerCase().includes(term);
        if (!matchAthlete && !matchSpecialist && !matchSubject && !matchDesc) return false;
      }
      return true;
    });
  }, [requests, statusFilter, contextFilter, searchTerm]);

  // Handle Approve Request
  const handleApprove = async (id: number) => {
    const timestamp = new Date().toISOString();
    const resolvedByName = user?.full_name || 'IT Support Team';

    // Update state
    setRequests(prev => prev.map(r => {
      if (r.id === id) {
        return {
          ...r,
          status: 'approved',
          resolved_at: timestamp,
          resolved_by_name: resolvedByName
        };
      }
      return r;
    }));

    // Update modal if open
    if (selectedRequest && selectedRequest.id === id) {
      setSelectedRequest({
        ...selectedRequest,
        status: 'approved',
        resolved_at: timestamp,
        resolved_by_name: resolvedByName
      });
    }

    // Sync to sixs_report_edit_requests_v1 so Specialist clinical modules unlock immediately
    const localEditReqs = readLocalRecords<any>(STORAGE_KEYS.REPORT_EDIT_REQUESTS, []);
    const nextEditReqs = localEditReqs.map((r: any) =>
      Number(r.id) === Number(id) ? { ...r, status: 'Granted', reviewed_by: resolvedByName, reviewed_at: timestamp } : r
    );
    writeLocalRecords(STORAGE_KEYS.REPORT_EDIT_REQUESTS, nextEditReqs);

    // Sync to Supabase
    if (isSupabaseConfigured) {
      try {
        await supabase
          .from('report_unlock_requests')
          .update({
            status: 'approved',
            resolved_at: timestamp,
            resolved_by: resolvedByName
          })
          .eq('id', id);
        await supabase
          .from('report_edit_requests')
          .update({
            status: 'Granted',
            reviewed_at: timestamp,
            reviewed_by: resolvedByName
          })
          .eq('id', id);
      } catch (err) {
        console.warn('Supabase approval update notice:', err);
      }
    }

    await logAuditEvent({
      actor_name: resolvedByName,
      actor_role: role,
      action_type: 'permission_changed',
      affected_record_type: 'report_edit_requests',
      affected_record_id: id,
      new_value: { status: 'Granted' },
      reason: 'IT Support granted one-time amendment unlock'
    });

    showToast('Report edit access granted! Specialist has been authorized for one-time amendment.', 'success');
  };

  // Handle Decline Request
  const handleDeclineConfirm = async () => {
    const { requestId, reason } = declineReasonModal;
    if (!requestId) return;

    const timestamp = new Date().toISOString();
    const resolvedByName = user?.full_name || 'IT Support Team';

    // Update state
    setRequests(prev => prev.map(r => {
      if (r.id === requestId) {
        return {
          ...r,
          status: 'declined',
          resolved_at: timestamp,
          resolved_by_name: resolvedByName,
          decline_reason: reason || 'Declined by IT Support'
        };
      }
      return r;
    }));

    // Update modal if open
    if (selectedRequest && selectedRequest.id === requestId) {
      setSelectedRequest({
        ...selectedRequest,
        status: 'declined',
        resolved_at: timestamp,
        resolved_by_name: resolvedByName,
        decline_reason: reason || 'Declined by IT Support'
      });
    }

    // Sync to sixs_report_edit_requests_v1
    const localEditReqs = readLocalRecords<any>(STORAGE_KEYS.REPORT_EDIT_REQUESTS, []);
    const nextEditReqs = localEditReqs.map((r: any) =>
      Number(r.id) === Number(requestId)
        ? { ...r, status: 'Rejected', reviewed_by: resolvedByName, reviewed_at: timestamp, decline_reason: reason || 'Declined by IT Support' }
        : r
    );
    writeLocalRecords(STORAGE_KEYS.REPORT_EDIT_REQUESTS, nextEditReqs);

    // Sync to Supabase
    if (isSupabaseConfigured) {
      try {
        await supabase
          .from('report_unlock_requests')
          .update({
            status: 'declined',
            resolved_at: timestamp,
            resolved_by: resolvedByName,
            decline_reason: reason || 'Declined by IT Support'
          })
          .eq('id', requestId);
        await supabase
          .from('report_edit_requests')
          .update({
            status: 'Rejected',
            reviewed_at: timestamp,
            reviewed_by: resolvedByName
          })
          .eq('id', requestId);
      } catch (err) {
        console.warn('Supabase decline update notice:', err);
      }
    }

    await logAuditEvent({
      actor_name: resolvedByName,
      actor_role: role,
      action_type: 'permission_changed',
      affected_record_type: 'report_edit_requests',
      affected_record_id: requestId,
      new_value: { status: 'Rejected' },
      reason: reason || 'Declined by IT Support'
    });

    setDeclineReasonModal({ open: false, requestId: 0, reason: '' });
    showToast('Report edit request has been declined.', 'error');
  };

  // Handle Create Request
  const handleCreateSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!createForm.subject.trim() || !createForm.description.trim()) {
      alert('Please fill in the subject and detailed clinical reason for request.');
      return;
    }

    const newId = Date.now();
    const newReq: ReportEditRequest = {
      id: newId,
      requester_name: createForm.specialist_name,
      department: createForm.department,
      context_type: createForm.context_type,
      context_id: Number(createForm.context_id) || 1,
      athlete_name: createForm.athlete_name,
      athlete_uid: createForm.athlete_uid,
      subject: createForm.subject,
      description: createForm.description,
      status: 'pending',
      created_at: new Date().toISOString()
    };

    // Update state
    setRequests([newReq, ...requests]);
    setShowCreateModal(false);

    // Sync to Supabase
    if (isSupabaseConfigured) {
      try {
        await supabase.from('report_unlock_requests').insert([{
          specialist_name: newReq.requester_name,
          department: newReq.department,
          athlete_name: newReq.athlete_name,
          athlete_uid: newReq.athlete_uid,
          context_type: newReq.context_type,
          context_id: newReq.context_id,
          subject: newReq.subject,
          description: newReq.description,
          status: 'pending'
        }]);
      } catch (err) {
        console.warn('Supabase insert notice:', err);
      }
    }

    showToast('New report edit request submitted successfully!', 'success');
  };

  // Format date helper
  const formatDate = (isoString?: string | null) => {
    if (!isoString) return '—';
    try {
      const d = new Date(isoString);
      return d.toLocaleDateString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit'
      });
    } catch {
      return isoString;
    }
  };

  return (
    <div className="space-y-6">
      {/* Toast Notification */}
      {toast && (
        <div className={`fixed bottom-6 right-6 z-50 px-5 py-3.5 rounded-2xl shadow-2xl border text-xs font-bold flex items-center gap-2.5 transition-all transform animate-in fade-in slide-in-from-bottom-5 ${
          toast.type === 'success'
            ? 'bg-emerald-900/90 text-emerald-100 border-emerald-500/50 backdrop-blur-xl'
            : 'bg-rose-900/90 text-rose-100 border-rose-500/50 backdrop-blur-xl'
        }`}>
          {toast.type === 'success' ? <CheckCircle2 className="w-4 h-4 text-emerald-400" /> : <AlertCircle className="w-4 h-4 text-rose-400" />}
          <span>{toast.message}</span>
        </div>
      )}

      {/* Hero Header Banner */}
      <div className="bg-gradient-to-r from-blue-700 via-indigo-700 to-slate-900 rounded-3xl p-6 md:p-8 text-white shadow-xl shadow-blue-900/10 relative overflow-hidden">
        <div className="absolute right-0 top-0 w-96 h-96 bg-blue-500/10 rounded-full blur-3xl pointer-events-none" />
        <div className="relative z-10 flex flex-col md:flex-row md:items-center justify-between gap-6">
          <div className="space-y-2">
            <div className="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/10 backdrop-blur-md border border-white/20 text-xs font-semibold text-blue-200">
              <ShieldCheck className="w-3.5 h-3.5 text-blue-300" />
              <span>IT Clinical Governance & Audit Protocol</span>
              {pendingCount > 0 && (
                <span className="ml-1 px-2 py-0.5 rounded-full bg-amber-400 text-amber-950 font-black text-3xs animate-pulse">
                  {pendingCount} PENDING
                </span>
              )}
            </div>
            <h1 className="text-2xl md:text-3xl font-black tracking-tight text-white flex items-center gap-3">
              <span>Report Edit Requests</span>
            </h1>
            <p className="text-blue-100/80 text-xs md:text-sm max-w-2xl leading-relaxed">
              Specialists requesting authorization to edit finalized clinical reports. Approving grants a one-time cryptographic unlock so records can be updated and re-certified.
            </p>
          </div>

          <div className="flex items-center gap-3 self-start md:self-center">
            <button
              onClick={() => setShowCreateModal(true)}
              className="px-4 py-2.5 bg-white text-blue-700 hover:bg-blue-50 font-bold text-xs rounded-xl shadow-lg shadow-black/10 transition-all flex items-center gap-2"
            >
              <Plus className="w-4 h-4" />
              <span>New Unlock Request</span>
            </button>
          </div>
        </div>
      </div>

      {/* KPI Stat Cards */}
      <div className="grid grid-cols-2 sm:grid-cols-4 gap-4">
        {/* Total */}
        <div className="bg-white/80 backdrop-blur-xl border border-slate-200/80 rounded-2xl p-4 shadow-sm hover:shadow-md transition">
          <div className="flex items-center justify-between">
            <span className="text-2xs font-extrabold uppercase tracking-wider text-slate-400">Total Requests</span>
            <div className="w-8 h-8 rounded-xl bg-blue-50 flex items-center justify-center text-blue-600">
              <FileText className="w-4 h-4" />
            </div>
          </div>
          <p className="text-2xl font-black text-slate-900 mt-2">{totalCount}</p>
          <p className="text-3xs text-slate-400 mt-0.5">All clinical submissions</p>
        </div>

        {/* Pending */}
        <div className="bg-white/80 backdrop-blur-xl border border-amber-200/80 rounded-2xl p-4 shadow-sm hover:shadow-md transition">
          <div className="flex items-center justify-between">
            <span className="text-2xs font-extrabold uppercase tracking-wider text-amber-700">Pending Review</span>
            <div className="w-8 h-8 rounded-xl bg-amber-50 flex items-center justify-center text-amber-600">
              <Clock className="w-4 h-4 animate-spin-slow" />
            </div>
          </div>
          <p className="text-2xl font-black text-amber-900 mt-2">{pendingCount}</p>
          <p className="text-3xs text-amber-600 mt-0.5 font-bold">Awaiting IT action</p>
        </div>

        {/* Approved */}
        <div className="bg-white/80 backdrop-blur-xl border border-emerald-200/80 rounded-2xl p-4 shadow-sm hover:shadow-md transition">
          <div className="flex items-center justify-between">
            <span className="text-2xs font-extrabold uppercase tracking-wider text-emerald-700">Approved Grants</span>
            <div className="w-8 h-8 rounded-xl bg-emerald-50 flex items-center justify-center text-emerald-600">
              <Unlock className="w-4 h-4" />
            </div>
          </div>
          <p className="text-2xl font-black text-emerald-900 mt-2">{approvedCount}</p>
          <p className="text-3xs text-emerald-600 mt-0.5 font-bold">One-time edit granted</p>
        </div>

        {/* Declined */}
        <div className="bg-white/80 backdrop-blur-xl border border-slate-200/80 rounded-2xl p-4 shadow-sm hover:shadow-md transition">
          <div className="flex items-center justify-between">
            <span className="text-2xs font-extrabold uppercase tracking-wider text-slate-400">Declined</span>
            <div className="w-8 h-8 rounded-xl bg-slate-100 flex items-center justify-center text-slate-600">
              <XCircle className="w-4 h-4" />
            </div>
          </div>
          <p className="text-2xl font-black text-slate-700 mt-2">{declinedCount}</p>
          <p className="text-3xs text-slate-400 mt-0.5">Authorization rejected</p>
        </div>
      </div>

      {/* Filter & Search Toolbar */}
      <div className="bg-white/80 backdrop-blur-xl border border-slate-200/80 rounded-2xl p-4 shadow-sm flex flex-col md:flex-row md:items-center justify-between gap-4">
        {/* Status Tabs */}
        <div className="flex items-center gap-1.5 p-1 bg-slate-100 rounded-xl overflow-x-auto max-w-full">
          <button
            onClick={() => setStatusFilter('all')}
            className={`px-3 py-1.5 rounded-lg text-xs font-bold transition whitespace-nowrap ${
              statusFilter === 'all'
                ? 'bg-white text-blue-700 shadow-sm'
                : 'text-slate-600 hover:text-slate-900'
            }`}
          >
            All Requests ({totalCount})
          </button>
          <button
            onClick={() => setStatusFilter('pending')}
            className={`px-3 py-1.5 rounded-lg text-xs font-bold transition whitespace-nowrap flex items-center gap-1.5 ${
              statusFilter === 'pending'
                ? 'bg-white text-amber-700 shadow-sm'
                : 'text-slate-600 hover:text-amber-700'
            }`}
          >
            Pending
            {pendingCount > 0 && (
              <span className="px-1.5 py-0.2 rounded-full bg-amber-200 text-amber-900 text-3xs font-black">
                {pendingCount}
              </span>
            )}
          </button>
          <button
            onClick={() => setStatusFilter('approved')}
            className={`px-3 py-1.5 rounded-lg text-xs font-bold transition whitespace-nowrap ${
              statusFilter === 'approved'
                ? 'bg-white text-emerald-700 shadow-sm'
                : 'text-slate-600 hover:text-emerald-700'
            }`}
          >
            Approved ({approvedCount})
          </button>
          <button
            onClick={() => setStatusFilter('declined')}
            className={`px-3 py-1.5 rounded-lg text-xs font-bold transition whitespace-nowrap ${
              statusFilter === 'declined'
                ? 'bg-white text-slate-800 shadow-sm'
                : 'text-slate-600 hover:text-slate-900'
            }`}
          >
            Declined ({declinedCount})
          </button>
        </div>

        {/* Search & Context Filter */}
        <div className="flex items-center gap-3">
          {/* Context Dropdown */}
          <select
            value={contextFilter}
            onChange={(e) => setContextFilter(e.target.value)}
            className="px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-700 focus:outline-none focus:ring-2 focus:ring-blue-500"
          >
            <option value="all">All Departments / Contexts</option>
            <option value="physio_session_report">Physiotherapy Reports</option>
            <option value="snc_session_report">Strength & Conditioning</option>
            <option value="biomech_case">Biomechanics Cases</option>
            <option value="nutrition_report">Nutrition Reports</option>
            <option value="psychology_report">Psychology Reports</option>
          </select>

          {/* Search Input */}
          <div className="relative min-w-[200px]">
            <Search className="w-3.5 h-3.5 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
            <input
              type="text"
              placeholder="Search athlete, specialist, reason..."
              value={searchTerm}
              onChange={(e) => setSearchTerm(e.target.value)}
              className="w-full pl-9 pr-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium text-slate-800 focus:outline-none focus:ring-2 focus:ring-blue-500"
            />
            {searchTerm && (
              <button
                onClick={() => setSearchTerm('')}
                className="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600"
              >
                <X className="w-3 h-3" />
              </button>
            )}
          </div>
        </div>
      </div>

      {/* Main Table Card (matching legacy-php/it_requests.php) */}
      <div className="bg-white/90 backdrop-blur-2xl shadow-sm border border-slate-200/80 rounded-2xl overflow-hidden">
        {/* Table Header Banner */}
        <div className="p-5 md:p-6 border-b border-slate-100 flex flex-wrap justify-between items-center gap-3 bg-slate-50/50">
          <div>
            <h2 className="text-base md:text-lg font-black text-[#0a192f] flex items-center gap-2">
              <span>Report Edit Requests</span>
            </h2>
            <p className="text-slate-500 text-xs font-medium mt-0.5">
              Specialists requesting access to edit finalized reports. Approving grants one-time edit access until saved.
            </p>
          </div>
          <span className="px-3 py-1 bg-blue-50 text-blue-700 border border-blue-100 rounded-full text-xs font-extrabold">
            {filteredRequests.length} Total Shown
          </span>
        </div>

        {/* Requests Table */}
        <div className="overflow-x-auto">
          <table className="w-full text-left text-xs">
            <thead className="bg-slate-50/90 text-slate-400 uppercase tracking-wider text-2xs font-extrabold border-b border-slate-100">
              <tr>
                <th className="px-5 py-3.5 whitespace-nowrap">Requested</th>
                <th className="px-5 py-3.5">Athlete / Patient</th>
                <th className="px-5 py-3.5">Specialist</th>
                <th className="px-5 py-3.5">Report Context</th>
                <th className="px-5 py-3.5 min-w-[260px]">Reason for Request</th>
                <th className="px-5 py-3.5 text-center">Status</th>
                <th className="px-5 py-3.5 text-right">Action</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100 font-medium">
              {filteredRequests.length === 0 ? (
                <tr>
                  <td colSpan={7} className="px-6 py-16 text-center text-slate-400">
                    <div className="max-w-sm mx-auto space-y-3">
                      <div className="w-12 h-12 rounded-2xl bg-slate-100 flex items-center justify-center mx-auto text-slate-400">
                        <Inbox className="w-6 h-6" />
                      </div>
                      <p className="text-sm font-bold text-slate-700">No report edit requests found</p>
                      <p className="text-xs text-slate-400">
                        Specialists requesting access to amend finalized reports will appear here for IT review and authorization.
                      </p>
                      <button
                        onClick={() => setShowCreateModal(true)}
                        className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-blue-50 text-blue-700 hover:bg-blue-100 text-xs font-bold transition"
                      >
                        <Plus className="w-3.5 h-3.5" />
                        <span>Raise Test Request</span>
                      </button>
                    </div>
                  </td>
                </tr>
              ) : (
                filteredRequests.map((req) => {
                  const status = req.status;
                  return (
                    <tr
                      key={req.id}
                      onClick={() => setSelectedRequest(req)}
                      className="hover:bg-blue-50/40 transition cursor-pointer group"
                    >
                      {/* Requested Date */}
                      <td className="px-5 py-4 whitespace-nowrap text-slate-500 font-mono text-2xs">
                        {formatDate(req.created_at)}
                      </td>

                      {/* Athlete */}
                      <td className="px-5 py-4">
                        <div className="font-extrabold text-slate-900 group-hover:text-blue-700 transition">
                          {req.athlete_name}
                        </div>
                        {req.athlete_uid && (
                          <span className="text-3xs text-slate-400 font-mono">
                            {req.athlete_uid}
                          </span>
                        )}
                      </td>

                      {/* Specialist */}
                      <td className="px-5 py-4">
                        <div className="font-bold text-slate-800 flex items-center gap-1.5">
                          <User className="w-3.5 h-3.5 text-slate-400" />
                          <span>{req.requester_name}</span>
                        </div>
                        {req.department && (
                          <span className="text-3xs text-slate-500 font-medium">
                            {req.department}
                          </span>
                        )}
                      </td>

                      {/* Context */}
                      <td className="px-5 py-4">
                        <div className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-100 border border-slate-200/60 text-2xs font-bold text-slate-700">
                          {getContextIcon(req.context_type)}
                          <span className="truncate max-w-[200px]">
                            {getContextLabel(req.context_type, req.context_id)}
                          </span>
                        </div>
                      </td>

                      {/* Reason */}
                      <td className="px-5 py-4 text-slate-600 max-w-sm">
                        <div className="line-clamp-2 text-2xs leading-relaxed" title={req.description}>
                          <span className="font-bold text-slate-800">{req.subject}</span>
                          {req.description && <span className="text-slate-500"> — {req.description}</span>}
                        </div>
                      </td>

                      {/* Status */}
                      <td className="px-5 py-4 text-center whitespace-nowrap">
                        {status === 'pending' && (
                          <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-2xs font-extrabold bg-amber-50 text-amber-700 border border-amber-300">
                            <Clock className="w-3 h-3" />
                            <span>Pending</span>
                          </span>
                        )}
                        {status === 'approved' && (
                          <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-2xs font-extrabold bg-emerald-50 text-emerald-700 border border-emerald-300">
                            <CheckCircle2 className="w-3 h-3" />
                            <span>Approved</span>
                          </span>
                        )}
                        {status === 'declined' && (
                          <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-2xs font-extrabold bg-slate-100 text-slate-600 border border-slate-200">
                            <XCircle className="w-3 h-3" />
                            <span>Declined</span>
                          </span>
                        )}
                      </td>

                      {/* Action */}
                      <td className="px-5 py-4 text-right whitespace-nowrap" onClick={(e) => e.stopPropagation()}>
                        {status === 'pending' ? (
                          <button
                            onClick={() => setSelectedRequest(req)}
                            className="inline-flex items-center gap-1 px-3.5 py-1.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-bold text-xs shadow-md shadow-blue-500/20 transition"
                          >
                            <span>Review</span>
                            <ChevronRight className="w-3 h-3" />
                          </button>
                        ) : (
                          <button
                            onClick={() => setSelectedRequest(req)}
                            className="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs transition"
                          >
                            <span>View</span>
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

      {/* Review & Detail Modal (Matching legacy-php/it_requests.php lines 95-175) */}
      {selectedRequest && (
        <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-md flex items-center justify-center p-4 overflow-y-auto animate-in fade-in duration-200">
          <div className="bg-white rounded-3xl max-w-2xl w-full shadow-2xl border border-slate-200 overflow-hidden transform transition-all">
            {/* Modal Top Bar */}
            <div className="p-6 border-b border-slate-100 flex items-start justify-between bg-slate-50/70">
              <div className="space-y-1">
                <div className="flex items-center gap-2">
                  <span className="text-2xs font-black uppercase tracking-wider text-slate-400">
                    Request #{selectedRequest.id}
                  </span>
                  {selectedRequest.status === 'pending' && (
                    <span className="px-2.5 py-0.5 rounded-full text-3xs font-black uppercase tracking-wider bg-amber-100 text-amber-800 border border-amber-300">
                      Pending Review
                    </span>
                  )}
                  {selectedRequest.status === 'approved' && (
                    <span className="px-2.5 py-0.5 rounded-full text-3xs font-black uppercase tracking-wider bg-emerald-100 text-emerald-800 border border-emerald-300">
                      Approved & Unlocked
                    </span>
                  )}
                  {selectedRequest.status === 'declined' && (
                    <span className="px-2.5 py-0.5 rounded-full text-3xs font-black uppercase tracking-wider bg-slate-200 text-slate-700 border border-slate-300">
                      Declined
                    </span>
                  )}
                </div>
                <h3 className="text-base md:text-lg font-black text-slate-900 leading-snug">
                  {selectedRequest.subject}
                </h3>
              </div>
              <button
                onClick={() => setSelectedRequest(null)}
                className="w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 flex items-center justify-center text-slate-500 transition"
              >
                <X className="w-4 h-4" />
              </button>
            </div>

            {/* Modal Body */}
            <div className="p-6 space-y-5">
              {/* Metadata Grid */}
              <div className="grid grid-cols-2 gap-4 p-4 rounded-2xl bg-slate-50 border border-slate-100 text-xs">
                <div>
                  <p className="text-3xs font-extrabold uppercase tracking-wider text-slate-400">Requested By</p>
                  <p className="font-bold text-slate-900 mt-0.5">{selectedRequest.requester_name}</p>
                  {selectedRequest.department && (
                    <p className="text-3xs text-slate-500">{selectedRequest.department}</p>
                  )}
                </div>

                <div>
                  <p className="text-3xs font-extrabold uppercase tracking-wider text-slate-400">Timestamp</p>
                  <p className="font-bold text-slate-800 mt-0.5">{formatDate(selectedRequest.created_at)}</p>
                </div>

                <div>
                  <p className="text-3xs font-extrabold uppercase tracking-wider text-slate-400">Report Context</p>
                  <div className="font-bold text-slate-800 mt-0.5 flex items-center gap-1.5">
                    {getContextIcon(selectedRequest.context_type)}
                    <span>{getContextLabel(selectedRequest.context_type, selectedRequest.context_id)}</span>
                  </div>
                </div>

                <div>
                  <p className="text-3xs font-extrabold uppercase tracking-wider text-slate-400">Athlete / Patient</p>
                  <p className="font-bold text-slate-900 mt-0.5">{selectedRequest.athlete_name}</p>
                  {selectedRequest.athlete_uid && (
                    <p className="text-3xs text-slate-500 font-mono">{selectedRequest.athlete_uid}</p>
                  )}
                </div>
              </div>

              {/* Reason Description Box */}
              <div>
                <label className="block text-2xs font-extrabold uppercase tracking-wider text-slate-500 mb-1.5">
                  Clinical Rationale & Reason for Request
                </label>
                <div className="text-xs text-slate-700 bg-white border border-slate-200/80 rounded-2xl p-4 whitespace-pre-wrap leading-relaxed shadow-2xs">
                  {selectedRequest.description}
                </div>
              </div>

              {/* Audit trail if resolved */}
              {selectedRequest.status !== 'pending' && (
                <div className="p-4 rounded-2xl bg-slate-50 border border-slate-200/80 text-xs space-y-1">
                  <div className="flex items-center gap-2">
                    <ShieldCheck className="w-4 h-4 text-blue-600" />
                    <span className="font-bold text-slate-800">
                      Audit Trail: {selectedRequest.status === 'approved' ? 'Authorization Granted' : 'Request Declined'}
                    </span>
                  </div>
                  <p className="text-2xs text-slate-500">
                    Resolved on {formatDate(selectedRequest.resolved_at)} by {selectedRequest.resolved_by_name || 'IT Support Team'}.
                  </p>
                  {selectedRequest.decline_reason && (
                    <p className="text-2xs text-rose-700 font-medium mt-1">
                      Reason: {selectedRequest.decline_reason}
                    </p>
                  )}
                </div>
              )}
            </div>

            {/* Modal Footer Controls */}
            <div className="p-5 border-t border-slate-100 flex items-center justify-between bg-slate-50/50">
              <button
                type="button"
                onClick={() => setSelectedRequest(null)}
                className="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-200 transition"
              >
                Close
              </button>

              {selectedRequest.status === 'pending' && (
                <div className="flex items-center gap-2.5">
                  <button
                    type="button"
                    onClick={() => {
                      setDeclineReasonModal({
                        open: true,
                        requestId: selectedRequest.id,
                        reason: ''
                      });
                    }}
                    className="px-4 py-2 rounded-xl bg-white border border-rose-200 hover:bg-rose-50 text-rose-700 font-bold text-xs transition"
                  >
                    Decline Request
                  </button>
                  <button
                    type="button"
                    onClick={() => handleApprove(selectedRequest.id)}
                    className="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-md shadow-emerald-600/20 transition flex items-center gap-1.5"
                  >
                    <Unlock className="w-3.5 h-3.5" />
                    <span>Approve & Grant Unlock</span>
                  </button>
                </div>
              )}
            </div>
          </div>
        </div>
      )}

      {/* Decline Reason Confirmation Modal */}
      {declineReasonModal.open && (
        <div className="fixed inset-0 z-60 bg-slate-900/60 backdrop-blur-md flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-md w-full p-6 space-y-4 shadow-2xl border border-slate-200">
            <div className="flex items-center gap-3">
              <div className="w-10 h-10 rounded-2xl bg-rose-50 flex items-center justify-center text-rose-600">
                <AlertCircle className="w-5 h-5" />
              </div>
              <div>
                <h3 className="text-sm font-black text-slate-900">Decline Unlock Request</h3>
                <p className="text-2xs text-slate-500">Provide remarks to inform the specialist why authorization was denied.</p>
              </div>
            </div>

            <textarea
              rows={3}
              value={declineReasonModal.reason}
              onChange={(e) => setDeclineReasonModal({ ...declineReasonModal, reason: e.target.value })}
              placeholder="e.g. Report has already been published to athlete and insurance portal; please raise an addendum instead."
              className="w-full p-3 bg-slate-50 border border-slate-200 rounded-xl text-xs text-slate-800 focus:outline-none focus:ring-2 focus:ring-rose-500"
            />

            <div className="flex items-center justify-end gap-2 pt-2">
              <button
                type="button"
                onClick={() => setDeclineReasonModal({ open: false, requestId: 0, reason: '' })}
                className="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-100 transition"
              >
                Cancel
              </button>
              <button
                type="button"
                onClick={handleDeclineConfirm}
                className="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-bold text-xs shadow-md transition"
              >
                Confirm Decline
              </button>
            </div>
          </div>
        </div>
      )}

      {/* Create New Unlock Request Modal */}
      {showCreateModal && (
        <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-md flex items-center justify-center p-4 overflow-y-auto">
          <div className="bg-white rounded-3xl max-w-xl w-full shadow-2xl border border-slate-200 overflow-hidden">
            <div className="p-6 border-b border-slate-100 flex items-center justify-between bg-slate-50/70">
              <div>
                <h3 className="text-base font-black text-slate-900">Submit Report Edit Request</h3>
                <p className="text-2xs text-slate-500">Simulate or register an amendment authorization request from a specialist.</p>
              </div>
              <button
                onClick={() => setShowCreateModal(false)}
                className="w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 flex items-center justify-center text-slate-500 transition"
              >
                <X className="w-4 h-4" />
              </button>
            </div>

            <form onSubmit={handleCreateSubmit} className="p-6 space-y-4 text-xs">
              <div className="grid grid-cols-2 gap-3">
                {/* Specialist */}
                <div>
                  <label className="block text-2xs font-extrabold text-slate-600 mb-1">Requesting Specialist</label>
                  <select
                    value={createForm.specialist_name}
                    onChange={(e) => {
                      const matched = staffList.find(s => s.full_name === e.target.value);
                      setCreateForm({
                        ...createForm,
                        specialist_name: e.target.value,
                        department: matched?.designation || matched?.department_name || 'Physiotherapy & Rehabilitation'
                      });
                    }}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800 outline-none"
                  >
                    {staffList.map((s) => (
                      <option key={s.id} value={s.full_name}>{s.full_name} ({s.designation || 'Specialist'})</option>
                    ))}
                  </select>
                </div>

                {/* Athlete */}
                <div>
                  <label className="block text-2xs font-extrabold text-slate-600 mb-1">Athlete / Patient</label>
                  <select
                    value={createForm.athlete_name}
                    onChange={(e) => {
                      const matched = athletesList.find(a => a.full_name === e.target.value);
                      setCreateForm({
                        ...createForm,
                        athlete_name: e.target.value,
                        athlete_uid: matched?.uhid || `ATH-${matched?.id || '01'}`
                      });
                    }}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800 outline-none"
                  >
                    {athletesList.length === 0 ? (
                      <option value="Test Athlete">Test Athlete (ATH-TEST-01)</option>
                    ) : (
                      athletesList.map(a => (
                        <option key={a.id} value={a.full_name}>{a.full_name} ({a.uhid || `ATH-${a.id}`})</option>
                      ))
                    )}
                  </select>
                </div>
              </div>

              <div className="grid grid-cols-2 gap-3">
                {/* Context Type */}
                <div>
                  <label className="block text-2xs font-extrabold text-slate-600 mb-1">Report Department</label>
                  <select
                    value={createForm.context_type}
                    onChange={(e) => setCreateForm({ ...createForm, context_type: e.target.value })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800 outline-none"
                  >
                    <option value="physio_session_report">Physiotherapy Rehabilitation Report</option>
                    <option value="snc_session_report">Strength & Conditioning Report</option>
                    <option value="biomech_case">Biomechanics Case Study</option>
                    <option value="nutrition_report">Sports Nutrition Dietary Report</option>
                    <option value="psychology_report">Performance Psychology Report</option>
                  </select>
                </div>

                {/* Context ID */}
                <div>
                  <label className="block text-2xs font-extrabold text-slate-600 mb-1">Report Number / ID</label>
                  <input
                    type="number"
                    min={1}
                    value={createForm.context_id}
                    onChange={(e) => setCreateForm({ ...createForm, context_id: Number(e.target.value) })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800 outline-none"
                  />
                </div>
              </div>

              {/* Subject */}
              <div>
                <label className="block text-2xs font-extrabold text-slate-600 mb-1">Subject</label>
                <input
                  type="text"
                  value={createForm.subject}
                  onChange={(e) => setCreateForm({ ...createForm, subject: e.target.value })}
                  placeholder="Summary of why edit is required"
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-medium text-slate-800 outline-none"
                />
              </div>

              {/* Description */}
              <div>
                <label className="block text-2xs font-extrabold text-slate-600 mb-1">Clinical Rationale & Details</label>
                <textarea
                  rows={4}
                  value={createForm.description}
                  onChange={(e) => setCreateForm({ ...createForm, description: e.target.value })}
                  placeholder="Detailed justification for amendment..."
                  className="w-full p-3 bg-slate-50 border border-slate-200 rounded-xl font-medium text-slate-800 outline-none"
                />
              </div>

              <div className="flex items-center justify-end gap-3 pt-3 border-t border-slate-100">
                <button
                  type="button"
                  onClick={() => setShowCreateModal(false)}
                  className="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-100 transition"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="px-5 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-bold text-xs shadow-md shadow-blue-500/20 transition flex items-center gap-1.5"
                >
                  <Plus className="w-3.5 h-3.5" />
                  <span>Submit Request</span>
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
};

