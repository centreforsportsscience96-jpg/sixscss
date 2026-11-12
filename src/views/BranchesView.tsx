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
  Layers,
  Activity,
  AlertTriangle,
  UserCheck
} from 'lucide-react';
import { Branch } from '../types';
import { DEMO_STAFF } from '../lib/supabase';

const AVAILABLE_FACILITY_OPTIONS = [
  'Biomechanics & 3D Motion Capture',
  'High-Performance S&C Gym',
  'Hydrotherapy & Recovery Pools',
  'Whole-Body Cryotherapy Chamber',
  'Sports Physiotherapy & Rehab Wing',
  'DEXA Body Composition & Bone Density',
  'Sports Nutrition & Metabolic Lab',
  'Sports Psychology & Neuro-Cognitive Lab',
  'Isokinetic Biodex Dynamometry',
  'High-Altitude Hypoxic Chamber',
  'Athletic Recovery & Cryo Lounge'
];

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
  const [selectedCityFilter, setSelectedCityFilter] = useState<string>('all');

  // Form State for Adding a New Branch
  const [newBranch, setNewBranch] = useState({
    code: '',
    name: '',
    city: 'Bengaluru',
    state: 'Karnataka',
    address: '',
    contact_person: '',
    phone: '',
    email: '',
    capacity: 30,
    is_active: true,
    facilities: [
      'Biomechanics & 3D Motion Capture',
      'High-Performance S&C Gym',
      'Sports Physiotherapy & Rehab Wing'
    ]
  });

  const [formError, setFormError] = useState<string | null>(null);
  const [isAddedSuccess, setIsAddedSuccess] = useState(false);

  // Edit Modal State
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

  // Unique list of cities for filter
  const uniqueCities = useMemo(() => {
    const set = new Set<string>();
    allBranches.forEach(b => {
      if (b.city) set.add(b.city);
    });
    return Array.from(set);
  }, [allBranches]);

  // Filtered branches list
  const filteredBranches = useMemo(() => {
    return allBranches.filter(b => {
      const q = searchTerm.toLowerCase();
      const matchesSearch = 
        !searchTerm ||
        b.name?.toLowerCase().includes(q) ||
        b.branch_code?.toLowerCase().includes(q) ||
        b.code?.toLowerCase().includes(q) ||
        b.city?.toLowerCase().includes(q) ||
        b.state?.toLowerCase().includes(q) ||
        b.contact_person?.toLowerCase().includes(q);

      const matchesStatus = 
        statusFilter === 'all' ||
        (statusFilter === 'active' && b.is_active) ||
        (statusFilter === 'inactive' && !b.is_active);

      const matchesCity = 
        selectedCityFilter === 'all' || 
        b.city?.toLowerCase() === selectedCityFilter.toLowerCase();

      return matchesSearch && matchesStatus && matchesCity;
    });
  }, [allBranches, searchTerm, statusFilter, selectedCityFilter]);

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
        // match branch_code to branch id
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

  // Handle Create Branch
  const handleCreateBranch = (e: React.FormEvent) => {
    e.preventDefault();
    setFormError(null);

    const cleanCode = newBranch.code.trim().toUpperCase();
    if (!cleanCode) {
      setFormError('Please provide a unique Branch Code.');
      return;
    }
    if (!newBranch.name.trim()) {
      setFormError('Please enter the Branch Facility Full Name.');
      return;
    }

    const branchToCreate: Branch = {
      id: Date.now(),
      branch_code: cleanCode,
      code: cleanCode,
      name: newBranch.name.trim(),
      city: newBranch.city.trim(),
      state: newBranch.state.trim(),
      address: newBranch.address.trim(),
      contact_person: newBranch.contact_person.trim() || 'Facility Director',
      phone: newBranch.phone.trim() || '+91 80 4567 8900',
      email: newBranch.email.trim() || `${cleanCode.toLowerCase()}@sixscss.com`,
      is_active: newBranch.is_active,
      capacity: Number(newBranch.capacity) || 30,
      facilities: newBranch.facilities,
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
      city: 'Bengaluru',
      state: 'Karnataka',
      address: '',
      contact_person: '',
      phone: '',
      email: '',
      capacity: 30,
      is_active: true,
      facilities: [
        'Biomechanics & 3D Motion Capture',
        'High-Performance S&C Gym',
        'Sports Physiotherapy & Rehab Wing'
      ]
    });

    setTimeout(() => {
      setIsAddedSuccess(false);
      setActiveTab('network');
    }, 1200);
  };

  // Toggle Facility Tag in Create Form
  const toggleFacilityTag = (tag: string) => {
    setNewBranch(prev => {
      const exists = prev.facilities.includes(tag);
      return {
        ...prev,
        facilities: exists
          ? prev.facilities.filter(t => t !== tag)
          : [...prev.facilities, tag]
      };
    });
  };

  // Toggle Facility Tag in Edit Form
  const toggleEditFacilityTag = (tag: string) => {
    if (!editingBranch) return;
    const current = editingBranch.facilities || [];
    const exists = current.includes(tag);
    setEditingBranch({
      ...editingBranch,
      facilities: exists ? current.filter(t => t !== tag) : [...current, tag]
    });
  };

  // Handle Edit Branch Submit
  const handleUpdateBranchSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    if (!editingBranch) return;
    setEditFormError(null);

    const cleanCode = (editingBranch.branch_code || editingBranch.code || '').trim().toUpperCase();
    if (!cleanCode || !editingBranch.name.trim()) {
      setEditFormError('Branch Code and Facility Full Name are required.');
      return;
    }

    updateBranch(editingBranch.id, {
      ...editingBranch,
      branch_code: cleanCode,
      code: cleanCode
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
      // Demo staff notification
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
                <h1 className="text-xl font-black text-slate-900 tracking-tight">Regional Branches & Facilities</h1>
                <span className="text-3xs font-extrabold uppercase bg-blue-100 text-blue-700 px-2 py-0.5 rounded-full border border-blue-200">
                  IT Master Console
                </span>
              </div>
              <p className="text-xs text-slate-500 mt-1 max-w-2xl">
                Configure physical sports science centers, establish facility leads, deploy clinical capabilities, and manage cross-facility clinical staff allocations.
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
            <span>+ Create New Branch</span>
          </button>
        </div>
      </div>

      {/* Metrics Summary Strip */}
      <div className="grid grid-cols-2 md:grid-cols-4 gap-4">
        <div className="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-2xs">
          <div className="flex items-center justify-between">
            <span className="text-3xs font-black uppercase text-slate-400 tracking-wider">Total Facilities</span>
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
          <p className="text-3xs text-slate-500 mt-0.5">Active & accepting athletes</p>
        </div>

        <div className="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-2xs">
          <div className="flex items-center justify-between">
            <span className="text-3xs font-black uppercase text-slate-400 tracking-wider">Cities Covered</span>
            <MapPin className="w-4 h-4 text-indigo-600" />
          </div>
          <p className="text-2xl font-black text-indigo-600 mt-1">{uniqueCities.length}</p>
          <p className="text-3xs text-slate-500 mt-0.5">Metropolitan regions</p>
        </div>

        <div className="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-2xs">
          <div className="flex items-center justify-between">
            <span className="text-3xs font-black uppercase text-slate-400 tracking-wider">Staff Deployed</span>
            <Users className="w-4 h-4 text-purple-600" />
          </div>
          <p className="text-2xl font-black text-purple-600 mt-1">
            {staffListForAssignment.length}
          </p>
          <p className="text-3xs text-slate-500 mt-0.5">Specialists & coordinators</p>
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
                placeholder="Search branch by name, code, city, lead..."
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

            <div className="flex flex-wrap items-center gap-2 w-full md:w-auto">
              <select
                value={selectedCityFilter}
                onChange={(e) => setSelectedCityFilter(e.target.value)}
                className="px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold text-slate-700 bg-white outline-none"
              >
                <option value="all">All Cities</option>
                {uniqueCities.map(city => (
                  <option key={city} value={city}>{city}</option>
                ))}
              </select>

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
          </div>

          {/* Cards Grid */}
          {filteredBranches.length === 0 ? (
            <div className="bg-white rounded-2xl border border-slate-200/80 p-12 text-center shadow-xs">
              <Building2 className="w-12 h-12 text-slate-300 mx-auto mb-3" />
              <h3 className="text-base font-bold text-slate-800">No Branch Facilities Match</h3>
              <p className="text-xs text-slate-500 mt-1 max-w-sm mx-auto">
                No regional branches found matching your search or filters. Try adjusting your query or add a new branch.
              </p>
              <button
                onClick={() => { setSearchTerm(''); setStatusFilter('all'); setSelectedCityFilter('all'); }}
                className="mt-4 px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-bold transition"
              >
                Reset Filters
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

                        {/* Status badge with 1-click toggle */}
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
                          {b.is_active ? 'Active' : 'Deactivated'}
                        </button>
                      </div>

                      <div>
                        <h3 className="text-sm font-bold text-slate-900 leading-snug">{b.name}</h3>
                        <p className="text-xs text-slate-500 mt-1 flex items-start gap-1.5">
                          <MapPin className="w-3.5 h-3.5 text-slate-400 shrink-0 mt-0.5" />
                          <span>{b.address ? `${b.address}, ` : ''}{b.city}, {b.state}</span>
                        </p>
                      </div>

                      {/* Contact metadata */}
                      <div className="space-y-1 text-2xs text-slate-600 pt-2.5 border-t border-slate-100">
                        {b.contact_person && (
                          <p className="flex items-center gap-1.5 font-medium text-slate-700">
                            <ShieldCheck className="w-3.5 h-3.5 text-indigo-500 shrink-0" />
                            <span>Lead: <b className="text-slate-900">{b.contact_person}</b></span>
                          </p>
                        )}
                        <p className="flex items-center gap-1.5">
                          <Phone className="w-3.5 h-3.5 text-slate-400 shrink-0" />
                          <span>{b.phone || '+91 80 4567 8900'}</span>
                        </p>
                        <p className="flex items-center gap-1.5">
                          <Mail className="w-3.5 h-3.5 text-slate-400 shrink-0" />
                          <span className="truncate">{b.email || 'centre@sixscss.com'}</span>
                        </p>
                      </div>

                      {/* Facilities tags */}
                      {b.facilities && b.facilities.length > 0 && (
                        <div className="pt-2 border-t border-slate-100">
                          <p className="text-3xs uppercase font-extrabold text-slate-400 mb-1.5">Capabilities</p>
                          <div className="flex flex-wrap gap-1">
                            {b.facilities.slice(0, 3).map(f => (
                              <span
                                key={f}
                                className="text-3xs bg-slate-100 text-slate-600 px-2 py-0.5 rounded-md font-semibold truncate max-w-[170px]"
                              >
                                {f}
                              </span>
                            ))}
                            {b.facilities.length > 3 && (
                              <span className="text-3xs bg-blue-50 text-blue-600 px-1.5 py-0.5 rounded-md font-bold">
                                +{b.facilities.length - 3} more
                              </span>
                            )}
                          </div>
                        </div>
                      )}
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
                          title="Delete branch facility"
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

      {/* TAB 2: CREATE BRANCH FORM */}
      {activeTab === 'add' && (
        <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-6 md:p-8 max-w-3xl">
          <div className="border-b border-slate-100 pb-4 mb-6">
            <h2 className="text-base font-black text-slate-900 flex items-center gap-2">
              <Building2 className="w-5 h-5 text-blue-600" />
              Register New Regional Branch Facility
            </h2>
            <p className="text-xs text-slate-500 mt-1">
              Add a new sports science center or regional hospital clinic node. Once saved, it will be immediately available in the branch selector, staff allocation matrix, and onboarding forms.
            </p>
          </div>

          <form onSubmit={handleCreateBranch} className="space-y-6">
            {isAddedSuccess && (
              <div className="p-4 bg-emerald-50 border border-emerald-200 rounded-xl text-emerald-800 text-xs font-bold flex items-center gap-2 animate-in fade-in duration-200">
                <CheckCircle2 className="w-5 h-5 text-emerald-600 shrink-0" />
                <span>Regional Branch created and registered to system! Redirecting to Network...</span>
              </div>
            )}

            {formError && (
              <div className="p-3 bg-rose-50 border border-rose-200 rounded-xl text-rose-800 text-xs font-bold flex items-center gap-2">
                <AlertTriangle className="w-4 h-4 text-rose-600 shrink-0" />
                <span>{formError}</span>
              </div>
            )}

            <div className="space-y-4">
              <h3 className="text-2xs uppercase tracking-wider font-extrabold text-blue-700">1. Facility Identity</h3>
              <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                  <label className="block text-3xs uppercase font-bold text-slate-500 mb-1">
                    Branch Code <span className="text-rose-500">*</span>
                  </label>
                  <input
                    type="text"
                    required
                    placeholder="e.g. HYD-EXP or DEL-01"
                    value={newBranch.code}
                    onChange={(e) => setNewBranch({ ...newBranch, code: e.target.value })}
                    className="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-xs font-bold uppercase tracking-wider focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none"
                  />
                  <p className="text-3xs text-slate-400 mt-1">Unique 3-7 character facility ID</p>
                </div>

                <div className="md:col-span-2">
                  <label className="block text-3xs uppercase font-bold text-slate-500 mb-1">
                    Branch Facility Full Name <span className="text-rose-500">*</span>
                  </label>
                  <input
                    type="text"
                    required
                    placeholder="e.g. Hyderabad Olympic Sports Science Centre"
                    value={newBranch.name}
                    onChange={(e) => setNewBranch({ ...newBranch, name: e.target.value })}
                    className="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-xs font-semibold focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none"
                  />
                </div>
              </div>

              <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                  <label className="block text-3xs uppercase font-bold text-slate-500 mb-1">
                    City <span className="text-rose-500">*</span>
                  </label>
                  <input
                    type="text"
                    required
                    placeholder="e.g. Hyderabad"
                    value={newBranch.city}
                    onChange={(e) => setNewBranch({ ...newBranch, city: e.target.value })}
                    className="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-xs font-semibold focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none"
                  />
                </div>

                <div>
                  <label className="block text-3xs uppercase font-bold text-slate-500 mb-1">
                    State <span className="text-rose-500">*</span>
                  </label>
                  <input
                    type="text"
                    required
                    placeholder="e.g. Telangana"
                    value={newBranch.state}
                    onChange={(e) => setNewBranch({ ...newBranch, state: e.target.value })}
                    className="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-xs font-semibold focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none"
                  />
                </div>
              </div>

              <div>
                <label className="block text-3xs uppercase font-bold text-slate-500 mb-1">
                  Street / Campus Address
                </label>
                <input
                  type="text"
                  placeholder="e.g. Gachibowli Athletic Stadium Complex, Old Mumbai Highway"
                  value={newBranch.address}
                  onChange={(e) => setNewBranch({ ...newBranch, address: e.target.value })}
                  className="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-xs font-semibold focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none"
                />
              </div>
            </div>

            <div className="space-y-4 pt-4 border-t border-slate-100">
              <h3 className="text-2xs uppercase tracking-wider font-extrabold text-blue-700">2. Operations & Contact</h3>
              
              <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                  <label className="block text-3xs uppercase font-bold text-slate-500 mb-1">
                    Facility Lead / HOD
                  </label>
                  <input
                    type="text"
                    placeholder="e.g. Dr. Rajesh Varma"
                    value={newBranch.contact_person}
                    onChange={(e) => setNewBranch({ ...newBranch, contact_person: e.target.value })}
                    className="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-xs font-semibold focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none"
                  />
                </div>

                <div>
                  <label className="block text-3xs uppercase font-bold text-slate-500 mb-1">
                    Official Phone
                  </label>
                  <input
                    type="text"
                    placeholder="+91 40 2345 6789"
                    value={newBranch.phone}
                    onChange={(e) => setNewBranch({ ...newBranch, phone: e.target.value })}
                    className="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-xs font-semibold focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none"
                  />
                </div>

                <div>
                  <label className="block text-3xs uppercase font-bold text-slate-500 mb-1">
                    Facility Email
                  </label>
                  <input
                    type="email"
                    placeholder="hyderabad@sixscss.com"
                    value={newBranch.email}
                    onChange={(e) => setNewBranch({ ...newBranch, email: e.target.value })}
                    className="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-xs font-semibold focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none"
                  />
                </div>
              </div>

              <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                  <label className="block text-3xs uppercase font-bold text-slate-500 mb-1">
                    Athlete Capacity (Concurrent Bay Limit)
                  </label>
                  <input
                    type="number"
                    min="5"
                    max="500"
                    value={newBranch.capacity}
                    onChange={(e) => setNewBranch({ ...newBranch, capacity: Number(e.target.value) })}
                    className="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-xs font-semibold focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none"
                  />
                </div>

                <div className="flex items-center gap-3 pt-6">
                  <label className="relative inline-flex items-center cursor-pointer">
                    <input
                      type="checkbox"
                      checked={newBranch.is_active}
                      onChange={(e) => setNewBranch({ ...newBranch, is_active: e.target.checked })}
                      className="sr-only peer"
                    />
                    <div className="w-11 h-6 bg-slate-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-emerald-600"></div>
                  </label>
                  <div>
                    <p className="text-xs font-bold text-slate-800">Operational Active Status</p>
                    <p className="text-3xs text-slate-500">Allow booking and athlete registrations immediately</p>
                  </div>
                </div>
              </div>
            </div>

            {/* Specialities Checkboxes */}
            <div className="space-y-3 pt-4 border-t border-slate-100">
              <h3 className="text-2xs uppercase tracking-wider font-extrabold text-blue-700">
                3. Clinical Specialities & Labs Configured
              </h3>
              <p className="text-3xs text-slate-500">Click to tag capabilities available at this regional facility:</p>
              
              <div className="flex flex-wrap gap-2">
                {AVAILABLE_FACILITY_OPTIONS.map(opt => {
                  const selected = newBranch.facilities.includes(opt);
                  return (
                    <button
                      type="button"
                      key={opt}
                      onClick={() => toggleFacilityTag(opt)}
                      className={`px-3 py-1.5 rounded-xl text-xs font-bold transition flex items-center gap-1.5 ${
                        selected
                          ? 'bg-blue-600 text-white shadow-xs'
                          : 'bg-slate-100 text-slate-600 hover:bg-slate-200'
                      }`}
                    >
                      {selected && <Check className="w-3.5 h-3.5" />}
                      <span>{opt}</span>
                    </button>
                  );
                })}
              </div>
            </div>

            <div className="flex items-center gap-3 pt-6 border-t border-slate-100">
              <button
                type="submit"
                className="px-6 py-3 bg-[#005af5] text-white rounded-xl text-xs font-black uppercase tracking-wider hover:bg-blue-700 transition shadow-sm active:scale-95 flex items-center gap-2"
              >
                <Building2 className="w-4 h-4" />
                Register Regional Facility
              </button>
              <button
                type="button"
                onClick={() => setActiveTab('network')}
                className="px-5 py-3 border border-slate-200 text-slate-600 rounded-xl text-xs font-bold hover:bg-slate-50 transition"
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
                Specialist & Staff Facility Allocation Matrix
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
                  <th className="py-3.5 px-4">Role & Specialization</th>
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
                Inter-Branch Cross-Facility Referrals & Transfers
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

      {/* EDIT BRANCH MODAL */}
      {editingBranch && (
        <div className="fixed inset-0 z-50 bg-slate-900/40 backdrop-blur-xs flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-2xl w-full p-6 md:p-8 shadow-2xl border border-slate-100 max-h-[90vh] overflow-y-auto custom-scrollbar animate-in zoom-in-95 duration-150">
            <div className="flex items-center justify-between pb-4 border-b border-slate-100">
              <div className="flex items-center gap-2.5">
                <span className="p-2 bg-blue-50 text-blue-600 rounded-xl">
                  <Edit3 className="w-5 h-5" />
                </span>
                <div>
                  <h3 className="text-base font-black text-slate-900">Edit Branch Facility Details</h3>
                  <p className="text-xs text-slate-500">Update operational records for {editingBranch.name}</p>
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

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-3xs uppercase font-bold text-slate-500 mb-1">Branch Code</label>
                  <input
                    type="text"
                    required
                    value={editingBranch.branch_code || editingBranch.code || ''}
                    onChange={(e) => setEditingBranch({ ...editingBranch, branch_code: e.target.value.toUpperCase(), code: e.target.value.toUpperCase() })}
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-bold uppercase"
                  />
                </div>
                <div>
                  <label className="block text-3xs uppercase font-bold text-slate-500 mb-1">City</label>
                  <input
                    type="text"
                    required
                    value={editingBranch.city}
                    onChange={(e) => setEditingBranch({ ...editingBranch, city: e.target.value })}
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold"
                  />
                </div>
              </div>

              <div>
                <label className="block text-3xs uppercase font-bold text-slate-500 mb-1">Facility Full Name</label>
                <input
                  type="text"
                  required
                  value={editingBranch.name}
                  onChange={(e) => setEditingBranch({ ...editingBranch, name: e.target.value })}
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold"
                />
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-3xs uppercase font-bold text-slate-500 mb-1">State</label>
                  <input
                    type="text"
                    value={editingBranch.state}
                    onChange={(e) => setEditingBranch({ ...editingBranch, state: e.target.value })}
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold"
                  />
                </div>
                <div>
                  <label className="block text-3xs uppercase font-bold text-slate-500 mb-1">Facility Lead / HOD</label>
                  <input
                    type="text"
                    value={editingBranch.contact_person || ''}
                    onChange={(e) => setEditingBranch({ ...editingBranch, contact_person: e.target.value })}
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold"
                  />
                </div>
              </div>

              <div>
                <label className="block text-3xs uppercase font-bold text-slate-500 mb-1">Street Address</label>
                <input
                  type="text"
                  value={editingBranch.address || ''}
                  onChange={(e) => setEditingBranch({ ...editingBranch, address: e.target.value })}
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold"
                />
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-3xs uppercase font-bold text-slate-500 mb-1">Phone</label>
                  <input
                    type="text"
                    value={editingBranch.phone || ''}
                    onChange={(e) => setEditingBranch({ ...editingBranch, phone: e.target.value })}
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold"
                  />
                </div>
                <div>
                  <label className="block text-3xs uppercase font-bold text-slate-500 mb-1">Email</label>
                  <input
                    type="email"
                    value={editingBranch.email || ''}
                    onChange={(e) => setEditingBranch({ ...editingBranch, email: e.target.value })}
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold"
                  />
                </div>
              </div>

              {/* Edit capabilities */}
              <div>
                <label className="block text-3xs uppercase font-bold text-slate-500 mb-1.5">Capabilities & Labs</label>
                <div className="flex flex-wrap gap-1.5">
                  {AVAILABLE_FACILITY_OPTIONS.map(opt => {
                    const sel = (editingBranch.facilities || []).includes(opt);
                    return (
                      <button
                        type="button"
                        key={opt}
                        onClick={() => toggleEditFacilityTag(opt)}
                        className={`px-2.5 py-1 rounded-lg text-3xs font-bold transition flex items-center gap-1 ${
                          sel ? 'bg-blue-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'
                        }`}
                      >
                        {sel && <Check className="w-3 h-3" />}
                        <span>{opt}</span>
                      </button>
                    );
                  })}
                </div>
              </div>

              <div className="flex items-center gap-3 pt-2">
                <label className="relative inline-flex items-center cursor-pointer">
                  <input
                    type="checkbox"
                    checked={editingBranch.is_active}
                    onChange={(e) => setEditingBranch({ ...editingBranch, is_active: e.target.checked })}
                    className="sr-only peer"
                  />
                  <div className="w-9 h-5 bg-slate-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-emerald-600"></div>
                </label>
                <span className="text-xs font-bold text-slate-700">Active Operational Status</span>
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

            <h3 className="text-base font-black text-slate-900">Remove Branch Facility?</h3>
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
                        {b.branch_code || b.code} - {b.city}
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
                        {b.branch_code || b.code} - {b.city}
                      </option>
                    ))}
                  </select>
                </div>
              </div>

              <div>
                <label className="block text-3xs uppercase font-bold text-slate-500 mb-1">Transfer & Care Reason</label>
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
