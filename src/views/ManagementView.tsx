import React, { useState, useEffect, useMemo } from 'react';
import { useAuth } from '../context/AuthContext';
import { 
  Building2, 
  Users, 
  Calendar, 
  Plus, 
  CheckCircle, 
  XCircle, 
  Clock, 
  Send, 
  MessageSquare, 
  ArrowRightLeft,
  Award,
  TrendingUp,
  FileText,
  X,
  Edit2,
  Trash2,
  AlertTriangle,
  Check,
  ShieldCheck,
  ChevronDown
} from 'lucide-react';
import { 
  DEMO_DEPARTMENTS, 
  DEMO_STAFF, 
  DEMO_LEAVE_REQUESTS, 
  DEMO_TRANSFERS, 
  DEMO_MEETINGS, 
  DEMO_PROMOTIONS,
  DEMO_SESSIONS
} from '../lib/supabase';
import { 
  Department, 
  LeaveRequest, 
  TransferRequest, 
  CrossDepartmentMeeting, 
  PromotionRecord,
  SpecialistDepartmentMapping,
  SessionAllocation
} from '../types';
import { apiGetTable, apiInsertRecord, apiUpdateRecord } from '../lib/db';
import { 
  loadSpecialistDepartmentMappings, 
  assignSpecialistToDepartment, 
  deactivateDepartmentMapping, 
  detectLeaveAppointmentConflicts 
} from '../lib/departmentManagement';
import { AppointmentReassignmentModal } from '../components/AppointmentReassignmentModal';
import { readLocalRecords, writeLocalRecords, STORAGE_KEYS } from '../lib/departmentHelpers';

export interface ManagementViewProps {
  initialTab?: 'departments' | 'mappings' | 'leaves' | 'transfers' | 'meetings' | 'promotions';
}

