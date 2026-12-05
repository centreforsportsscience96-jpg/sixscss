import React, { useState, useMemo } from 'react';
import { useAuth } from '../context/AuthContext';
import {
  Building2,
  Plus,
  MapPin,
  Phone,
  Mail,
  Users,
  CheckCircle2,
  ArrowRightLeft,
  Search,
  ShieldCheck,
  Edit3,
  Trash2,
  Check,
  X,
  Power,
  Activity,
  AlertTriangle,
  User
} from 'lucide-react';
import { Branch } from '../types';
import { DEMO_STAFF } from '../lib/supabase';

export const BranchesView: React.FC = () => {
  const { 
    branchesList, 
    branches, 
    addBranch, 
    updateBranch, 
    deleteBranch, 
    activeBranch, 
    setActiveBranch,
    usersList,
    updateUser 
  } = useAuth();

  const allBranches = branchesList || branches || [];

  const [activeTab, setActiveTab] = useState<'network' | 'add' | 'assignments' | 'transfers'>('network');
  const [searchTerm, setSearchTerm] = useState('');
  const [statusFilter, setStatusFilter] = useState<'all' | 'active' | 'inactive'>('all');

  // Form State for Adding a New Branch - ONLY 6 required fields
  const [newBranch, setNewBranch] = useState({
    code: '',
    name: '',
    address: '',
    contact_person: '',
    phone: '',
    email: '',
  });

  const [formError, setFormError] = useState<string | null>(null);
  const [isAddedSuccess, setIsAddedSuccess] = useState(false);

  // Edit Modal State - ONLY 6 required fields
  const [editingBranch, setEditingBranch] = useState<Branch | null>(null);
  const [editFormError, setEditFormError] = useState<string | null>(null);
  const [isEditSuccess, setIsEditSuccess] = useState(false);

  // Delete Confirm Modal State
  const [deletingBranch, setDeletingBranch] = useState<Branch | null>(null);
  const [deleteError, setDeleteError] = useState<string | null>(null);

  // Inter-branch Transfers Mock Data
  const [transfersList, setTransfersList] = useState([
    {
      id: 1,
      athlete_name: 'Rohan Sharma',
      sport: 'Cricket (Fast Bowler)',
      from_branch: 'BLR-CENTRAL',
      to_branch: 'CHN-ANNEX',
      reason: 'Ranji Trophy preparation & high-speed bowling biomechanics analysis',
      date: '2026-11-10',
      status: 'Active / In Progress'
    },
    {
      id: 2,
      athlete_name: 'Ananya Verma',
      sport: 'Badminton (Singles)',
      from_branch: 'BLR-CENTRAL',
      to_branch: 'MYS-ACAD',
      reason: 'Post-ACL reconstructive rehabilitation and hydrotherapy camp',
      date: '2026-11-05',
      status: 'Completed'
    }
  ]);

  // New Transfer Modal State
  const [showNewTransferModal, setShowNewTransferModal] = useState(false);
  const [newTransferForm, setNewTransferForm] = useState({
    athlete_name: '',
    sport: '',
    from_branch: allBranches[0]?.branch_code || 'BLR-CENTRAL',
    to_branch: allBranches[1]?.branch_code || 'CHN-ANNEX',
    reason: ''
  });

  // Filtered branches list
  const filteredBranches = useMemo(() => {
    return allBranches.filter(b => {
      const q = searchTerm.toLowerCase();
      const matchesSearch = 
        !searchTerm ||
        b.name?.toLowerCase().includes(q) ||
        b.branch_code?.toLowerCase().includes(q) ||
        b.code?.toLowerCase().includes(q) ||
        b.address?.toLowerCase().includes(q) ||
        b.contact_person?.toLowerCase().includes(q) ||
        b.phone?.toLowerCase().includes(q) ||
        b.email?.toLowerCase().includes(q);

      const matchesStatus = 
        statusFilter === 'all' ||
        (statusFilter === 'active' && b.is_active) ||
        (statusFilter === 'inactive' && !b.is_active);

      return matchesSearch && matchesStatus;
    });
  }, [allBranches, searchTerm, statusFilter]);

  // Combined staff assignment list (usersList + DEMO_STAFF)
  const staffListForAssignment = useMemo(() => {
    const list: Array<{ id: string | number; name: string; role: string; email: string; branch_id: number | string; isUserAccount: boolean }> = [];
    
    // Add real accounts from IT usersList
    usersList.forEach(u => {
      list.push({
        id: u.id,
        name: u.full_name || u.username,
        role: u.role,
        email: u.email || `${u.username}@sixscss.com`,
        branch_id: u.branch_id || allBranches[0]?.id || 1,
        isUserAccount: true
      });
    });

    // Add demo staff specialists if not already represented
    DEMO_STAFF.forEach(s => {
      const alreadyHasEmail = list.some(item => item.email.toLowerCase() === s.email.toLowerCase());
      if (!alreadyHasEmail) {
        const matched = allBranches.find(b => b.branch_code === 'BLR-CENTRAL') || allBranches[0];
        list.push({
          id: `staff-${s.id}`,
          name: s.full_name,
          role: s.designation,
          email: s.email,
          branch_id: matched?.id || 1,
          isUserAccount: false
        });
      }
    });

    return list;
  }, [usersList, allBranches]);

  // Handle Create Branch with ONLY the 6 specified fields
  const handleCreateBranch = (e: React.FormEvent) => {
    e.preventDefault();
    setFormError(null);

    const cleanCode = newBranch.code.trim().toUpperCase();
    if (!cleanCode) {
      setFormError('Please enter the Branch Code.');
      return;
    }
    if (!newBranch.name.trim()) {
      setFormError('Please enter the Branch Name.');
      return;
    }
    if (!newBranch.address.trim()) {
      setFormError('Please enter the Branch Address.');
      return;
    }
    if (!newBranch.contact_person.trim()) {
      setFormError('Please enter the Branch Head name.');
      return;
    }
    if (!newBranch.phone.trim()) {
      setFormError('Please enter the Phone No.');
      return;
    }
    if (!newBranch.email.trim()) {
      setFormError('Please enter the Email Address.');
      return;
    }

    const branchToCreate: Branch = {
      id: Date.now(),
      branch_code: cleanCode,
      code: cleanCode,
      name: newBranch.name.trim(),
      address: newBranch.address.trim(),
      contact_person: newBranch.contact_person.trim(),
      phone: newBranch.phone.trim(),
      email: newBranch.email.trim(),
      city: '',
      state: '',
      is_active: true,
      staff_count: 0,
      athlete_count: 0,
      created_at: new Date().toISOString().split('T')[0]
    };

    const res = addBranch(branchToCreate);
    if (res && res.success === false) {
      setFormError(res.message || 'Error creating branch. Branch code may already be in use.');
      return;
    }

    setIsAddedSuccess(true);
    setNewBranch({
      code: '',
      name: '',
      address: '',
      contact_person: '',
      phone: '',
      email: ''
    });

    setTimeout(() => {
      setIsAddedSuccess(false);
      setActiveTab('network');
    }, 1200);
  };

  // Handle Edit Branch Submit with ONLY the 6 specified fields
  const handleUpdateBranchSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    if (!editingBranch) return;
    setEditFormError(null);

    const cleanCode = (editingBranch.branch_code || editingBranch.code || '').trim().toUpperCase();
    if (!cleanCode) {
      setEditFormError('Branch Code is required.');
      return;
    }
    if (!editingBranch.name.trim()) {
      setEditFormError('Branch Name is required.');
      return;
    }
    if (!editingBranch.address?.trim()) {
      setEditFormError('Branch Address is required.');
      return;
    }
    if (!editingBranch.contact_person?.trim()) {
      setEditFormError('Branch Head is required.');
      return;
    }
    if (!editingBranch.phone?.trim()) {
      setEditFormError('Phone No is required.');
      return;
    }
    if (!editingBranch.email?.trim()) {
      setEditFormError('Email Address is required.');
      return;
    }

    updateBranch(editingBranch.id, {
      branch_code: cleanCode,
      name: editingBranch.name.trim(),
      address: editingBranch.address.trim(),
      contact_person: editingBranch.contact_person.trim(),
      phone: editingBranch.phone.trim(),
      email: editingBranch.email.trim(),
      city: editingBranch.city || '',
      state: editingBranch.state || '',
      is_active: editingBranch.is_active,
    });

    setIsEditSuccess(true);
    setTimeout(() => {
      setIsEditSuccess(false);
      setEditingBranch(null);
    }, 800);
  };

  // Handle Toggle Active/Inactive Status
  const handleToggleStatus = (branch: Branch) => {
    updateBranch(branch.id, {
      is_active: !branch.is_active
    });
  };

  // Handle Delete Branch
  const handleConfirmDelete = () => {
    if (!deletingBranch) return;
    setDeleteError(null);
    const res = deleteBranch(deletingBranch.id);
    if (res && res.success === false) {
      setDeleteError(res.message || 'Cannot delete this branch facility.');
      return;
    }
    setDeletingBranch(null);
  };

  // Handle Staff Branch Allocation
  const handleStaffBranchChange = (staffId: string | number, newBranchId: number) => {
    const isUser = typeof staffId === 'string' && !staffId.startsWith('staff-');
    if (isUser) {
      const targetBranch = allBranches.find(b => b.id === newBranchId);
      updateUser(String(staffId), {
        branch_id: newBranchId,
        branch_name: targetBranch?.name || ''
      });
    } else {
      alert(`Specialist branch reassignment recorded for this session.`);
    }
  };

  // Handle New Transfer Submit
  const handleCreateTransfer = (e: React.FormEvent) => {
    e.preventDefault();
    if (!newTransferForm.athlete_name.trim() || !newTransferForm.reason.trim()) {
      alert('Please fill in athlete name and reason for referral transfer.');
      return;
    }
    setTransfersList(prev => [
      {
        id: Date.now(),
        athlete_name: newTransferForm.athlete_name.trim(),
        sport: newTransferForm.sport.trim() || 'General Athletics',
        from_branch: newTransferForm.from_branch,
        to_branch: newTransferForm.to_branch,
        reason: newTransferForm.reason.trim(),
        date: new Date().toISOString().split('T')[0],
        status: 'Active / In Progress'
      },
      ...prev
    ]);
    setShowNewTransferModal(false);
    setNewTransferForm({
      athlete_name: '',
      sport: '',
      from_branch: allBranches[0]?.branch_code || 'BLR-CENTRAL',
      to_branch: allBranches[1]?.branch_code || 'CHN-ANNEX',
      reason: ''
    });
  };

  return (
    <div className="space-y-6">
      {/* Top Banner & Header */}
      <div className="bg-white/95 backdrop-blur-xl rounded-2xl border border-slate-200/80 p-6 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
          <div className="flex items-center gap-3">
            <span className="p-3 bg-gradient-to-tr from-blue-600 to-indigo-600 text-white rounded-2xl shadow-sm">
              <Building2 className="w-6 h-6" />
            </span>
            <div>
              <div className="flex items-center gap-2">
                <h1 className="text-xl font-black text-slate-900 tracking-tight">Regional Branches</h1>
                <span className="text-3xs font-extrabold uppercase bg-blue-100 text-blue-700 px-2 py-0.5 rounded-full border border-blue-200">
                  IT Master Console
                </span>
              </div>
              <p className="text-xs text-slate-500 mt-1 max-w-2xl">
                Create and manage regional branch facilities, assign facility heads, and maintain contact records across the sports science network.
              </p>
            </div>
          </div>
        </div>

        <div className="flex items-center gap-2.5">
          <button
            onClick={() => setActiveTab('add')}
            className="px-4 py-2.5 rounded-xl bg-[#005af5] hover:bg-blue-700 text-white text-xs font-bold transition flex items-center gap-2 shadow-sm shadow-blue-500/20 active:scale-95"
          >
            <Plus className="w-4 h-4" />
            <span>+ Create Branch</span>
          </button>
        </div>
      </div>

      {/* Metrics Summary Strip */}
      <div className="grid grid-cols-2 md:grid-cols-4 gap-4">
        <div className="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-2xs">
          <div className="flex items-center justify-between">
            <span className="text-3xs font-black uppercase text-slate-400 tracking-wider">Total Branches</span>
            <Building2 className="w-4 h-4 text-blue-600" />
          </div>
          <p className="text-2xl font-black text-slate-900 mt-1">{allBranches.length}</p>
          <p className="text-3xs text-slate-500 mt-0.5">Physical regional hubs</p>
        </div>

        <div className="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-2xs">
          <div className="flex items-center justify-between">
            <span className="text-3xs font-black uppercase text-slate-400 tracking-wider">Operational Nodes</span>
            <Activity className="w-4 h-4 text-emerald-600" />
          </div>
          <p className="text-2xl font-black text-emerald-600 mt-1">
            {allBranches.filter(b => b.is_active).length}
          </p>
          <p className="text-3xs text-slate-500 mt-0.5">Active facilities</p>
        </div>

        <div className="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-2xs">
          <div className="flex items-center justify-between">
            <span className="text-3xs font-black uppercase text-slate-400 tracking-wider">Branch Heads</span>
            <User className="w-4 h-4 text-indigo-600" />
          </div>
          <p className="text-2xl font-black text-indigo-600 mt-1">
            {allBranches.filter(b => !!b.contact_person).length}
          </p>
          <p className="text-3xs text-slate-500 mt-0.5">Assigned leaders</p>
        </div>

        <div className="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-2xs">
          <div className="flex items-center justify-between">
            <span className="text-3xs font-black uppercase text-slate-400 tracking-wider">Staff Allocated</span>
            <Users className="w-4 h-4 text-purple-600" />
          </div>
          <p className="text-2xl font-black text-purple-600 mt-1">
            {staffListForAssignment.length}
          </p>
          <p className="text-3xs text-slate-500 mt-0.5">Specialists &amp; coordinators</p>
        </div>
      </div>

      {/* Tabs Navigation */}
      <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200/80 pb-3">
        <div className="inline-flex bg-white/90 backdrop-blur-md border border-slate-200/80 rounded-xl p-1 gap-1 shadow-2xs">
          <button
            onClick={() => setActiveTab('network')}
            className={`px-4 py-2 rounded-lg text-xs font-bold transition flex items-center gap-1.5 ${
              activeTab === 'network'
                ? 'bg-[#005af5] text-white shadow-xs'
                : 'text-slate-600 hover:text-[#005af5] hover:bg-slate-50'
            }`}
          >
            <Building2 className="w-3.5 h-3.5" />
            <span>All Branches ({allBranches.length})</span>
          </button>

          <button
            onClick={() => setActiveTab('add')}
            className={`px-4 py-2 rounded-lg text-xs font-bold transition flex items-center gap-1.5 ${
              activeTab === 'add'
                ? 'bg-[#005af5] text-white shadow-xs'
                : 'text-slate-600 hover:text-[#005af5] hover:bg-slate-50'
            }`}
          >
            <Plus className="w-3.5 h-3.5" />
            <span>Create Branch</span>
          </button>

          <button
            onClick={() => setActiveTab('assignments')}
            className={`px-4 py-2 rounded-lg text-xs font-bold transition flex items-center gap-1.5 ${
              activeTab === 'assignments'
                ? 'bg-[#005af5] text-white shadow-xs'
                : 'text-slate-600 hover:text-[#005af5] hover:bg-slate-50'
            }`}
          >
            <Users className="w-3.5 h-3.5" />
            <span>Staff Allocations ({staffListForAssignment.length})</span>
          </button>

          <button
            onClick={() => setActiveTab('transfers')}
            className={`px-4 py-2 rounded-lg text-xs font-bold transition flex items-center gap-1.5 ${
              activeTab === 'transfers'
                ? 'bg-[#005af5] text-white shadow-xs'
                : 'text-slate-600 hover:text-[#005af5] hover:bg-slate-50'
            }`}
          >
            <ArrowRightLeft className="w-3.5 h-3.5" />
            <span>Inter-Branch Referrals ({transfersList.length})</span>
          </button>
        </div>

        {/* Current Active Global Branch Badge */}
        {activeBranch && (
          <div className="flex items-center gap-2 px-3 py-1.5 bg-emerald-50 border border-emerald-200/80 rounded-xl text-emerald-800 text-xs font-bold">
            <span className="w-2 h-2 rounded-full bg-emerald-500 animate-pulse" />
            <span>Active Viewing Node:</span>
            <span className="font-extrabold text-emerald-950 underline">{activeBranch.name}</span>
            <span className="font-mono text-3xs bg-white px-1.5 py-0.5 rounded border border-emerald-300">
              {activeBranch.branch_code || activeBranch.code}
            </span>
          </div>
        )}
      </div>

      {/* TAB 1: ALL BRANCHES (NETWORK CARDS & SEARCH) */}
      {activeTab === 'network' && (
        <div className="space-y-4">
          {/* Search & Filter Toolbar */}
          <div className="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-2xs flex flex-col md:flex-row items-center justify-between gap-3">
            <div className="relative w-full md:w-96">
              <Search className="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2" />
              <input
                type="text"
                value={searchTerm}
                onChange={(e) => setSearchTerm(e.target.value)}
                placeholder="Search by code, name, address, head..."
                className="w-full pl-9 pr-4 py-2 rounded-xl border border-slate-200 text-xs font-medium focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none"
              />
              {searchTerm && (
                <button
                  onClick={() => setSearchTerm('')}
                  className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 text-xs font-bold"
                >
                  ✕
                </button>
              )}
            </div>

            <div className="inline-flex bg-slate-100 rounded-xl p-1 gap-1 border border-slate-200/70">
              <button
                onClick={() => setStatusFilter('all')}
                className={`px-3 py-1 rounded-lg text-3xs font-extrabold uppercase transition ${
                  statusFilter === 'all' ? 'bg-white text-slate-800 shadow-2xs' : 'text-slate-500'
                }`}
              >
                All ({allBranches.length})
              </button>
              <button
                onClick={() => setStatusFilter('active')}
                className={`px-3 py-1 rounded-lg text-3xs font-extrabold uppercase transition ${
                  statusFilter === 'active' ? 'bg-emerald-600 text-white shadow-2xs' : 'text-slate-500'
                }`}
              >
                Active ({allBranches.filter(b => b.is_active).length})
              </button>
              <button
                onClick={() => setStatusFilter('inactive')}
                className={`px-3 py-1 rounded-lg text-3xs font-extrabold uppercase transition ${
                  statusFilter === 'inactive' ? 'bg-rose-600 text-white shadow-2xs' : 'text-slate-500'
                }`}
              >
                Inactive ({allBranches.filter(b => !b.is_active).length})
              </button>
            </div>
          </div>

          {/* Cards Grid */}
          {filteredBranches.length === 0 ? (
            <div className="bg-white rounded-2xl border border-slate-200/80 p-12 text-center shadow-xs">
              <Building2 className="w-12 h-12 text-slate-300 mx-auto mb-3" />
              <h3 className="text-base font-bold text-slate-800">No Branches Found</h3>
              <p className="text-xs text-slate-500 mt-1 max-w-sm mx-auto">
                No regional branches match your query. Click below to register a new branch.
              </p>
              <button
                onClick={() => setActiveTab('add')}
                className="mt-4 px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-1.5 mx-auto"
              >
                <Plus className="w-4 h-4" />
                <span>+ Create Branch</span>
              </button>
            </div>
          ) : (
            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
              {filteredBranches.map(b => {
                const isCurrentActive = activeBranch?.id === b.id;
                const assignedStaffCount = staffListForAssignment.filter(
                  s => s.branch_id === b.id || s.branch_id === b.branch_code
                ).length;

                return (
                  <div
                    key={b.id}
                    className={`bg-white rounded-2xl border transition-all duration-200 flex flex-col justify-between overflow-hidden shadow-xs hover:shadow-md ${
                      isCurrentActive
                        ? 'border-blue-500 ring-2 ring-blue-500/10'
                        : 'border-slate-200/80 hover:border-blue-300'
                    }`}
                  >
                    {/* Top status bar */}
                    <div className="p-5 pb-4 space-y-3.5">
                      <div className="flex items-center justify-between gap-2">
                        <div className="flex items-center gap-2">
                          <span className="font-mono text-xs font-black uppercase text-blue-700 bg-blue-50 px-2.5 py-1 rounded-lg border border-blue-200">
                            {b.branch_code || b.code}
                          </span>
                          {isCurrentActive && (
                            <span className="text-3xs font-black uppercase tracking-wider text-blue-800 bg-blue-100/80 px-2 py-0.5 rounded-md border border-blue-300 flex items-center gap-1">
                              <Check className="w-3 h-3 text-blue-600" /> Active Session
                            </span>
                          )}
                        </div>

                        {/* Status toggle badge */}
                        <button
                          onClick={() => handleToggleStatus(b)}
                          title="Click to toggle operational status"
                          className={`text-3xs font-black uppercase tracking-wider px-2.5 py-1 rounded-full border transition flex items-center gap-1 ${
                            b.is_active
                              ? 'text-emerald-700 bg-emerald-50 border-emerald-200 hover:bg-emerald-100'
                              : 'text-rose-700 bg-rose-50 border-rose-200 hover:bg-rose-100'
                          }`}
                        >
                          <Power className="w-3 h-3" />
                          {b.is_active ? 'Active' : 'Inactive'}
                        </button>
                      </div>

                      {/* Branch Name */}
                      <div>
                        <h3 className="text-sm font-bold text-slate-900 leading-snug">{b.name}</h3>
                      </div>

                      {/* The 6 Specified Branch Details */}
                      <div className="space-y-2 text-2xs text-slate-600 pt-2.5 border-t border-slate-100">
                        {/* Branch Address */}
                        <div className="flex items-start gap-2">
                          <MapPin className="w-3.5 h-3.5 text-slate-400 shrink-0 mt-0.5" />
                          <div>
                            <span className="text-3xs font-extrabold uppercase text-slate-400 block">Branch Address</span>
                            <span className="text-slate-800 font-medium">
                              {b.address || `${b.city ? b.city + ', ' : ''}${b.state || ''}` || 'Not Specified'}
                            </span>
                          </div>
                        </div>

                        {/* Branch Head */}
                        <div className="flex items-center gap-2">
                          <ShieldCheck className="w-3.5 h-3.5 text-indigo-500 shrink-0" />
                          <div>
                            <span className="text-3xs font-extrabold uppercase text-slate-400 block">Branch Head</span>
                            <span className="text-slate-900 font-bold">
                              {b.contact_person || 'Not Assigned'}
                            </span>
                          </div>
                        </div>

                        {/* Phone No */}
                        <div className="flex items-center gap-2">
                          <Phone className="w-3.5 h-3.5 text-slate-400 shrink-0" />
                          <div>
                            <span className="text-3xs font-extrabold uppercase text-slate-400 block">Phone No</span>
                            <span className="text-slate-800 font-medium font-mono">
                              {b.phone || 'N/A'}
                            </span>
                          </div>
                        </div>

                        {/* Email Address */}
                        <div className="flex items-center gap-2">
                          <Mail className="w-3.5 h-3.5 text-slate-400 shrink-0" />
                          <div className="min-w-0">
                            <span className="text-3xs font-extrabold uppercase text-slate-400 block">Email Address</span>
                            <span className="text-slate-800 font-medium truncate block">
                              {b.email || 'N/A'}
                            </span>
                          </div>
                        </div>
                      </div>
                    </div>

                    {/* Card Footer Actions */}
                    <div className="bg-slate-50/70 p-3.5 px-5 border-t border-slate-100 flex items-center justify-between gap-2">
                      <div className="text-2xs text-slate-500">
                        Staff: <b className="text-slate-800">{assignedStaffCount} users</b>
                      </div>

                      <div className="flex items-center gap-1.5">
                        {!isCurrentActive ? (
                          <button
                            onClick={() => setActiveBranch(b)}
                            className="px-2.5 py-1.5 rounded-lg bg-white border border-slate-200 text-blue-600 hover:bg-blue-50 text-xs font-bold transition flex items-center gap-1"
                            title="Set as active viewing facility node"
                          >
                            <span>Set Active</span>
                          </button>
                        ) : (
                          <span className="text-2xs font-extrabold text-emerald-600 flex items-center gap-1 px-2 py-1">
                            <Check className="w-3.5 h-3.5" /> Selected
                          </span>
                        )}

                        <button
                          onClick={() => setEditingBranch(b)}
                          className="p-1.5 rounded-lg hover:bg-slate-200 text-slate-600 hover:text-slate-900 transition"
                          title="Edit branch details"
                        >
                          <Edit3 className="w-4 h-4" />
                        </button>

                        <button
                          onClick={() => setDeletingBranch(b)}
                          className="p-1.5 rounded-lg hover:bg-rose-100 text-rose-500 hover:text-rose-700 transition"
                          title="Delete branch"
                        >
                          <Trash2 className="w-4 h-4" />
                        </button>
                      </div>
                    </div>
                  </div>
                );
              })}
            </div>
          )}
        </div>
      )}

      {/* TAB 2: CREATE BRANCH FORM - ONLY THE 6 SPECIFIED FIELDS */}
      {activeTab === 'add' && (
        <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-6 md:p-8 max-w-2xl">
          <div className="border-b border-slate-100 pb-4 mb-6">
            <h2 className="text-base font-black text-slate-900 flex items-center gap-2">
              <Building2 className="w-5 h-5 text-blue-600" />
              Create Regional Branch
            </h2>
            <p className="text-xs text-slate-500 mt-1">
              Enter branch facility details below to register a new regional node.
            </p>
          </div>

          <form onSubmit={handleCreateBranch} className="space-y-4">
            {isAddedSuccess && (
              <div className="p-3.5 bg-emerald-50 border border-emerald-200 rounded-xl text-emerald-800 text-xs font-bold flex items-center gap-2 animate-in fade-in duration-200">
                <CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0" />
                <span>Regional Branch created successfully! Redirecting to All Branches...</span>
              </div>
            )}

            {formError && (
              <div className="p-3 bg-rose-50 border border-rose-200 rounded-xl text-rose-800 text-xs font-bold flex items-center gap-2">
                <AlertTriangle className="w-4 h-4 text-rose-600 shrink-0" />
                <span>{formError}</span>
              </div>
            )}

            {/* Field 1: Branch Code */}
            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1">
                Branch Code <span className="text-rose-500">*</span>
              </label>
              <input
                type="text"
                required
                placeholder="e.g. HYD-01"
                value={newBranch.code}
                onChange={(e) => setNewBranch({ ...newBranch, code: e.target.value })}
                className="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-xs font-bold uppercase tracking-wider focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none"
              />
            </div>

            {/* Field 2: Branch Name */}
            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1">
                Branch Name <span className="text-rose-500">*</span>
              </label>
              <input
                type="text"
                required
                placeholder="e.g. Hyderabad Centre for Sports Science"
                value={newBranch.name}
                onChange={(e) => setNewBranch({ ...newBranch, name: e.target.value })}
                className="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-xs font-semibold focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none"
              />
            </div>

            {/* Field 3: Branch Address */}
            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1">
                Branch Address <span className="text-rose-500">*</span>
              </label>
              <textarea
                required
                rows={2}
                placeholder="e.g. Gachibowli Stadium Complex, Old Mumbai Highway, Hyderabad 500032"
                value={newBranch.address}
                onChange={(e) => setNewBranch({ ...newBranch, address: e.target.value })}
                className="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-xs font-semibold focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none"
              />
            </div>

            {/* Field 4: Branch Head */}
            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1">
                Branch Head <span className="text-rose-500">*</span>
              </label>
              <input
                type="text"
                required
                placeholder="e.g. Dr. Rajesh Varma"
                value={newBranch.contact_person}
                onChange={(e) => setNewBranch({ ...newBranch, contact_person: e.target.value })}
                className="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-xs font-semibold focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none"
              />
            </div>

            {/* Field 5 & 6: Phone No & Email Address */}
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">
                  Phone No <span className="text-rose-500">*</span>
                </label>
                <input
                  type="text"
                  required
                  placeholder="e.g. +91 40 2345 6789"
                  value={newBranch.phone}
                  onChange={(e) => setNewBranch({ ...newBranch, phone: e.target.value })}
                  className="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-xs font-semibold focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none"
                />
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">
                  Email Address <span className="text-rose-500">*</span>
                </label>
                <input
                  type="email"
                  required
                  placeholder="e.g. hyderabad@sixscss.com"
                  value={newBranch.email}
                  onChange={(e) => setNewBranch({ ...newBranch, email: e.target.value })}
                  className="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-xs font-semibold focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none"
                />
              </div>
            </div>

            <div className="flex items-center gap-3 pt-4 border-t border-slate-100">
              <button
                type="submit"
                className="px-6 py-2.5 bg-[#005af5] text-white rounded-xl text-xs font-black uppercase tracking-wider hover:bg-blue-700 transition shadow-sm active:scale-95 flex items-center gap-2"
              >
                <Building2 className="w-4 h-4" />
                Create Branch
              </button>
              <button
                type="button"
                onClick={() => setActiveTab('network')}
                className="px-5 py-2.5 border border-slate-200 text-slate-600 rounded-xl text-xs font-bold hover:bg-slate-50 transition"
              >
                Cancel
              </button>
            </div>
          </form>
        </div>
      )}

      {/* TAB 3: STAFF & SPECIALIST BRANCH ALLOCATIONS */}
      {activeTab === 'assignments' && (
        <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-6 space-y-4">
          <div className="flex flex-col md:flex-row md:items-center justify-between gap-3 border-b border-slate-100 pb-4">
            <div>
              <h2 className="text-base font-black text-slate-900 flex items-center gap-2">
                <Users className="w-5 h-5 text-blue-600" />
                Specialist &amp; Staff Facility Allocation Matrix
              </h2>
              <p className="text-xs text-slate-500 mt-1">
                Assign clinicians, physiotherapists, S&amp;C coaches, and front desk personnel to their physical primary facility node.
              </p>
            </div>
            <span className="text-2xs font-extrabold text-slate-500 bg-slate-100 px-3 py-1.5 rounded-xl border border-slate-200">
              {staffListForAssignment.length} Total Registered Personnel
            </span>
          </div>

          <div className="overflow-x-auto">
            <table className="w-full text-left text-xs border-collapse">
              <thead>
                <tr className="bg-slate-50 text-slate-500 font-bold border-b border-slate-200">
                  <th className="py-3.5 px-4">Staff Member</th>
                  <th className="py-3.5 px-4">Role &amp; Specialization</th>
                  <th className="py-3.5 px-4">Work Email</th>
                  <th className="py-3.5 px-4">Assigned Branch Facility</th>
                  <th className="py-3.5 px-4">Allocation Status</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {staffListForAssignment.map((staff) => (
                  <tr key={staff.id} className="hover:bg-slate-50/60 transition">
                    <td className="py-3.5 px-4">
                      <div className="flex items-center gap-2">
                        <div className="w-7 h-7 rounded-lg bg-blue-100 text-blue-700 font-bold flex items-center justify-center text-xs">
                          {staff.name.charAt(0)}
                        </div>
                        <div>
                          <p className="font-bold text-slate-800">{staff.name}</p>
                          <p className="text-3xs text-slate-400 font-mono">ID: {staff.id}</p>
                        </div>
                      </div>
                    </td>
                    <td className="py-3.5 px-4">
                      <span className="px-2.5 py-1 bg-slate-100 text-slate-700 font-semibold rounded-lg text-2xs">
                        {staff.role}
                      </span>
                    </td>
                    <td className="py-3.5 px-4 text-slate-500 font-mono text-2xs">{staff.email}</td>
                    <td className="py-3.5 px-4">
                      <select
                        value={staff.branch_id}
                        onChange={(e) => handleStaffBranchChange(staff.id, Number(e.target.value))}
                        className="px-3 py-1.5 border border-slate-200 rounded-xl text-xs font-bold text-slate-700 bg-white focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none"
                      >
                        {allBranches.map((b) => (
                          <option key={b.id} value={b.id}>
                            {b.branch_code || b.code} - {b.name}
                          </option>
                        ))}
                      </select>
                    </td>
                    <td className="py-3.5 px-4">
                      <span className="text-emerald-700 font-bold text-3xs bg-emerald-50 px-2 py-0.5 rounded-md border border-emerald-200 inline-flex items-center gap-1">
                        <CheckCircle2 className="w-3.5 h-3.5 text-emerald-600" /> Active Roster
                      </span>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {/* TAB 4: INTER-BRANCH TRANSFERS */}
      {activeTab === 'transfers' && (
        <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-6 space-y-6">
          <div className="flex flex-col md:flex-row md:items-center justify-between gap-3 border-b border-slate-100 pb-4">
            <div>
              <h2 className="text-base font-black text-slate-900 flex items-center gap-2">
                <ArrowRightLeft className="w-5 h-5 text-blue-600" />
                Inter-Branch Cross-Facility Referrals &amp; Transfers
              </h2>
              <p className="text-xs text-slate-500 mt-1">
                Athletes traveling between regional facilities have their active treatment packages, biomechanical baselines, and health records seamlessly transferred.
              </p>
            </div>

            <button
              onClick={() => setShowNewTransferModal(true)}
              className="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-1.5 shadow-sm active:scale-95"
            >
              <Plus className="w-4 h-4" />
              <span>Initiate Branch Transfer</span>
            </button>
          </div>

          <div className="space-y-3">
            {transfersList.map(t => (
              <div
                key={t.id}
                className="p-5 rounded-2xl border border-slate-200/80 bg-slate-50/50 hover:bg-white hover:border-blue-300 transition flex flex-col md:flex-row md:items-center justify-between gap-4 shadow-2xs"
              >
                <div className="space-y-1.5">
                  <div className="flex items-center gap-2">
                    <span className="font-bold text-sm text-slate-900">{t.athlete_name}</span>
                    <span className="text-3xs font-extrabold uppercase bg-blue-100 text-blue-800 px-2 py-0.5 rounded-full">
                      {t.sport}
                    </span>
                    <span className="text-3xs text-slate-400 font-mono">Date: {t.date}</span>
                  </div>

                  <p className="text-xs text-slate-600 flex items-center gap-2">
                    <span className="font-mono font-bold bg-white px-2 py-0.5 rounded border border-slate-200 text-blue-700">
                      {t.from_branch}
                    </span>
                    <ArrowRightLeft className="w-3.5 h-3.5 text-slate-400 shrink-0" />
                    <span className="font-mono font-bold bg-white px-2 py-0.5 rounded border border-slate-200 text-emerald-700">
                      {t.to_branch}
                    </span>
                  </p>

                  <p className="text-2xs text-slate-500 max-w-xl">
                    <b>Clinical Note:</b> {t.reason}
                  </p>
                </div>

                <div className="flex items-center gap-3">
                  <span className={`px-3 py-1 rounded-full text-3xs font-black uppercase border ${
                    t.status === 'Completed'
                      ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                      : 'bg-amber-50 text-amber-700 border-amber-200'
                  }`}>
                    {t.status}
                  </span>
                </div>
              </div>
            ))}
          </div>
        </div>
      )}

      {/* EDIT BRANCH MODAL - ONLY THE 6 SPECIFIED FIELDS */}
      {editingBranch && (
        <div className="fixed inset-0 z-50 bg-slate-900/40 backdrop-blur-xs flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-lg w-full p-6 md:p-8 shadow-2xl border border-slate-100 max-h-[90vh] overflow-y-auto custom-scrollbar animate-in zoom-in-95 duration-150">
            <div className="flex items-center justify-between pb-4 border-b border-slate-100">
              <div className="flex items-center gap-2.5">
                <span className="p-2 bg-blue-50 text-blue-600 rounded-xl">
                  <Edit3 className="w-5 h-5" />
                </span>
                <div>
                  <h3 className="text-base font-black text-slate-900">Edit Branch</h3>
                  <p className="text-xs text-slate-500">{editingBranch.name}</p>
                </div>
              </div>
              <button
                onClick={() => setEditingBranch(null)}
                className="p-2 rounded-xl text-slate-400 hover:text-slate-600 hover:bg-slate-100"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            <form onSubmit={handleUpdateBranchSubmit} className="space-y-4 pt-4">
              {isEditSuccess && (
                <div className="p-3 bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-bold rounded-xl flex items-center gap-2">
                  <CheckCircle2 className="w-4 h-4 text-emerald-600" />
                  <span>Branch updated successfully!</span>
                </div>
              )}

              {editFormError && (
                <div className="p-3 bg-rose-50 border border-rose-200 text-rose-800 text-xs font-bold rounded-xl flex items-center gap-2">
                  <AlertTriangle className="w-4 h-4 text-rose-600" />
                  <span>{editFormError}</span>
                </div>
              )}

              {/* Field 1: Branch Code */}
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">Branch Code</label>
                <input
                  type="text"
                  required
                  value={editingBranch.branch_code || editingBranch.code || ''}
                  onChange={(e) => setEditingBranch({ ...editingBranch, branch_code: e.target.value.toUpperCase(), code: e.target.value.toUpperCase() })}
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-bold uppercase"
                />
              </div>

              {/* Field 2: Branch Name */}
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">Branch Name</label>
                <input
                  type="text"
                  required
                  value={editingBranch.name}
                  onChange={(e) => setEditingBranch({ ...editingBranch, name: e.target.value })}
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold"
                />
              </div>

              {/* Field 3: Branch Address */}
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">Branch Address</label>
                <textarea
                  required
                  rows={2}
                  value={editingBranch.address || ''}
                  onChange={(e) => setEditingBranch({ ...editingBranch, address: e.target.value })}
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold"
                />
              </div>

              {/* Field 4: Branch Head */}
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">Branch Head</label>
                <input
                  type="text"
                  required
                  value={editingBranch.contact_person || ''}
                  onChange={(e) => setEditingBranch({ ...editingBranch, contact_person: e.target.value })}
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold"
                />
              </div>

              {/* Field 5 & 6: Phone No & Email Address */}
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label className="block text-xs font-bold text-slate-700 mb-1">Phone No</label>
                  <input
                    type="text"
                    required
                    value={editingBranch.phone || ''}
                    onChange={(e) => setEditingBranch({ ...editingBranch, phone: e.target.value })}
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold"
                  />
                </div>
                <div>
                  <label className="block text-xs font-bold text-slate-700 mb-1">Email Address</label>
                  <input
                    type="email"
                    required
                    value={editingBranch.email || ''}
                    onChange={(e) => setEditingBranch({ ...editingBranch, email: e.target.value })}
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold"
                  />
                </div>
              </div>

              <div className="flex items-center gap-2 pt-4 border-t border-slate-100">
                <button
                  type="submit"
                  className="flex-1 py-2.5 bg-blue-600 text-white rounded-xl text-xs font-bold hover:bg-blue-700 transition"
                >
                  Save Changes
                </button>
                <button
                  type="button"
                  onClick={() => setEditingBranch(null)}
                  className="px-4 py-2.5 border border-slate-200 text-slate-600 rounded-xl text-xs font-bold hover:bg-slate-50"
                >
                  Cancel
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* DELETE CONFIRMATION MODAL */}
      {deletingBranch && (
        <div className="fixed inset-0 z-50 bg-slate-900/40 backdrop-blur-xs flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl border border-slate-100 animate-in zoom-in-95 duration-150">
            <div className="w-12 h-12 rounded-2xl bg-rose-50 text-rose-600 flex items-center justify-center mb-4">
              <Trash2 className="w-6 h-6" />
            </div>

            <h3 className="text-base font-black text-slate-900">Remove Branch?</h3>
            <p className="text-xs text-slate-500 mt-1">
              Are you sure you want to delete <b className="text-slate-800">{deletingBranch.name}</b> (<code>{deletingBranch.branch_code || deletingBranch.code}</code>)?
              This action cannot be undone.
            </p>

            {deleteError && (
              <div className="p-3 bg-rose-50 border border-rose-200 text-rose-800 text-xs font-bold rounded-xl mt-3">
                {deleteError}
              </div>
            )}

            <div className="flex items-center gap-2 mt-6">
              <button
                type="button"
                onClick={handleConfirmDelete}
                className="flex-1 py-2.5 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-xs font-bold transition"
              >
                Delete Branch
              </button>
              <button
                type="button"
                onClick={() => { setDeletingBranch(null); setDeleteError(null); }}
                className="px-4 py-2.5 border border-slate-200 text-slate-600 rounded-xl text-xs font-bold hover:bg-slate-50"
              >
                Cancel
              </button>
            </div>
          </div>
        </div>
      )}

      {/* NEW TRANSFER MODAL */}
      {showNewTransferModal && (
        <div className="fixed inset-0 z-50 bg-slate-900/40 backdrop-blur-xs flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-lg w-full p-6 md:p-8 shadow-2xl border border-slate-100 animate-in zoom-in-95 duration-150">
            <div className="flex items-center justify-between pb-4 border-b border-slate-100">
              <div className="flex items-center gap-2.5">
                <span className="p-2 bg-blue-50 text-blue-600 rounded-xl">
                  <ArrowRightLeft className="w-5 h-5" />
                </span>
                <div>
                  <h3 className="text-base font-black text-slate-900">Initiate Athlete Branch Transfer</h3>
                  <p className="text-xs text-slate-500">Cross-facility clinical handover record</p>
                </div>
              </div>
              <button
                onClick={() => setShowNewTransferModal(false)}
                className="p-2 rounded-xl text-slate-400 hover:text-slate-600 hover:bg-slate-100"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            <form onSubmit={handleCreateTransfer} className="space-y-4 pt-4">
              <div>
                <label className="block text-3xs uppercase font-bold text-slate-500 mb-1">Athlete Name</label>
                <input
                  type="text"
                  required
                  placeholder="e.g. Rohan Sharma"
                  value={newTransferForm.athlete_name}
                  onChange={(e) => setNewTransferForm({ ...newTransferForm, athlete_name: e.target.value })}
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold"
                />
              </div>

              <div>
                <label className="block text-3xs uppercase font-bold text-slate-500 mb-1">Sport / Discipline</label>
                <input
                  type="text"
                  placeholder="e.g. Cricket (Fast Bowler)"
                  value={newTransferForm.sport}
                  onChange={(e) => setNewTransferForm({ ...newTransferForm, sport: e.target.value })}
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold"
                />
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-3xs uppercase font-bold text-slate-500 mb-1">Source Facility</label>
                  <select
                    value={newTransferForm.from_branch}
                    onChange={(e) => setNewTransferForm({ ...newTransferForm, from_branch: e.target.value })}
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-bold text-slate-700 bg-white"
                  >
                    {allBranches.map(b => (
                      <option key={b.id} value={b.branch_code || b.code}>
                        {b.branch_code || b.code} - {b.name}
                      </option>
                    ))}
                  </select>
                </div>

                <div>
                  <label className="block text-3xs uppercase font-bold text-slate-500 mb-1">Destination Facility</label>
                  <select
                    value={newTransferForm.to_branch}
                    onChange={(e) => setNewTransferForm({ ...newTransferForm, to_branch: e.target.value })}
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-bold text-slate-700 bg-white"
                  >
                    {allBranches.map(b => (
                      <option key={b.id} value={b.branch_code || b.code}>
                        {b.branch_code || b.code} - {b.name}
                      </option>
                    ))}
                  </select>
                </div>
              </div>

              <div>
                <label className="block text-3xs uppercase font-bold text-slate-500 mb-1">Transfer &amp; Care Reason</label>
                <textarea
                  required
                  rows={3}
                  placeholder="e.g. Relocating for national training camp. Handover ongoing hydrotherapy and shoulder load management plan."
                  value={newTransferForm.reason}
                  onChange={(e) => setNewTransferForm({ ...newTransferForm, reason: e.target.value })}
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold"
                />
              </div>

              <div className="flex items-center gap-2 pt-2">
                <button
                  type="submit"
                  className="flex-1 py-2.5 bg-blue-600 text-white rounded-xl text-xs font-bold hover:bg-blue-700 transition"
                >
                  Log &amp; Authorize Transfer
                </button>
                <button
                  type="button"
                  onClick={() => setShowNewTransferModal(false)}
                  className="px-4 py-2.5 border border-slate-200 text-slate-600 rounded-xl text-xs font-bold hover:bg-slate-50"
                >
                  Cancel
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
};