export const ManagementView: React.FC<ManagementViewProps> = ({ initialTab = 'departments' }) => {
  const { 
    role, 
    departmentsList, 
    addDepartment, 
    updateDepartment, 
    deleteDepartment,
    rolesList,
    addRole,
    usersList 
  } = useAuth();
  const [activeTab, setActiveTab] = useState<'departments' | 'mappings' | 'leaves' | 'transfers' | 'meetings' | 'promotions'>(initialTab);

  useEffect(() => {
    if (initialTab) {
      setActiveTab(initialTab);
    }
  }, [initialTab]);

  // State
  const departments = departmentsList || DEMO_DEPARTMENTS;
  const [staffList] = useState(DEMO_STAFF);
  const [leaves, setLeaves] = useState<LeaveRequest[]>(DEMO_LEAVE_REQUESTS);
  const [transfers, setTransfers] = useState<TransferRequest[]>(DEMO_TRANSFERS);
  const [meetings, setMeetings] = useState<CrossDepartmentMeeting[]>(DEMO_MEETINGS);
  const [promotions, setPromotions] = useState<PromotionRecord[]>(DEMO_PROMOTIONS);
  const [mappings, setMappings] = useState<SpecialistDepartmentMapping[]>([]);
  const [sessions, setSessions] = useState<SessionAllocation[]>([]);
  const [reassignModalSession, setReassignModalSession] = useState<SessionAllocation | null>(null);
  const [showAddMappingModal, setShowAddMappingModal] = useState(false);
  const [newMappingForm, setNewMappingForm] = useState({
    staff_id: DEMO_STAFF[0]?.id || 2,
    department_id: DEMO_DEPARTMENTS[0]?.id || 1,
    is_primary: false,
    can_create_reports: true,
    can_view_department_analytics: true,
    is_department_hod: false
  });

  // Load meetings, promotions, and transfers from Supabase
  useEffect(() => {
    let isMounted = true;
    apiGetTable('cross_department_meetings').then((dbMtgs) => {
      if (dbMtgs && dbMtgs.length > 0 && isMounted) {
        setMeetings(dbMtgs);
      }
    }).catch(err => console.warn('Could not load meetings from DB:', err));

    apiGetTable('promotions').then((dbPromos) => {
      if (dbPromos && dbPromos.length > 0 && isMounted) {
        const formatted: PromotionRecord[] = dbPromos.map((p: any) => ({
          id: p.id,
          staff_id: p.staff_id || 1,
          staff_name: p.staff_name || 'Specialist',
          current_designation: p.previous_designation || 'Specialist',
          proposed_designation: p.new_designation || 'Lead Specialist',
          current_salary: 80000,
          proposed_salary: 95000,
          reason: p.notes || '',
          status: 'Approved',
          date: p.effective_date || new Date().toISOString().slice(0, 10)
        }));
        setPromotions(formatted);
      }
    }).catch(err => console.warn('Could not load promotions from DB:', err));

    apiGetTable('transfers').then((dbTransfers) => {
      if (dbTransfers && dbTransfers.length > 0 && isMounted) {
        const formatted: TransferRequest[] = dbTransfers.map((t: any) => ({
          id: t.id,
          athlete_name: t.athlete_name || 'Athlete',
          from_specialist: t.from_department || 'Physiotherapy Specialist',
          to_specialist: t.to_department || 'S&C Specialist',
          reason: t.transfer_reason || '',
          status: (t.status as TransferRequest['status']) || 'Pending',
          created_at: t.created_at || new Date().toISOString().slice(0, 10)
        }));
        setTransfers(formatted);
      }
    }).catch(err => console.warn('Could not load transfers from DB:', err));

    loadSpecialistDepartmentMappings().then(setMappings);
    apiGetTable('session_allocations').then((dbSessions) => {
      if (dbSessions && dbSessions.length > 0 && isMounted) {
        setSessions(dbSessions);
      } else {
        const local = readLocalRecords<SessionAllocation>('sixs_sessions_v1', DEMO_SESSIONS);
        if (isMounted) setSessions(local);
      }
    }).catch(() => {
      const local = readLocalRecords<SessionAllocation>('sixs_sessions_v1', DEMO_SESSIONS);
      if (isMounted) setSessions(local);
    });

    return () => { isMounted = false; };
  }, []);

  // Department Management State
  const [editingDept, setEditingDept] = useState<Department | null>(null);
  const [editDeptForm, setEditDeptForm] = useState<{
    name: string;
    code: string;
    description: string;
    hod_name: string;
    is_active: boolean;
    roles: string[];
  }>({
    name: '',
    code: '',
    description: '',
    hod_name: '',
    is_active: true,
    roles: []
  });
  const [quickRoleInput, setQuickRoleInput] = useState('');
  const [editDeptError, setEditDeptError] = useState<string | null>(null);

  const [deletingDept, setDeletingDept] = useState<Department | null>(null);
  const [deleteDeptError, setDeleteDeptError] = useState<string | null>(null);

  const [showAddDeptModal, setShowAddDeptModal] = useState(false);
  const [newDeptForm, setNewDeptForm] = useState<{
    name: string;
    code: string;
    description: string;
    hod_name: string;
    is_active: boolean;
    roles: string[];
  }>({
    name: '',
    code: '',
    description: '',
    hod_name: '',
    is_active: true,
    roles: []
  });
  const [quickRoleAddInput, setQuickRoleAddInput] = useState('');
  const [addDeptError, setAddDeptError] = useState<string | null>(null);

  // Custom HOD text toggle states
  const [isCustomEditHod, setIsCustomEditHod] = useState(false);
  const [isCustomAddHod, setIsCustomAddHod] = useState(false);

  // Compile all eligible HOD candidates from SpecialistStaff, UserAccounts, and current Department HODs
  const { hodSpecialists, hodOtherStaff, allHodCandidateNames } = useMemo(() => {
    const specialists: Array<{ name: string; title: string; subtitle: string }> = [];
    const otherStaff: Array<{ name: string; title: string; subtitle: string }> = [];
    const seenNames = new Set<string>();

    const addCandidate = (name: string, title: string, subtitle: string, isClinical: boolean) => {
      const clean = name.trim();
      if (!clean || clean === 'Unassigned' || clean === 'None') return;
      const lower = clean.toLowerCase();
      if (seenNames.has(lower)) return;
      seenNames.add(lower);

      if (isClinical) {
        specialists.push({ name: clean, title, subtitle });
      } else {
        otherStaff.push({ name: clean, title, subtitle });
      }
    };

    // 1. Primary Specialists & Clinicians (DEMO_STAFF)
    DEMO_STAFF.forEach(staff => {
      addCandidate(
        staff.full_name,
        staff.full_name,
        `${staff.designation} (${staff.department_name || 'Specialist'})`,
        true
      );
    });

    // 2. Existing Department HODs from departmentsList
    (departmentsList || []).forEach(dept => {
      if (dept.hod_name) {
        addCandidate(
          dept.hod_name,
          dept.hod_name,
          `Current HOD • ${dept.name}`,
          true
        );
      }
    });

    // 3. Registered User Accounts
    (usersList || []).forEach(u => {
      const name = (u.full_name || u.username).trim();
      const roleStr = (u.role || '').toLowerCase();
      const isClinicalRole = ['specialist', 'centre head', 'coach', 'doctor'].some(r => 
        roleStr.includes(r)
      ) || name.toLowerCase().startsWith('dr.') || name.toLowerCase().startsWith('coach');
      
      addCandidate(
        name,
        name,
        `${u.role} • ${u.branch_name || 'All Facilities'}`,
        isClinicalRole
      );
    });

    return { 
      hodSpecialists: specialists, 
      hodOtherStaff: otherStaff,
      allHodCandidateNames: Array.from(seenNames)
    };
  }, [departmentsList, usersList]);

  const [successToast, setSuccessToast] = useState<string | null>(null);

  useEffect(() => {
    if (successToast) {
      const timer = setTimeout(() => setSuccessToast(null), 4000);
      return () => clearTimeout(timer);
    }
  }, [successToast]);

  const handleOpenEditDept = (dept: Department) => {
    setEditingDept(dept);
    const existingHod = dept.hod_name || '';
    setEditDeptForm({
      name: dept.name,
      code: dept.code,
      description: dept.description || '',
      hod_name: existingHod,
      is_active: dept.is_active !== undefined ? dept.is_active : true,
      roles: dept.roles ? [...dept.roles] : []
    });
    setQuickRoleInput('');
    setIsCustomEditHod(false);
    setEditDeptError(null);
  };

  const handleSaveEditDept = (e: React.FormEvent) => {
    e.preventDefault();
    if (!editingDept) return;
    if (!editDeptForm.name.trim() || !editDeptForm.code.trim()) {
      setEditDeptError('Department code and name are required.');
      return;
    }
    const res = updateDepartment(editingDept.id, {
      name: editDeptForm.name.trim(),
      code: editDeptForm.code.trim().toUpperCase(),
      description: editDeptForm.description.trim(),
      hod_name: editDeptForm.hod_name.trim(),
      is_active: editDeptForm.is_active,
      roles: editDeptForm.roles
    });
    if (!res.success) {
      setEditDeptError(res.message || 'Failed to update department.');
      return;
    }
    // Ensure any newly added roles exist in rolesList
    editDeptForm.roles.forEach(rName => {
      const exists = rolesList.some(r => r.id.toLowerCase() === rName.toLowerCase() || r.label.toLowerCase() === rName.toLowerCase());
      if (!exists) {
        addRole({ id: rName, label: rName, department_name: editDeptForm.name });
      }
    });

    setSuccessToast(`Department "${editDeptForm.name}" updated successfully.`);
    setEditingDept(null);
  };

  const handleConfirmDeleteDept = () => {
    if (!deletingDept) return;
    const res = deleteDepartment(deletingDept.id);
    if (!res.success) {
      setDeleteDeptError(res.message || 'Failed to delete department.');
      return;
    }
    setSuccessToast(`Department "${deletingDept.name}" deleted successfully.`);
    setDeletingDept(null);
    setDeleteDeptError(null);
  };

  const handleOpenAddDept = () => {
    const defaultHod = hodSpecialists[0]?.name || '';
    setNewDeptForm({
      name: '',
      code: '',
      description: '',
      hod_name: defaultHod,
      is_active: true,
      roles: []
    });
    setQuickRoleAddInput('');
    setIsCustomAddHod(false);
    setAddDeptError(null);
    setShowAddDeptModal(true);
  };

  const handleSaveNewDept = (e: React.FormEvent) => {
    e.preventDefault();
    if (!newDeptForm.name.trim() || !newDeptForm.code.trim()) {
      setAddDeptError('Department code and name are required.');
      return;
    }
    const res = addDepartment({
      name: newDeptForm.name.trim(),
      code: newDeptForm.code.trim().toUpperCase(),
      description: newDeptForm.description.trim(),
      hod_name: newDeptForm.hod_name.trim() || 'Unassigned',
      is_active: newDeptForm.is_active,
      roles: newDeptForm.roles
    });
    if (!res.success) {
      setAddDeptError(res.message || 'Failed to create department.');
      return;
    }
    // Ensure newly added roles exist in rolesList
    newDeptForm.roles.forEach(rName => {
      const exists = rolesList.some(r => r.id.toLowerCase() === rName.toLowerCase() || r.label.toLowerCase() === rName.toLowerCase());
      if (!exists) {
        addRole({ id: rName, label: rName, department_name: newDeptForm.name });
      }
    });

    setSuccessToast(`Department "${newDeptForm.name}" created successfully.`);
    setShowAddDeptModal(false);
  };

  // Modals
  const [showMeetingModal, setShowMeetingModal] = useState(false);
  const [meetingForm, setMeetingForm] = useState({
    title: '',
    meeting_at: '2026-11-15 03:00 PM',
    location: 'Conference Boardroom A',
    departments: ['Physiotherapy', 'Strength & Conditioning'],
    notes: '',
    host_name: 'Centre Head'
  });

  const [showPromotionModal, setShowPromotionModal] = useState(false);
  const [promoForm, setPromoForm] = useState({
    staff_id: DEMO_STAFF[0]?.id || 1,
    proposed_designation: '',
    proposed_salary: '',
    reason: ''
  });

  const handleLeaveAction = (id: number, action: 'Approved' | 'Rejected') => {
    const target = leaves.find(l => l.id === id);
    setLeaves(leaves.map(l => l.id === id ? { ...l, status: action } : l));
    apiUpdateRecord('leave_requests', id, { status: action }).catch(err => console.warn('Supabase leave update note:', err));

    if (action === 'Approved' && target) {
      const staff = staffList.find(s => s.full_name === target.staff_name || s.id === (target as any).staff_id) || staffList[0];
      const { affectedSessions, updatedSessions } = detectLeaveAppointmentConflicts({
        staffId: staff.id,
        startDate: target.start_date,
        endDate: target.end_date,
        allSessions: sessions
      });

      if (affectedSessions.length > 0) {
        setSessions(updatedSessions);
        writeLocalRecords('sixs_sessions_v1', updatedSessions);
        setSuccessToast(`Leave Approved. ⚠️ ${affectedSessions.length} upcoming appointment(s) flagged as 'Reassignment Required'!`);
      } else {
        setSuccessToast(`Leave Approved for ${target.staff_name}. No overlapping appointments found.`);
      }
    } else {
      setSuccessToast(`Leave request ${action.toLowerCase()} for ${target?.staff_name || 'Staff'}.`);
    }
  };

  const handleCreateMapping = async (e: React.FormEvent) => {
    e.preventDefault();
    const dept = departments.find(d => d.id === Number(newMappingForm.department_id));
    const created = await assignSpecialistToDepartment({
      staff_id: Number(newMappingForm.staff_id),
      department_id: Number(newMappingForm.department_id),
      department_name: dept?.name,
      is_primary: newMappingForm.is_primary,
      can_create_reports: newMappingForm.can_create_reports,
      can_view_department_analytics: newMappingForm.can_view_department_analytics,
      is_department_hod: newMappingForm.is_department_hod,
      actor_name: role,
      actor_role: role
    });

    const refreshed = await loadSpecialistDepartmentMappings();
    setMappings(refreshed);
    setShowAddMappingModal(false);
    setSuccessToast(`Specialist mapped to ${dept?.name || 'department'} successfully.`);
  };

  const handleDeactivateMapping = async (mapping: SpecialistDepartmentMapping) => {
    const res = await deactivateDepartmentMapping({
      mapping_id: mapping.id,
      staff_id: mapping.staff_id,
      department_id: mapping.department_id,
      allSessions: sessions,
      actor_name: role,
      actor_role: role,
      reason: 'Admin deactivated specialist department mapping'
    });

    const refreshed = await loadSpecialistDepartmentMappings();
    setMappings(refreshed);
    setSuccessToast(res.message);
  };

  const handleTransferAction = (id: number, action: 'Approved' | 'Rejected') => {
    setTransfers(transfers.map(t => t.id === id ? { ...t, status: action } : t));
    apiUpdateRecord('transfers', id, { status: action }).catch(err => console.warn('Supabase transfers update note:', err));
  };

  const handleCreateMeeting = (e: React.FormEvent) => {
    e.preventDefault();
    if (!meetingForm.title) return;

    const newMtg: CrossDepartmentMeeting = {
      id: meetings.length + 1,
      title: meetingForm.title,
      meeting_at: meetingForm.meeting_at,
      location: meetingForm.location,
      departments: meetingForm.departments,
      notes: meetingForm.notes,
      host_name: meetingForm.host_name
    };

    setMeetings([...meetings, newMtg]);
    setShowMeetingModal(false);

    // Persist to Supabase cross_department_meetings table
    apiInsertRecord('cross_department_meetings', {
      title: newMtg.title,
      meeting_at: new Date().toISOString(),
      location: newMtg.location,
      departments: newMtg.departments,
      notes: newMtg.notes
    }).catch(err => console.warn('Supabase meetings insert note:', err));

    setMeetingForm({
      title: '',
      meeting_at: '2026-11-15 03:00 PM',
      location: 'Conference Boardroom A',
      departments: ['Physiotherapy', 'Strength & Conditioning'],
      notes: '',
      host_name: 'Centre Head'
    });
  };

  const handleCreatePromotion = (e: React.FormEvent) => {
    e.preventDefault();
    const staff = DEMO_STAFF.find(s => s.id === Number(promoForm.staff_id)) || DEMO_STAFF[0];

    const newPromo: PromotionRecord = {
      id: promotions.length + 1,
      staff_id: staff.id,
      staff_name: staff.full_name,
      current_designation: staff.designation,
      proposed_designation: promoForm.proposed_designation || 'Lead Clinical Specialist',
      current_salary: 80000,
      proposed_salary: Number(promoForm.proposed_salary) || 95000,
      reason: promoForm.reason,
      status: 'Pending',
      date: new Date().toISOString().split('T')[0]
    };

    setPromotions([...promotions, newPromo]);
    setShowPromotionModal(false);

    // Persist to Supabase promotions table
    apiInsertRecord('promotions', {
      staff_id: newPromo.staff_id,
      staff_name: newPromo.staff_name,
      previous_designation: newPromo.current_designation,
      new_designation: newPromo.proposed_designation,
      department: staff.department_name || 'Sports Science',
      effective_date: newPromo.date,
      notes: newPromo.reason
    }).catch(err => console.warn('Supabase promotions insert note:', err));

    alert(`Promotion proposal for ${staff.full_name} submitted to Director.`);
  };

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
        <div>
          <h2 className="text-xl font-extrabold text-slate-900 tracking-tight flex items-center gap-2">
            <Building2 className="w-5 h-5 text-blue-600" />
            Centre Head & Department Governance
          </h2>
          <p className="text-2xs text-slate-500 mt-0.5">
            Specialist leave approvals, multi-disciplinary case conferences, patient transfer oversight, and staff promotions
          </p>
        </div>

        <div className="flex items-center gap-2">
          {activeTab === 'departments' && (
            <button
              type="button"
              onClick={handleOpenAddDept}
              className="px-4 py-2 bg-[#005af5] hover:bg-blue-700 text-white rounded-xl text-xs font-bold shadow-xs hover:shadow transition flex items-center gap-1.5 active:scale-95"
            >
              <Plus className="w-4 h-4" />
              + Add Department
            </button>
          )}

          {activeTab === 'mappings' && (
            <button
              type="button"
              onClick={() => setShowAddMappingModal(true)}
              className="px-4 py-2 bg-[#005af5] hover:bg-blue-700 text-white rounded-xl text-xs font-bold shadow-xs hover:shadow transition flex items-center gap-1.5 active:scale-95"
            >
              <Plus className="w-4 h-4" />
              + Map Specialist to Dept
            </button>
          )}

          {activeTab !== 'departments' && activeTab !== 'mappings' && (
            <>
              <button
                type="button"
                onClick={() => setShowMeetingModal(true)}
                className="px-3.5 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-bold transition flex items-center gap-1.5"
              >
                <Calendar className="w-3.5 h-3.5" />
                + Case Conference
              </button>
              <button
                type="button"
                onClick={() => setShowPromotionModal(true)}
                className="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold shadow-sm transition flex items-center gap-1.5"
              >
                <Award className="w-4 h-4" />
                Appraisal / Promotion
              </button>
            </>
          )}
        </div>
      </div>

      {/* Tabs */}
      <div className="flex flex-wrap gap-2 border-b border-slate-200 pb-3">
        <button
          onClick={() => setActiveTab('departments')}
          className={`px-4 py-2.5 rounded-xl text-xs font-bold transition flex items-center gap-2 ${
            activeTab === 'departments'
              ? 'bg-blue-600 text-white shadow-sm'
              : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
          }`}
        >
          <Building2 className="w-4 h-4" />
          Departments & HODs ({departments.length})
        </button>

        <button
          onClick={() => setActiveTab('mappings')}
          className={`px-4 py-2.5 rounded-xl text-xs font-bold transition flex items-center gap-2 ${
            activeTab === 'mappings'
              ? 'bg-blue-600 text-white shadow-sm'
              : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
          }`}
        >
          <ShieldCheck className="w-4 h-4" />
          Specialist Mappings ({mappings.filter(m => m.is_active).length} Active)
        </button>

        <button
          onClick={() => setActiveTab('leaves')}
          className={`px-4 py-2.5 rounded-xl text-xs font-bold transition flex items-center gap-2 ${
            activeTab === 'leaves'
              ? 'bg-blue-600 text-white shadow-sm'
              : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
          }`}
        >
          <Clock className="w-4 h-4" />
          Specialist Leave Approvals ({leaves.filter(l => l.status === 'Pending').length} Pending)
        </button>

        <button
          onClick={() => setActiveTab('transfers')}
          className={`px-4 py-2.5 rounded-xl text-xs font-bold transition flex items-center gap-2 ${
            activeTab === 'transfers'
              ? 'bg-blue-600 text-white shadow-sm'
              : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
          }`}
        >
          <ArrowRightLeft className="w-4 h-4" />
          Patient Transfer Approvals ({transfers.filter(t => t.status === 'Pending').length} Pending)
        </button>

        <button
          onClick={() => setActiveTab('meetings')}
          className={`px-4 py-2.5 rounded-xl text-xs font-bold transition flex items-center gap-2 ${
            activeTab === 'meetings'
              ? 'bg-blue-600 text-white shadow-sm'
              : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
          }`}
        >
          <MessageSquare className="w-4 h-4" />
          Multi-Disciplinary Conferences ({meetings.length})
        </button>

        <button
          onClick={() => setActiveTab('promotions')}
          className={`px-4 py-2.5 rounded-xl text-xs font-bold transition flex items-center gap-2 ${
            activeTab === 'promotions'
              ? 'bg-blue-600 text-white shadow-sm'
              : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
          }`}
        >
          <Award className="w-4 h-4" />
          Staff Promotions ({promotions.length})
        </button>
      </div>

      {/* ------------------------------------------------------------- */}
      {/* TAB 1: DEPARTMENTS & HODs */}
      {/* ------------------------------------------------------------- */}
      {activeTab === 'departments' && (
        <div className="space-y-4">
          {/* Subheader / Action bar */}
          <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-white p-4 rounded-2xl border border-slate-200/80 shadow-2xs">
            <div className="flex items-center gap-3">
              <div className="w-10 h-10 rounded-xl bg-blue-50 border border-blue-100 flex items-center justify-center text-blue-600 font-black shrink-0">
                <Building2 className="w-5 h-5" />
              </div>
              <div>
                <h3 className="text-sm font-extrabold text-slate-900">
                  Active Clinical Departments ({departments.length})
                </h3>
                <p className="text-2xs text-slate-500">
                  Manage medical divisions, designate Heads of Department (HODs), and configure clinical service units
                </p>
              </div>
            </div>
            <button
              type="button"
              onClick={handleOpenAddDept}
              className="px-3.5 py-2 bg-[#005af5] hover:bg-blue-700 text-white rounded-xl text-xs font-bold shadow-xs hover:shadow transition flex items-center justify-center gap-1.5 active:scale-95 shrink-0"
            >
              <Plus className="w-3.5 h-3.5" />
              + Add Department
            </button>
          </div>

          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            {departments.map(dept => {
              const specialists = staffList.filter(s => s.primary_department_id === dept.id);
              const isActive = dept.is_active !== false;

              return (
                <div 
                  key={dept.id} 
                  className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs hover:shadow-xs transition flex flex-col justify-between space-y-4"
                >
                  <div className="space-y-3">
                    {/* Top Row: Code Badge + Active Status + Quick Edit/Delete */}
                    <div className="flex items-center justify-between gap-2">
                      <div className="flex items-center gap-2">
                        <span className="font-mono text-3xs font-extrabold uppercase px-2 py-0.5 bg-blue-50 text-blue-700 rounded border border-blue-200">
                          {dept.code}
                        </span>
                        {isActive ? (
                          <span className="inline-flex items-center gap-1 text-[11px] font-bold text-emerald-600 bg-emerald-50 px-2 py-0.5 rounded-full border border-emerald-200">
                            <span className="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse" />
                            Active
                          </span>
                        ) : (
                          <span className="inline-flex items-center gap-1 text-[11px] font-bold text-slate-500 bg-slate-100 px-2 py-0.5 rounded-full border border-slate-200">
                            <span className="w-1.5 h-1.5 rounded-full bg-slate-400" />
                            Inactive
                          </span>
                        )}
                      </div>

                      {/* Top Quick Actions */}
                      <div className="flex items-center gap-1">
                        <button
                          type="button"
                          onClick={() => handleOpenEditDept(dept)}
                          className="p-1.5 text-slate-400 hover:text-blue-600 hover:bg-blue-50 rounded-lg transition"
                          title="Edit Department"
                        >
                          <Edit2 className="w-3.5 h-3.5" />
                        </button>
                        <button
                          type="button"
                          onClick={() => {
                            setDeleteDeptError(null);
                            setDeletingDept(dept);
                          }}
                          className="p-1.5 text-slate-400 hover:text-red-600 hover:bg-red-50 rounded-lg transition"
                          title="Delete Department"
                        >
                          <Trash2 className="w-3.5 h-3.5" />
                        </button>
                      </div>
                    </div>

                    {/* Department Name & Description */}
                    <div>
                      <h3 className="font-extrabold text-slate-900 text-base leading-snug">{dept.name}</h3>
                      <p className="text-3xs text-slate-500 mt-1 line-clamp-2 leading-relaxed">
                        {dept.description || 'No description provided.'}
                      </p>
                    </div>

                    {/* HOD Card */}
                    <div className="p-3 bg-slate-50/80 rounded-xl border border-slate-100 space-y-1 text-xs">
                      <span className="text-3xs uppercase font-extrabold text-slate-400 tracking-wider">
                        Head of Department (HOD)
                      </span>
                      <p className="font-bold text-slate-800 flex items-center gap-1.5">
                        <ShieldCheck className="w-3.5 h-3.5 text-blue-600 shrink-0" />
                        {dept.hod_name || 'Unassigned'}
                      </p>
                    </div>

                    {/* Active Specialists */}
                    <div className="space-y-1.5 pt-1 border-t border-slate-100">
                      <div className="flex items-center justify-between text-3xs uppercase font-extrabold text-slate-400">
                        <span>Active Specialists</span>
                        <span>({specialists.length})</span>
                      </div>
                      <div className="flex flex-wrap gap-1 min-h-[22px]">
                        {specialists.length > 0 ? (
                          specialists.map(s => (
                            <span 
                              key={s.id} 
                              className="px-2 py-0.5 bg-slate-100 text-slate-700 text-3xs font-semibold rounded border border-slate-200/60"
                            >
                              {s.full_name}
                            </span>
                          ))
                        ) : (
                          <span className="text-3xs italic text-slate-400">No specialists currently assigned</span>
                        )}
                      </div>
                    </div>

                    {/* Assigned Department Roles */}
                    <div className="space-y-1.5 pt-1 border-t border-slate-100">
                      <div className="flex items-center justify-between text-3xs uppercase font-extrabold text-slate-400">
                        <span>Assigned Department Roles</span>
                        <span>({(dept.roles || []).length})</span>
                      </div>
                      <div className="flex flex-wrap gap-1 min-h-[22px]">
                        {(dept.roles && dept.roles.length > 0) ? (
                          dept.roles.map((rName, rIdx) => (
                            <span 
                              key={rIdx} 
                              className="px-2 py-0.5 bg-blue-50 text-blue-700 text-3xs font-bold rounded border border-blue-200"
                            >
                              {rName}
                            </span>
                          ))
                        ) : (
                          <span className="text-3xs italic text-slate-400">No roles mapped yet</span>
                        )}
                      </div>
                    </div>
                  </div>

                  {/* Card Actions Footer */}
                  <div className="pt-3 border-t border-slate-100 flex items-center justify-between gap-2">
                    <button
                      type="button"
                      onClick={() => handleOpenEditDept(dept)}
                      className="flex-1 flex items-center justify-center gap-1.5 py-2 px-3 rounded-xl border border-slate-200 bg-white hover:bg-blue-50 hover:border-blue-200 hover:text-blue-600 text-slate-700 text-xs font-bold transition shadow-2xs"
                    >
                      <Edit2 className="w-3.5 h-3.5" />
                      Edit Department
                    </button>
                    <button
                      type="button"
                      onClick={() => {
                        setDeleteDeptError(null);
                        setDeletingDept(dept);
                      }}
                      className="flex items-center justify-center gap-1.5 py-2 px-3 rounded-xl border border-slate-200 bg-white hover:bg-red-50 hover:border-red-200 hover:text-red-600 text-slate-600 text-xs font-bold transition shadow-2xs"
                    >
                      <Trash2 className="w-3.5 h-3.5" />
                      Delete
                    </button>
                  </div>
                </div>
              );
            })}
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* TAB 1B: SPECIALIST-TO-DEPARTMENT MAPPINGS */}
      {/* ------------------------------------------------------------- */}
      {activeTab === 'mappings' && (
        <div className="space-y-4">
          <div className="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-2xs flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div className="flex items-center gap-3">
              <div className="w-10 h-10 rounded-xl bg-indigo-50 border border-indigo-100 flex items-center justify-center text-indigo-600 font-black shrink-0">
                <ShieldCheck className="w-5 h-5" />
              </div>
              <div>
                <h3 className="text-sm font-extrabold text-slate-900">
                  Specialist-to-Department Mappings ({mappings.filter(m => m.is_active).length} Active Mappings)
                </h3>
                <p className="text-2xs text-slate-500">
                  Many-to-many allocations: Configure which departmental workspaces each clinician can access, author reports in, and view analytics for.
                </p>
              </div>
            </div>
            <button
              type="button"
              onClick={() => setShowAddMappingModal(true)}
              className="px-3.5 py-2 bg-[#005af5] hover:bg-blue-700 text-white rounded-xl text-xs font-bold shadow-xs transition flex items-center justify-center gap-1.5 shrink-0"
            >
              <Plus className="w-3.5 h-3.5" />
              Assign Department
            </button>
          </div>

          <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
            <table className="w-full text-left text-xs">
              <thead className="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200">
                <tr>
                  <th className="px-5 py-3.5">Specialist Clinician</th>
                  <th className="px-5 py-3.5">Designation</th>
                  <th className="px-5 py-3.5">Mapped Departments &amp; Permissions</th>
                  <th className="px-5 py-3.5 text-right">Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {staffList.map((stf) => {
                  const staffMappings = mappings.filter((m) => Number(m.staff_id) === Number(stf.id));
                  return (
                    <tr key={stf.id} className="hover:bg-slate-50/50">
                      <td className="px-5 py-3.5">
                        <div className="font-bold text-slate-900">{stf.full_name}</div>
                        <div className="text-3xs text-slate-400 font-mono">{stf.email} · Staff #{stf.id}</div>
                      </td>
                      <td className="px-5 py-3.5 text-slate-600 font-medium">
                        {stf.designation || 'Specialist'}
                      </td>
                      <td className="px-5 py-3.5">
                        {staffMappings.length === 0 ? (
                          <span className="text-3xs text-amber-600 italic">No departments mapped</span>
                        ) : (
                          <div className="flex flex-wrap gap-1.5">
                            {staffMappings.map((m) => (
                              <div
                                key={m.id}
                                className={`px-2.5 py-1 rounded-xl text-3xs font-bold border flex items-center gap-1.5 ${
                                  !m.is_active
                                    ? 'bg-slate-100 text-slate-400 border-slate-200 line-through'
                                    : m.is_primary
                                    ? 'bg-blue-50 text-blue-700 border-blue-200'
                                    : 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                }`}
                              >
                                <span>{m.department_name || `Dept #${m.department_id}`}</span>
                                {m.is_primary && (
                                  <span className="px-1 py-0.2 rounded bg-blue-200 text-blue-800 text-[9px] font-black uppercase">
                                    Primary
                                  </span>
                                )}
                                {m.is_department_hod && (
                                  <span className="px-1 py-0.2 rounded bg-amber-200 text-amber-900 text-[9px] font-black uppercase">
                                    HOD
                                  </span>
                                )}
                                {!m.is_active && (
                                  <span className="px-1 py-0.2 rounded bg-slate-200 text-slate-600 text-[9px] font-black uppercase">
                                    Deactivated
                                  </span>
                                )}
                                {m.is_active ? (
                                  <button
                                    type="button"
                                    title="Deactivate mapping (preserves historical data)"
                                    onClick={() => handleDeactivateMapping(m)}
                                    className="ml-1 text-slate-400 hover:text-rose-600"
                                  >
                                    ✕
                                  </button>
                                ) : (
                                  <button
                                    type="button"
                                    title="Reactivate mapping"
                                    onClick={() =>
                                      assignSpecialistToDepartment({
                                        staff_id: m.staff_id,
                                        department_id: m.department_id,
                                        department_name: m.department_name,
                                        actor_name: role,
                                        actor_role: role
                                      }).then(() => loadSpecialistDepartmentMappings().then(setMappings))
                                    }
                                    className="ml-1 text-blue-600 font-bold hover:underline"
                                  >
                                    Reactivate
                                  </button>
                                )}
                              </div>
                            ))}
                          </div>
                        )}
                      </td>
                      <td className="px-5 py-3.5 text-right">
                        <button
                          type="button"
                          onClick={() => {
                            setNewMappingForm((prev) => ({
                              ...prev,
                              staff_id: stf.id
                            }));
                            setShowAddMappingModal(true);
                          }}
                          className="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-2xs font-bold transition inline-flex items-center gap-1"
                        >
                          <Plus className="w-3 h-3" /> Map Dept
                        </button>
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* TAB 2: SPECIALIST LEAVE REQUESTS */}
      {/* ------------------------------------------------------------- */}
      {activeTab === 'leaves' && (
        <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
          <div className="p-4 border-b border-slate-100 flex items-center justify-between">
            <h3 className="font-extrabold text-sm text-slate-900">Specialist Clinical Leave Applications</h3>
            <span className="text-2xs font-bold text-slate-400">
              {leaves.filter(l => l.status === 'Pending').length} Pending Review
            </span>
          </div>

          <table className="w-full text-left text-xs">
            <thead className="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200">
              <tr>
                <th className="px-5 py-3.5">Specialist</th>
                <th className="px-5 py-3.5">Department</th>
                <th className="px-5 py-3.5">Date Range</th>
                <th className="px-5 py-3.5">Leave Type</th>
                <th className="px-5 py-3.5">Reason</th>
                <th className="px-5 py-3.5">Status</th>
                <th className="px-5 py-3.5 text-right">Decision</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {leaves.length === 0 ? (
                <tr>
                  <td colSpan={7} className="px-5 py-8 text-center text-slate-400">
                    <Clock className="w-8 h-8 mx-auto mb-2 opacity-40" />
                    <p className="font-semibold text-xs">No clinical leave applications found</p>
                  </td>
                </tr>
              ) : (
                leaves.map((l) => {
                  const matchingStaff = staffList.find(
                    (s) => s.full_name === l.staff_name || s.id === (l as any).staff_id
                  );
                  const affectedSessions = matchingStaff
                    ? sessions.filter(
                        (s) =>
                          Number(s.staff_id) === Number(matchingStaff.id) &&
                          s.scheduled_date >= l.start_date &&
                          s.scheduled_date <= l.end_date &&
                          s.status !== 'completed' &&
                          s.status !== 'cancelled'
                      )
                    : [];

                  return (
                    <tr key={l.id} className="hover:bg-slate-50/50">
                      <td className="px-5 py-3.5 font-bold text-slate-900">{l.staff_name}</td>
                      <td className="px-5 py-3.5 text-slate-600">{l.department || 'Physiotherapy'}</td>
                      <td className="px-5 py-3.5 font-mono text-slate-700">
                        {l.start_date} to {l.end_date}
                        {affectedSessions.length > 0 && (
                          <div className="mt-1">
                            <span className="px-2 py-0.5 rounded-full bg-rose-100 text-rose-800 text-[9px] font-black uppercase">
                              ⚠️ {affectedSessions.length} Session(s) Affected
                            </span>
                          </div>
                        )}
                      </td>
                      <td className="px-5 py-3.5">
                        <span className="px-2 py-0.5 bg-blue-50 text-blue-700 text-3xs font-bold rounded">
                          {l.leave_type}
                        </span>
                      </td>
                      <td className="px-5 py-3.5 text-slate-600 max-w-xs">{l.reason}</td>
                      <td className="px-5 py-3.5">
                        <span
                          className={`px-2.5 py-1 rounded-lg text-3xs font-extrabold ${
                            l.status === 'Approved'
                              ? 'bg-emerald-100 text-emerald-800'
                              : l.status === 'Rejected'
                              ? 'bg-rose-100 text-rose-800'
                              : 'bg-amber-100 text-amber-800'
                          }`}
                        >
                          {l.status}
                        </span>
                      </td>
                      <td className="px-5 py-3.5 text-right">
                        <div className="flex items-center justify-end gap-2">
                          {l.status === 'Pending' ? (
                            <>
                              <button
                                onClick={() => handleLeaveAction(l.id, 'Approved')}
                                className="px-2.5 py-1 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-2xs font-bold transition"
                              >
                                Approve
                              </button>
                              <button
                                onClick={() => handleLeaveAction(l.id, 'Rejected')}
                                className="px-2.5 py-1 bg-rose-600 hover:bg-rose-700 text-white rounded-lg text-2xs font-bold transition"
                              >
                                Reject
                              </button>
                            </>
                          ) : (
                            affectedSessions.length > 0 && (
                              <button
                                type="button"
                                onClick={() => setReassignModalSession(affectedSessions[0])}
                                className="px-2.5 py-1 bg-amber-500 hover:bg-amber-600 text-white rounded-lg text-2xs font-black shadow-xs transition flex items-center gap-1"
                              >
                                <ArrowRightLeft className="w-3 h-3" /> Reassign
                              </button>
                            )
                          )}
                        </div>
                      </td>
                    </tr>
                  );
                })
              )}
            </tbody>
          </table>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* TAB 3: PATIENT TRANSFER APPROVALS */}
      {/* ------------------------------------------------------------- */}
      {activeTab === 'transfers' && (
        <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
          <div className="p-4 border-b border-slate-100 flex items-center justify-between">
            <h3 className="font-extrabold text-sm text-slate-900">Inter-Specialist Patient Transfer Applications</h3>
            <span className="text-2xs font-bold text-slate-400">
              {transfers.filter(t => t.status === 'Pending').length} Pending
            </span>
          </div>

          <table className="w-full text-left text-xs">
            <thead className="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200">
              <tr>
                <th className="px-5 py-3.5">Athlete / Patient</th>
                <th className="px-5 py-3.5">From Specialist</th>
                <th className="px-5 py-3.5">To Specialist</th>
                <th className="px-5 py-3.5">Clinical Justification</th>
                <th className="px-5 py-3.5">Status</th>
                <th className="px-5 py-3.5 text-right">Decision</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {transfers.length === 0 ? (
                <tr>
                  <td colSpan={6} className="px-5 py-8 text-center text-slate-400">
                    <ArrowRightLeft className="w-8 h-8 mx-auto mb-2 opacity-40" />
                    <p className="font-semibold text-xs">No inter-specialist transfer applications pending</p>
                  </td>
                </tr>
              ) : (
                transfers.map(t => (
                  <tr key={t.id} className="hover:bg-slate-50/50">
                    <td className="px-5 py-3.5 font-bold text-slate-900">{t.athlete_name}</td>
                    <td className="px-5 py-3.5 text-slate-700">{t.from_specialist}</td>
                    <td className="px-5 py-3.5 font-bold text-blue-600">{t.to_specialist}</td>
                    <td className="px-5 py-3.5 text-slate-600 max-w-sm">{t.reason}</td>
                    <td className="px-5 py-3.5">
                      <span className={`px-2.5 py-1 rounded-lg text-3xs font-extrabold ${
                        t.status === 'Approved' ? 'bg-emerald-100 text-emerald-800' :
                        t.status === 'Rejected' ? 'bg-rose-100 text-rose-800' :
                        'bg-amber-100 text-amber-800'
                      }`}>
                        {t.status}
                      </span>
                    </td>
                    <td className="px-5 py-3.5 text-right">
                      {t.status === 'Pending' ? (
                        <div className="flex items-center justify-end gap-2">
                          <button
                            onClick={() => handleTransferAction(t.id, 'Approved')}
                            className="px-2.5 py-1 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-2xs font-bold transition"
                          >
                            Approve Transfer
                          </button>
                          <button
                            onClick={() => handleTransferAction(t.id, 'Rejected')}
                            className="px-2.5 py-1 bg-rose-600 hover:bg-rose-700 text-white rounded-lg text-2xs font-bold transition"
                          >
                            Decline
                          </button>
                        </div>
                      ) : (
                        <span className="text-3xs text-slate-400 italic">Completed</span>
                      )}
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* TAB 4: CASE CONFERENCES & MEETINGS */}
      {/* ------------------------------------------------------------- */}
      {activeTab === 'meetings' && (
        <div className="space-y-4">
          <div className="flex items-center justify-between">
            <h3 className="font-extrabold text-sm text-slate-900">Multi-Disciplinary Case Conferences</h3>
            <button
              onClick={() => setShowMeetingModal(true)}
              className="px-3.5 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-1"
            >
              <Plus className="w-3.5 h-3.5" /> Schedule Conference
            </button>
          </div>

          {meetings.length === 0 ? (
            <div className="p-8 text-center bg-slate-50/50 rounded-xl border border-dashed border-slate-200">
              <Calendar className="w-8 h-8 text-slate-300 mx-auto mb-2" />
              <p className="text-xs font-semibold text-slate-500">No multidisciplinary case conferences scheduled</p>
            </div>
          ) : (
            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              {meetings.map(m => (
                <div key={m.id} className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs space-y-3">
                  <div className="flex items-center justify-between">
                    <span className="font-mono text-2xs font-bold text-blue-600">{m.meeting_at}</span>
                    <span className="px-2 py-0.5 bg-slate-100 text-slate-700 text-3xs font-semibold rounded">
                      Host: {m.host_name}
                    </span>
                  </div>

                  <h4 className="font-extrabold text-slate-900 text-base">{m.title}</h4>
                  <p className="text-2xs text-slate-500 font-semibold">{m.location}</p>

                  <div className="flex flex-wrap gap-1.5 pt-1">
                    {m.departments.map((d, i) => (
                      <span key={i} className="px-2 py-0.5 bg-blue-50 text-blue-700 text-3xs font-bold rounded-lg border border-blue-200">
                        {d}
                      </span>
                    ))}
                  </div>

                  <p className="text-xs text-slate-600 bg-slate-50 p-3 rounded-xl border border-slate-200">
                    {m.notes}
                  </p>
                </div>
              ))}
            </div>
          )}
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* TAB 5: STAFF PROMOTIONS */}
      {/* ------------------------------------------------------------- */}
      {activeTab === 'promotions' && (
        <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden p-5 space-y-4">
          <div className="flex items-center justify-between border-b border-slate-100 pb-3">
            <div>
              <h3 className="font-extrabold text-sm text-slate-900">Staff Appraisals & Promotion Recommendations</h3>
              <p className="text-3xs text-slate-400">Formal career progression submissions sent to Executive Director for approval</p>
            </div>
            <button
              onClick={() => setShowPromotionModal(true)}
              className="px-3.5 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-1"
            >
              <Plus className="w-3.5 h-3.5" /> Submit Promotion
            </button>
          </div>

          <table className="w-full text-left text-xs">
            <thead className="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200">
              <tr>
                <th className="p-3">Staff Member</th>
                <th className="p-3">Current Role</th>
                <th className="p-3">Proposed Designation</th>
                <th className="p-3">Proposed Salary</th>
                <th className="p-3">Appraisal Justification</th>
                <th className="p-3">Status</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {promotions.length === 0 ? (
                <tr>
                  <td colSpan={6} className="p-8 text-center text-slate-400">
                    <Award className="w-8 h-8 mx-auto mb-2 opacity-40" />
                    <p className="font-semibold text-xs">No promotion recommendations submitted</p>
                  </td>
                </tr>
              ) : (
                promotions.map(p => (
                  <tr key={p.id} className="hover:bg-slate-50/50">
                    <td className="p-3 font-bold text-slate-900">{p.staff_name}</td>
                    <td className="p-3 text-slate-600">{p.current_designation}</td>
                    <td className="p-3 font-bold text-blue-600">{p.proposed_designation}</td>
                    <td className="p-3 font-mono font-bold text-slate-900">₹{p.proposed_salary.toLocaleString()}</td>
                    <td className="p-3 text-slate-600 max-w-sm">{p.reason}</td>
                    <td className="p-3">
                      <span className="px-2.5 py-1 bg-amber-100 text-amber-800 text-3xs font-extrabold rounded-lg">
                        {p.status}
                      </span>
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* MODAL 1: SCHEDULE CASE CONFERENCE */}
      {/* ------------------------------------------------------------- */}
      {showMeetingModal && (
        <div className="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl space-y-4 animate-in zoom-in-95 duration-200">
            <div className="flex items-center justify-between border-b border-slate-100 pb-3">
              <h3 className="font-extrabold text-sm text-slate-900 flex items-center gap-2">
                <Calendar className="w-4 h-4 text-blue-600" />
                Schedule Multi-Disciplinary Case Conference
              </h3>
              <button onClick={() => setShowMeetingModal(false)} className="text-slate-400 hover:text-slate-600">
                <X className="w-5 h-5" />
              </button>
            </div>

            <form onSubmit={handleCreateMeeting} className="space-y-3 text-xs">
              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Conference Title / Case Topic</label>
                <input
                  type="text"
                  required
                  placeholder="e.g. Return-to-Play Multidisciplinary Sync"
                  value={meetingForm.title}
                  onChange={(e) => setMeetingForm({ ...meetingForm, title: e.target.value })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold"
                />
              </div>

              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Date & Time</label>
                <input
                  type="text"
                  value={meetingForm.meeting_at}
                  onChange={(e) => setMeetingForm({ ...meetingForm, meeting_at: e.target.value })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-mono"
                />
              </div>

              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Venue / Room</label>
                <input
                  type="text"
                  value={meetingForm.location}
                  onChange={(e) => setMeetingForm({ ...meetingForm, location: e.target.value })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl"
                />
              </div>

              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Clinical Discussion Points & Agenda</label>
                <textarea
                  rows={3}
                  value={meetingForm.notes}
                  onChange={(e) => setMeetingForm({ ...meetingForm, notes: e.target.value })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl"
                />
              </div>

              <div className="flex justify-end gap-2 pt-2">
                <button
                  type="button"
                  onClick={() => setShowMeetingModal(false)}
                  className="px-4 py-2 bg-slate-100 text-slate-700 text-xs font-bold rounded-xl"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="px-4 py-2 bg-blue-600 text-white text-xs font-bold rounded-xl hover:bg-blue-700"
                >
                  Schedule Conference
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* MODAL 2: SUBMIT PROMOTION */}
      {/* ------------------------------------------------------------- */}
      {showPromotionModal && (
        <div className="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl space-y-4 animate-in zoom-in-95 duration-200">
            <div className="flex items-center justify-between border-b border-slate-100 pb-3">
              <h3 className="font-extrabold text-sm text-slate-900 flex items-center gap-2">
                <Award className="w-4 h-4 text-blue-600" />
                Submit Staff Promotion Recommendation
              </h3>
              <button onClick={() => setShowPromotionModal(false)} className="text-slate-400 hover:text-slate-600">
                <X className="w-5 h-5" />
              </button>
            </div>

            <form onSubmit={handleCreatePromotion} className="space-y-3 text-xs">
              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Staff Member</label>
                <select
                  value={promoForm.staff_id}
                  onChange={(e) => setPromoForm({ ...promoForm, staff_id: Number(e.target.value) })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold"
                >
                  {DEMO_STAFF.map(s => (
                    <option key={s.id} value={s.id}>{s.full_name} ({s.designation})</option>
                  ))}
                </select>
              </div>

              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Proposed Designation</label>
                <input
                  type="text"
                  required
                  placeholder="e.g. Lead Clinical Specialist & HOD"
                  value={promoForm.proposed_designation}
                  onChange={(e) => setPromoForm({ ...promoForm, proposed_designation: e.target.value })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold"
                />
              </div>

              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Proposed Monthly Salary (₹)</label>
                <input
                  type="number"
                  placeholder="e.g. 105000"
                  value={promoForm.proposed_salary}
                  onChange={(e) => setPromoForm({ ...promoForm, proposed_salary: e.target.value })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-mono font-bold"
                />
              </div>

              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Appraisal Justification / Merits</label>
                <textarea
                  rows={3}
                  required
                  placeholder="Clinical outcomes, research contributions, intern mentoring track record..."
                  value={promoForm.reason}
                  onChange={(e) => setPromoForm({ ...promoForm, reason: e.target.value })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl"
                />
              </div>

              <div className="flex justify-end gap-2 pt-2">
                <button
                  type="button"
                  onClick={() => setShowPromotionModal(false)}
                  className="px-4 py-2 bg-slate-100 text-slate-700 text-xs font-bold rounded-xl"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="px-4 py-2 bg-blue-600 text-white text-xs font-bold rounded-xl hover:bg-blue-700 shadow-sm"
                >
                  Submit to Director
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* MODAL: EDIT DEPARTMENT */}
      {/* ------------------------------------------------------------- */}
      {editingDept && (
        <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl border border-slate-100 animate-scale-up">
            <div className="flex items-center justify-between pb-4 border-b border-slate-100">
              <div className="flex items-center gap-2.5">
                <div className="w-9 h-9 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center font-bold">
                  <Edit2 className="w-4 h-4" />
                </div>
                <div>
                  <h3 className="font-extrabold text-base text-slate-900">Edit Department</h3>
                  <p className="text-2xs text-slate-400 font-mono">ID #{editingDept.id} • {editingDept.code}</p>
                </div>
              </div>
              <button
                type="button"
                onClick={() => setEditingDept(null)}
                className="p-1.5 text-slate-400 hover:text-slate-700 hover:bg-slate-100 rounded-xl transition"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            {editDeptError && (
              <div className="mt-4 p-3 bg-red-50 border border-red-200 text-red-700 rounded-xl text-xs font-semibold flex items-center gap-2">
                <AlertTriangle className="w-4 h-4 shrink-0 text-red-500" />
                <span>{editDeptError}</span>
              </div>
            )}

            <form onSubmit={handleSaveEditDept} className="space-y-4 mt-4">
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label className="block text-3xs font-extrabold uppercase text-slate-400 mb-1">
                    Department Code *
                  </label>
                  <input
                    type="text"
                    required
                    value={editDeptForm.code}
                    onChange={e => setEditDeptForm({ ...editDeptForm, code: e.target.value.toUpperCase() })}
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-mono font-bold focus:outline-none focus:ring-2 focus:ring-blue-500 uppercase"
                    placeholder="e.g. PHYSIO"
                  />
                  <p className="text-[10px] text-slate-400 mt-0.5">Short unique identifier code</p>
                </div>

                <div>
                  <label className="block text-3xs font-extrabold uppercase text-slate-400 mb-1">
                    Status
                  </label>
                  <select
                    value={editDeptForm.is_active ? 'active' : 'inactive'}
                    onChange={e => setEditDeptForm({ ...editDeptForm, is_active: e.target.value === 'active' })}
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-bold focus:outline-none focus:ring-2 focus:ring-blue-500"
                  >
                    <option value="active">Active Division</option>
                    <option value="inactive">Inactive / Archived</option>
                  </select>
                </div>
              </div>

              <div>
                <label className="block text-3xs font-extrabold uppercase text-slate-400 mb-1">
                  Department Name *
                </label>
                <input
                  type="text"
                  required
                  value={editDeptForm.name}
                  onChange={e => setEditDeptForm({ ...editDeptForm, name: e.target.value })}
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-bold focus:outline-none focus:ring-2 focus:ring-blue-500"
                  placeholder="e.g. Physiotherapy & Rehabilitation"
                />
              </div>

              {/* Head of Department Dropdown */}
              <div>
                <div className="flex items-center justify-between mb-1">
                  <label className="block text-3xs font-extrabold uppercase text-slate-400">
                    Head of Department (HOD) *
                  </label>
                  <button
                    type="button"
                    onClick={() => setIsCustomEditHod(!isCustomEditHod)}
                    className="text-[11px] font-bold text-blue-600 hover:text-blue-800 transition"
                  >
                    {isCustomEditHod ? '← Choose from Staff List' : '+ Enter Custom HOD'}
                  </button>
                </div>

                {isCustomEditHod ? (
                  <div className="space-y-1">
                    <input
                      type="text"
                      required
                      value={editDeptForm.hod_name}
                      onChange={e => setEditDeptForm({ ...editDeptForm, hod_name: e.target.value })}
                      className="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-xs font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white shadow-2xs"
                      placeholder="e.g. Dr. Sunita Cardio"
                      autoFocus
                    />
                    <p className="text-[10px] text-slate-400">Type custom clinician or director name</p>
                  </div>
                ) : (
                  <div className="relative">
                    <select
                      required
                      value={editDeptForm.hod_name}
                      onChange={e => {
                        if (e.target.value === '__custom__') {
                          setIsCustomEditHod(true);
                        } else {
                          setEditDeptForm({ ...editDeptForm, hod_name: e.target.value });
                        }
                      }}
                      className="w-full px-3 py-2.5 bg-white border border-slate-200 rounded-xl text-xs font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-blue-500 shadow-2xs appearance-none cursor-pointer pr-10"
                    >
                      <option value="">-- Select Head of Department --</option>
                      
                      {/* Show current HOD if not already in the list */}
                      {editDeptForm.hod_name && !allHodCandidateNames.includes(editDeptForm.hod_name.trim().toLowerCase()) && (
                        <option value={editDeptForm.hod_name}>
                          Current: {editDeptForm.hod_name}
                        </option>
                      )}

                      <optgroup label="Clinical Specialists & Department Heads">
                        {hodSpecialists.map(c => (
                          <option key={c.name} value={c.name}>
                            {c.name} — {c.subtitle}
                          </option>
                        ))}
                      </optgroup>

                      {hodOtherStaff.length > 0 && (
                        <optgroup label="Staff & Facility Leadership">
                          {hodOtherStaff.map(c => (
                            <option key={c.name} value={c.name}>
                              {c.name} — {c.subtitle}
                            </option>
                          ))}
                        </optgroup>
                      )}

                      <option value="__custom__">✏️ Enter custom / new HOD name...</option>
                    </select>
                    <div className="pointer-events-none absolute inset-y-0 right-0 flex items-center px-3 text-slate-500">
                      <ChevronDown className="w-4 h-4" />
                    </div>
                  </div>
                )}
                <p className="text-[10px] text-slate-400 mt-0.5">Primary clinical director or head specialist</p>
              </div>

              <div>
                <label className="block text-3xs font-extrabold uppercase text-slate-400 mb-1">
                  Department Description / Scope
                </label>
                <textarea
                  rows={3}
                  value={editDeptForm.description}
                  onChange={e => setEditDeptForm({ ...editDeptForm, description: e.target.value })}
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-medium focus:outline-none focus:ring-2 focus:ring-blue-500 resize-none"
                  placeholder="Clinical objectives, scope of practice, and mandate..."
                />
              </div>

              {/* Assigned Roles Section */}
              <div>
                <label className="block text-3xs font-extrabold uppercase text-slate-400 mb-1.5">
                  Assigned Department Roles (Click to Select / Deselect)
                </label>
                <div className="flex flex-wrap gap-1.5 mb-2 max-h-32 overflow-y-auto p-2.5 bg-slate-50 rounded-xl border border-slate-200">
                  {rolesList.map(r => {
                    const rName = r.label || r.id;
                    const isSelected = editDeptForm.roles.includes(rName);
                    return (
                      <button
                        key={r.id}
                        type="button"
                        onClick={() => {
                          const exists = editDeptForm.roles.includes(rName);
                          setEditDeptForm({
                            ...editDeptForm,
                            roles: exists
                              ? editDeptForm.roles.filter(rn => rn !== rName)
                              : [...editDeptForm.roles, rName]
                          });
                        }}
                        className={`px-2.5 py-1 rounded-lg text-2xs font-bold transition flex items-center gap-1 ${
                          isSelected
                            ? 'bg-blue-600 text-white shadow-2xs'
                            : 'bg-white text-slate-600 border border-slate-200 hover:border-blue-300'
                        }`}
                      >
                        {isSelected && <Check className="w-3 h-3" />}
                        <span>{rName}</span>
                      </button>
                    );
                  })}
                </div>

                {/* Quick Add Custom Role */}
                <div className="flex gap-2">
                  <input
                    type="text"
                    placeholder="Type new role to assign to this department..."
                    value={quickRoleInput}
                    onChange={e => setQuickRoleInput(e.target.value)}
                    onKeyDown={e => {
                      if (e.key === 'Enter') {
                        e.preventDefault();
                        const val = quickRoleInput.trim();
                        if (val && !editDeptForm.roles.includes(val)) {
                          setEditDeptForm({
                            ...editDeptForm,
                            roles: [...editDeptForm.roles, val]
                          });
                          setQuickRoleInput('');
                        }
                      }
                    }}
                    className="flex-1 px-3 py-1.5 border border-slate-200 rounded-xl text-xs font-semibold focus:outline-none focus:ring-2 focus:ring-blue-500"
                  />
                  <button
                    type="button"
                    onClick={() => {
                      const val = quickRoleInput.trim();
                      if (val && !editDeptForm.roles.includes(val)) {
                        setEditDeptForm({
                          ...editDeptForm,
                          roles: [...editDeptForm.roles, val]
                        });
                        setQuickRoleInput('');
                      }
                    }}
                    className="px-3.5 py-1.5 bg-slate-800 text-white rounded-xl text-xs font-bold hover:bg-slate-700 transition"
                  >
                    + Assign
                  </button>
                </div>
              </div>

              <div className="flex items-center justify-end gap-2.5 pt-4 border-t border-slate-100">
                <button
                  type="button"
                  onClick={() => setEditingDept(null)}
                  className="px-4 py-2 border border-slate-200 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-50 transition"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="px-5 py-2 bg-[#005af5] hover:bg-blue-700 text-white rounded-xl text-xs font-bold shadow-sm transition"
                >
                  Save Changes
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* MODAL: DELETE DEPARTMENT */}
      {/* ------------------------------------------------------------- */}
      {deletingDept && (
        <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl border border-slate-100 animate-scale-up">
            <div className="flex items-center gap-3 text-red-600 mb-3">
              <div className="w-10 h-10 rounded-2xl bg-red-50 flex items-center justify-center border border-red-100">
                <AlertTriangle className="w-5 h-5 text-red-600" />
              </div>
              <div>
                <h3 className="font-extrabold text-base text-slate-900">Delete Department</h3>
                <p className="text-2xs text-slate-400">Irreversible administrative action</p>
              </div>
            </div>

            <p className="text-xs text-slate-600 mt-2">
              Are you sure you want to permanently delete the department:
            </p>

            <div className="my-3 p-3 bg-red-50/60 rounded-xl border border-red-100 space-y-1">
              <p className="text-xs font-black text-slate-900">{deletingDept.name}</p>
              <div className="flex items-center gap-2 text-2xs text-slate-500">
                <span className="font-mono font-bold text-red-700 bg-red-100/80 px-1.5 py-0.5 rounded">
                  {deletingDept.code}
                </span>
                <span>• HOD: {deletingDept.hod_name || 'None'}</span>
              </div>
            </div>

            <p className="text-2xs text-slate-500 leading-relaxed">
              Active staff members and historical records mapped to this department code may require manual reassignment.
            </p>

            {deleteDeptError && (
              <div className="mt-3 p-2.5 bg-red-100 text-red-800 rounded-xl text-xs font-bold">
                {deleteDeptError}
              </div>
            )}

            <div className="flex items-center justify-end gap-2.5 mt-5 pt-4 border-t border-slate-100">
              <button
                type="button"
                onClick={() => {
                  setDeletingDept(null);
                  setDeleteDeptError(null);
                }}
                className="px-4 py-2 border border-slate-200 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-50 transition"
              >
                Cancel
              </button>
              <button
                type="button"
                onClick={handleConfirmDeleteDept}
                className="px-5 py-2 bg-red-600 hover:bg-red-700 text-white rounded-xl text-xs font-bold shadow-sm transition flex items-center gap-1.5"
              >
                <Trash2 className="w-3.5 h-3.5" />
                Yes, Delete Department
              </button>
            </div>
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* MODAL: ADD DEPARTMENT */}
      {/* ------------------------------------------------------------- */}
      {showAddDeptModal && (
        <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl border border-slate-100 animate-scale-up">
            <div className="flex items-center justify-between pb-4 border-b border-slate-100">
              <div className="flex items-center gap-2.5">
                <div className="w-9 h-9 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center font-bold">
                  <Plus className="w-4 h-4" />
                </div>
                <div>
                  <h3 className="font-extrabold text-base text-slate-900">Add New Department</h3>
                  <p className="text-2xs text-slate-400">Create a clinical department or sports science unit</p>
                </div>
              </div>
              <button
                type="button"
                onClick={() => setShowAddDeptModal(false)}
                className="p-1.5 text-slate-400 hover:text-slate-700 hover:bg-slate-100 rounded-xl transition"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            {addDeptError && (
              <div className="mt-4 p-3 bg-red-50 border border-red-200 text-red-700 rounded-xl text-xs font-semibold flex items-center gap-2">
                <AlertTriangle className="w-4 h-4 shrink-0 text-red-500" />
                <span>{addDeptError}</span>
              </div>
            )}

            <form onSubmit={handleSaveNewDept} className="space-y-4 mt-4">
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label className="block text-3xs font-extrabold uppercase text-slate-400 mb-1">
                    Department Code *
                  </label>
                  <input
                    type="text"
                    required
                    value={newDeptForm.code}
                    onChange={e => setNewDeptForm({ ...newDeptForm, code: e.target.value.toUpperCase() })}
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-mono font-bold focus:outline-none focus:ring-2 focus:ring-blue-500 uppercase"
                    placeholder="e.g. CARDIO"
                  />
                  <p className="text-[10px] text-slate-400 mt-0.5">Short unique identifier code</p>
                </div>

                <div>
                  <label className="block text-3xs font-extrabold uppercase text-slate-400 mb-1">
                    Status
                  </label>
                  <select
                    value={newDeptForm.is_active ? 'active' : 'inactive'}
                    onChange={e => setNewDeptForm({ ...newDeptForm, is_active: e.target.value === 'active' })}
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-bold focus:outline-none focus:ring-2 focus:ring-blue-500"
                  >
                    <option value="active">Active Division</option>
                    <option value="inactive">Inactive / Archived</option>
                  </select>
                </div>
              </div>

              <div>
                <label className="block text-3xs font-extrabold uppercase text-slate-400 mb-1">
                  Department Name *
                </label>
                <input
                  type="text"
                  required
                  value={newDeptForm.name}
                  onChange={e => setNewDeptForm({ ...newDeptForm, name: e.target.value })}
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-bold focus:outline-none focus:ring-2 focus:ring-blue-500"
                  placeholder="e.g. Cardiovascular & Endurance Lab"
                />
              </div>

              {/* Head of Department Dropdown */}
              <div>
                <div className="flex items-center justify-between mb-1">
                  <label className="block text-3xs font-extrabold uppercase text-slate-400">
                    Head of Department (HOD) *
                  </label>
                  <button
                    type="button"
                    onClick={() => setIsCustomAddHod(!isCustomAddHod)}
                    className="text-[11px] font-bold text-blue-600 hover:text-blue-800 transition"
                  >
                    {isCustomAddHod ? '← Choose from Staff List' : '+ Enter Custom HOD'}
                  </button>
                </div>

                {isCustomAddHod ? (
                  <div className="space-y-1">
                    <input
                      type="text"
                      required
                      value={newDeptForm.hod_name}
                      onChange={e => setNewDeptForm({ ...newDeptForm, hod_name: e.target.value })}
                      className="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-xs font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white shadow-2xs"
                      placeholder="e.g. Dr. Sunita Cardio"
                      autoFocus
                    />
                    <p className="text-[10px] text-slate-400">Type custom clinician or director name</p>
                  </div>
                ) : (
                  <div className="relative">
                    <select
                      required
                      value={newDeptForm.hod_name}
                      onChange={e => {
                        if (e.target.value === '__custom__') {
                          setIsCustomAddHod(true);
                        } else {
                          setNewDeptForm({ ...newDeptForm, hod_name: e.target.value });
                        }
                      }}
                      className="w-full px-3 py-2.5 bg-white border border-slate-200 rounded-xl text-xs font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-blue-500 shadow-2xs appearance-none cursor-pointer pr-10"
                    >
                      <option value="">-- Select Head of Department --</option>
                      
                      {newDeptForm.hod_name && !allHodCandidateNames.includes(newDeptForm.hod_name.trim().toLowerCase()) && (
                        <option value={newDeptForm.hod_name}>
                          Selected: {newDeptForm.hod_name}
                        </option>
                      )}

                      <optgroup label="Clinical Specialists & Department Heads">
                        {hodSpecialists.map(c => (
                          <option key={c.name} value={c.name}>
                            {c.name} — {c.subtitle}
                          </option>
                        ))}
                      </optgroup>

                      {hodOtherStaff.length > 0 && (
                        <optgroup label="Staff & Facility Leadership">
                          {hodOtherStaff.map(c => (
                            <option key={c.name} value={c.name}>
                              {c.name} — {c.subtitle}
                            </option>
                          ))}
                        </optgroup>
                      )}

                      <option value="__custom__">✏️ Enter custom / new HOD name...</option>
                    </select>
                    <div className="pointer-events-none absolute inset-y-0 right-0 flex items-center px-3 text-slate-500">
                      <ChevronDown className="w-4 h-4" />
                    </div>
                  </div>
                )}
                <p className="text-[10px] text-slate-400 mt-0.5">Primary clinical director or head specialist</p>
              </div>

              <div>
                <label className="block text-3xs font-extrabold uppercase text-slate-400 mb-1">
                  Department Description / Scope
                </label>
                <textarea
                  rows={3}
                  value={newDeptForm.description}
                  onChange={e => setNewDeptForm({ ...newDeptForm, description: e.target.value })}
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-medium focus:outline-none focus:ring-2 focus:ring-blue-500 resize-none"
                  placeholder="Clinical objectives, scope of practice, and mandate..."
                />
              </div>

              {/* Assigned Roles Section */}
              <div>
                <label className="block text-3xs font-extrabold uppercase text-slate-400 mb-1.5">
                  Assign Roles to this Department (Click to Select / Deselect)
                </label>
                <div className="flex flex-wrap gap-1.5 mb-2 max-h-32 overflow-y-auto p-2.5 bg-slate-50 rounded-xl border border-slate-200">
                  {rolesList.map(r => {
                    const rName = r.label || r.id;
                    const isSelected = newDeptForm.roles.includes(rName);
                    return (
                      <button
                        key={r.id}
                        type="button"
                        onClick={() => {
                          const exists = newDeptForm.roles.includes(rName);
                          setNewDeptForm({
                            ...newDeptForm,
                            roles: exists
                              ? newDeptForm.roles.filter(rn => rn !== rName)
                              : [...newDeptForm.roles, rName]
                          });
                        }}
                        className={`px-2.5 py-1 rounded-lg text-2xs font-bold transition flex items-center gap-1 ${
                          isSelected
                            ? 'bg-blue-600 text-white shadow-2xs'
                            : 'bg-white text-slate-600 border border-slate-200 hover:border-blue-300'
                        }`}
                      >
                        {isSelected && <Check className="w-3 h-3" />}
                        <span>{rName}</span>
                      </button>
                    );
                  })}
                </div>

                {/* Quick Add Custom Role */}
                <div className="flex gap-2">
                  <input
                    type="text"
                    placeholder="Type new role to assign to this department..."
                    value={quickRoleAddInput}
                    onChange={e => setQuickRoleAddInput(e.target.value)}
                    onKeyDown={e => {
                      if (e.key === 'Enter') {
                        e.preventDefault();
                        const val = quickRoleAddInput.trim();
                        if (val && !newDeptForm.roles.includes(val)) {
                          setNewDeptForm({
                            ...newDeptForm,
                            roles: [...newDeptForm.roles, val]
                          });
                          setQuickRoleAddInput('');
                        }
                      }
                    }}
                    className="flex-1 px-3 py-1.5 border border-slate-200 rounded-xl text-xs font-semibold focus:outline-none focus:ring-2 focus:ring-blue-500"
                  />
                  <button
                    type="button"
                    onClick={() => {
                      const val = quickRoleAddInput.trim();
                      if (val && !newDeptForm.roles.includes(val)) {
                        setNewDeptForm({
                          ...newDeptForm,
                          roles: [...newDeptForm.roles, val]
                        });
                        setQuickRoleAddInput('');
                      }
                    }}
                    className="px-3.5 py-1.5 bg-slate-800 text-white rounded-xl text-xs font-bold hover:bg-slate-700 transition"
                  >
                    + Assign
                  </button>
                </div>
              </div>

              <div className="flex items-center justify-end gap-2.5 pt-4 border-t border-slate-100">
                <button
                  type="button"
                  onClick={() => setShowAddDeptModal(false)}
                  className="px-4 py-2 border border-slate-200 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-50 transition"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="px-5 py-2 bg-[#005af5] hover:bg-blue-700 text-white rounded-xl text-xs font-bold shadow-sm transition"
                >
                  Create Department
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Add Specialist Department Mapping Modal */}
      {showAddMappingModal && (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm animate-in fade-in duration-150">
          <div className="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl border border-slate-100 space-y-4">
            <div className="flex items-center justify-between border-b border-slate-100 pb-3">
              <div className="flex items-center gap-2">
                <div className="w-8 h-8 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center font-bold">
                  <ShieldCheck className="w-4 h-4" />
                </div>
                <h3 className="font-extrabold text-sm text-slate-900">Map Specialist to Department</h3>
              </div>
              <button
                type="button"
                onClick={() => setShowAddMappingModal(false)}
                className="w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 flex items-center justify-center text-slate-400 hover:text-slate-600 transition"
              >
                <X className="w-4 h-4" />
              </button>
            </div>

            <form onSubmit={handleCreateMapping} className="space-y-3.5 text-xs">
              <div>
                <label className="block text-3xs font-black uppercase text-slate-400 mb-1">
                  Specialist Clinician
                </label>
                <select
                  value={newMappingForm.staff_id}
                  onChange={(e) => setNewMappingForm({ ...newMappingForm, staff_id: Number(e.target.value) })}
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl font-bold text-slate-800 bg-slate-50 focus:bg-white outline-none"
                >
                  {staffList.map((stf) => (
                    <option key={stf.id} value={stf.id}>
                      {stf.full_name} ({stf.designation || 'Specialist'})
                    </option>
                  ))}
                </select>
              </div>

              <div>
                <label className="block text-3xs font-black uppercase text-slate-400 mb-1">
                  Target Department
                </label>
                <select
                  value={newMappingForm.department_id}
                  onChange={(e) => setNewMappingForm({ ...newMappingForm, department_id: Number(e.target.value) })}
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl font-bold text-slate-800 bg-slate-50 focus:bg-white outline-none"
                >
                  {departments.map((dept) => (
                    <option key={dept.id} value={dept.id}>
                      {dept.name} ({dept.code})
                    </option>
                  ))}
                </select>
              </div>

              <div className="space-y-2 pt-1 border-t border-slate-100">
                <label className="flex items-center gap-2 cursor-pointer">
                  <input
                    type="checkbox"
                    checked={newMappingForm.is_primary}
                    onChange={(e) => setNewMappingForm({ ...newMappingForm, is_primary: e.target.checked })}
                    className="w-4 h-4 rounded text-blue-600 border-slate-300 focus:ring-blue-500"
                  />
                  <span className="font-semibold text-slate-700">Set as primary department</span>
                </label>

                <label className="flex items-center gap-2 cursor-pointer">
                  <input
                    type="checkbox"
                    checked={newMappingForm.can_create_reports}
                    onChange={(e) => setNewMappingForm({ ...newMappingForm, can_create_reports: e.target.checked })}
                    className="w-4 h-4 rounded text-blue-600 border-slate-300 focus:ring-blue-500"
                  />
                  <span className="font-semibold text-slate-700">Can create &amp; author clinical assessment reports</span>
                </label>

                <label className="flex items-center gap-2 cursor-pointer">
                  <input
                    type="checkbox"
                    checked={newMappingForm.can_view_department_analytics}
                    onChange={(e) => setNewMappingForm({ ...newMappingForm, can_view_department_analytics: e.target.checked })}
                    className="w-4 h-4 rounded text-blue-600 border-slate-300 focus:ring-blue-500"
                  />
                  <span className="font-semibold text-slate-700">Can view department HOD analytics</span>
                </label>

                <label className="flex items-center gap-2 cursor-pointer">
                  <input
                    type="checkbox"
                    checked={newMappingForm.is_department_hod}
                    onChange={(e) => setNewMappingForm({ ...newMappingForm, is_department_hod: e.target.checked })}
                    className="w-4 h-4 rounded text-blue-600 border-slate-300 focus:ring-blue-500"
                  />
                  <span className="font-semibold text-slate-700">Designate as Department HOD</span>
                </label>
              </div>

              <div className="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                <button
                  type="button"
                  onClick={() => setShowAddMappingModal(false)}
                  className="px-4 py-2 border border-slate-200 text-slate-600 font-bold rounded-xl hover:bg-slate-50 transition"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="px-5 py-2 bg-blue-600 hover:bg-blue-700 text-white font-black rounded-xl shadow-sm transition"
                >
                  Save Mapping
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Appointment Reassignment Wizard Modal */}
      <AppointmentReassignmentModal
        isOpen={Boolean(reassignModalSession)}
        onClose={() => setReassignModalSession(null)}
        appointment={reassignModalSession}
        allStaff={staffList}
        allSessions={sessions}
        allLeaves={leaves}
        onReassigned={(updated) => {
          const next = sessions.map((s) => (s.id === updated.id ? updated : s));
          setSessions(next);
          writeLocalRecords('sixs_sessions_v1', next);
          setSuccessToast(`Appointment reassigned to ${updated.specialist_name}.`);
        }}
      />

      {/* Toast Notification */}
      {successToast && (
        <div className="fixed bottom-6 right-6 z-50 bg-slate-900 text-white px-4 py-3 rounded-2xl shadow-xl flex items-center gap-3 border border-slate-800 animate-slide-up">
          <CheckCircle className="w-5 h-5 text-emerald-400 shrink-0" />
          <span className="text-xs font-bold">{successToast}</span>
          <button 
            type="button"
            onClick={() => setSuccessToast(null)} 
            className="text-slate-400 hover:text-white p-1 rounded-lg"
          >
            <X className="w-3.5 h-3.5" />
          </button>
        </div>
      )}
    </div>
  );
};
