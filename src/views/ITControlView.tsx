import React, { useState } from 'react';
import { 
  ShieldCheck, 
  Key, 
  Lock, 
  Unlock, 
  Server, 
  Database, 
  RefreshCw, 
  AlertCircle, 
  CheckCircle, 
  Search, 
  LifeBuoy, 
  FileEdit, 
  DollarSign, 
  Download, 
  Plus, 
  MapPin, 
  Building, 
  Users, 
  Phone, 
  Mail, 
  UserCheck, 
  Check, 
  X,
  UserPlus,
  Trash2,
  ReceiptText
} from 'lucide-react';
import { useAuth } from '../context/AuthContext';
import { OfficialPayslipModal } from '../components/OfficialPayslipModal';
import {
  canUserEditPayslip,
  buildMergedStaffDirectory,
  resolveStaffPayslip,
  isPayrollMonthPublished,
  setPayrollMonthPublished,
  fetchAllPayrollSettingsFromDb,
  ResolvedStaffPayslip,
} from '../lib/payrollService';
import { 
  DEMO_STAFF, 
  DEMO_IT_TICKETS, 
  DEMO_REPORT_UNLOCKS, 
  DEMO_BRANCHES, 
  DEMO_USERS, 
  isSupabaseConfigured 
} from '../lib/supabase';
import { ITTicket, ReportUnlockRequest, Branch, UserAccount, SystemAuditLog, SpecialistDepartmentMapping } from '../types';
import { loadAuditLogs } from '../lib/auditLogger';
import { loadSpecialistDepartmentMappings } from '../lib/departmentManagement';

export const ITControlView: React.FC = () => {
  const { 
    user,
    role,
    usersList, 
    createUser, 
    updateUser, 
    deleteUser, 
    branchesList, 
    addBranch 
  } = useAuth();

  const [activeTab, setActiveTab] = useState<'matrix' | 'branches' | 'tickets' | 'unlocks' | 'payroll' | 'audit'>('matrix');
  const [auditLogs, setAuditLogs] = useState<SystemAuditLog[]>([]);
  const [mappings, setMappings] = useState<SpecialistDepartmentMapping[]>([]);
  const users = usersList;
  const branches = branchesList;
  const [tickets, setTickets] = useState<ITTicket[]>(DEMO_IT_TICKETS);
  const [unlocks, setUnlocks] = useState<ReportUnlockRequest[]>(DEMO_REPORT_UNLOCKS);
  const [search, setSearch] = useState('');
  const [payrollMonth, setPayrollMonth] = useState('2026-11');
  const [selectedPayslip, setSelectedPayslip] = useState<ResolvedStaffPayslip | null>(null);
  const [payrollRevision, setPayrollRevision] = useState(0);

  const canEditPayslip = canUserEditPayslip(role, user?.email, (user as any)?.username);
  const isMonthPublished = isPayrollMonthPublished(payrollMonth);

  const payrollStaff = React.useMemo(() => {
    void payrollRevision;
    return buildMergedStaffDirectory(usersList).map((s, idx) =>
      resolveStaffPayslip(
        {
          id: s.id,
          staff_id: s.staff_id,
          name: s.full_name,
          email: s.email,
          role: s.designation,
          department: s.department_name,
          location: s.location,
        },
        payrollMonth,
        idx
      )
    );
  }, [usersList, payrollMonth, payrollRevision]);

  React.useEffect(() => {
    void fetchAllPayrollSettingsFromDb();
    const onPayrollUpdated = () => setPayrollRevision((r) => r + 1);
    window.addEventListener('sixs-payroll-updated', onPayrollUpdated);
    return () => window.removeEventListener('sixs-payroll-updated', onPayrollUpdated);
  }, []);

  React.useEffect(() => {
    loadAuditLogs().then(setAuditLogs);
    loadSpecialistDepartmentMappings().then(setMappings);
  }, [activeTab]);
  
  // New User Account Modal
  const [showUserModal, setShowUserModal] = useState(false);
  const [isCreatingUser, setIsCreatingUser] = useState(false);
  const [userFormError, setUserFormError] = useState('');
  const [userForm, setUserForm] = useState({
    full_name: '',
    username: '',
    email: '',
    password: '',
    role: 'Specialist',
    branch_id: branchesList[0]?.id || 1,
    ams_permission: true,
    centre_head_permission: false,
    is_active: true,
    is_locked: false
  });

  // New Branch Modal
  const [showBranchModal, setShowBranchModal] = useState(false);
  const [branchForm, setBranchForm] = useState({
    branch_code: '',
    name: '',
    address: '',
    contact_person: '',
    phone: '',
    email: '',
    is_active: true
  });

  // Assign User to Branch Modal
  const [showAssignUserModal, setShowAssignUserModal] = useState(false);
  const [selectedBranchForAssign, setSelectedBranchForAssign] = useState<Branch | null>(null);
  const [userToAssignId, setUserToAssignId] = useState<string>(usersList[0]?.id || '1');

  // Ticket Modal
  const [showTicketModal, setShowTicketModal] = useState(false);
  const [ticketForm, setTicketForm] = useState({
    requested_by: 'Dr. Arunkumar',
    department: 'Physiotherapy',
    category: 'Hardware/Printer' as ITTicket['category'],
    priority: 'Medium' as ITTicket['priority'],
    subject: '',
    description: ''
  });

  const togglePermission = (id: string, field: 'ams_permission' | 'centre_head_permission' | 'is_active') => {
    const userToUpdate = users.find(u => u.id === id);
    if (userToUpdate) {
      updateUser(id, { [field]: !userToUpdate[field] });
    }
  };

  const toggleLock = (id: string) => {
    const userToUpdate = users.find(u => u.id === id);
    if (userToUpdate) {
      updateUser(id, { is_locked: !userToUpdate.is_locked });
    }
  };

  const assignUserToBranch = (userId: string, branchId: number) => {
    const targetBranch = branches.find(b => b.id === branchId);
    if (!targetBranch) return;

    updateUser(userId, {
      branch_id: targetBranch.id,
      branch_name: targetBranch.name
    });
  };

  const handleCreateUser = async (e: React.FormEvent) => {
    e.preventDefault();
    setUserFormError('');
    if (!userForm.full_name.trim() || !userForm.username.trim() || !userForm.password.trim()) {
      setUserFormError('Please enter full name, username, and password.');
      return;
    }
    if (userForm.password.trim().length < 6) {
      setUserFormError('Password must be at least 6 characters long.');
      return;
    }

    const cleanUsername = userForm.username.trim();
    const derivedEmail =
      userForm.email.trim() ||
      (cleanUsername.includes('@')
        ? cleanUsername.toLowerCase()
        : `${cleanUsername.toLowerCase().replace(/[^a-z0-9._-]/g, '') || 'user'}@sixscss.com`);

    setIsCreatingUser(true);
    try {
      const branch = branches.find(b => b.id === Number(userForm.branch_id)) || branches[0];
      const res = await createUser({
        username: cleanUsername,
        role: userForm.role,
        full_name: userForm.full_name.trim(),
        email: derivedEmail,
        password: userForm.password.trim(),
        branch_id: branch?.id || 1,
        branch_name: branch?.name || 'Main Centre',
        is_active: userForm.is_active,
        is_locked: false,
        ams_permission: userForm.ams_permission,
        centre_head_permission: userForm.centre_head_permission
      });

      if (!res.success) {
        setUserFormError(res.message || 'Failed to create user account in database.');
        return;
      }

      const createdName = userForm.full_name;
      const createdRole = userForm.role;
      setShowUserModal(false);
      setUserForm({
        full_name: '',
        username: '',
        email: '',
        password: '',
        role: 'Specialist',
        branch_id: branches[0]?.id || 1,
        ams_permission: true,
        centre_head_permission: false,
        is_active: true,
        is_locked: false
      });
      alert(`User "${createdName}" (@${cleanUsername}) saved to database! They can now log in under role "${createdRole}".`);
    } finally {
      setIsCreatingUser(false);
    }
  };

  const handleDeleteUser = (id: string, name: string) => {
    if (confirm(`Are you sure you want to remove user account "${name}"?`)) {
      deleteUser(id);
    }
  };

  const handleCreateBranch = (e: React.FormEvent) => {
    e.preventDefault();
    if (!branchForm.branch_code || !branchForm.name || !branchForm.address || !branchForm.contact_person || !branchForm.phone || !branchForm.email) {
      alert('Please fill in all 6 branch fields.');
      return;
    }

    const newBranch: Branch = {
      id: branches.length + 1,
      branch_code: branchForm.branch_code.toUpperCase().trim(),
      name: branchForm.name.trim(),
      city: '',
      state: '',
      address: branchForm.address.trim(),
      contact_person: branchForm.contact_person.trim(),
      phone: branchForm.phone.trim(),
      email: branchForm.email.trim(),
      is_active: true,
      staff_count: 0,
      athlete_count: 0,
      created_at: new Date().toISOString().split('T')[0]
    };

    addBranch(newBranch);
    setShowBranchModal(false);
    setBranchForm({
      branch_code: '',
      name: '',
      address: '',
      contact_person: '',
      phone: '',
      email: '',
      is_active: true
    });
    alert(`Branch "${newBranch.name}" created successfully! Users can now be assigned to this branch.`);
  };

  const handleExecuteAssignUser = (e: React.FormEvent) => {
    e.preventDefault();
    if (!selectedBranchForAssign) return;

    assignUserToBranch(userToAssignId, selectedBranchForAssign.id);
    const assignedUser = users.find(u => u.id === userToAssignId);
    setShowAssignUserModal(false);
    alert(`Assigned ${assignedUser?.full_name || 'User'} to "${selectedBranchForAssign.name}".`);
  };

  const handleResolveTicket = (id: number) => {
    setTickets(tickets.map(t => t.id === id ? { ...t, status: 'Resolved' } : t));
  };

  const handleUnlockDecision = (id: number, decision: 'Granted' | 'Rejected') => {
    setUnlocks(unlocks.map(u => u.id === id ? { ...u, status: decision } : u));
    alert(`Report unlock request ${decision.toLowerCase()}! Specialist will be notified.`);
  };

  const handleCreateTicket = (e: React.FormEvent) => {
    e.preventDefault();
    if (!ticketForm.subject) return;

    const newTck: ITTicket = {
      id: tickets.length + 1,
      ticket_code: `IT-TCK-${100 + tickets.length + 1}`,
      requested_by: ticketForm.requested_by,
      department: ticketForm.department,
      category: ticketForm.category,
      priority: ticketForm.priority,
      subject: ticketForm.subject,
      description: ticketForm.description,
      status: 'Open',
      created_at: new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })
    };

    setTickets([...tickets, newTck]);
    setShowTicketModal(false);
    setTicketForm({
      requested_by: 'Dr. Arunkumar',
      department: 'Physiotherapy',
      category: 'Hardware/Printer',
      priority: 'Medium',
      subject: '',
      description: ''
    });
  };

  const exportSalaryCSV = () => {
    const headers = 'Staff ID,Name,Designation,Department,Month,Basic Salary,Allowances,Deductions,Net Salary\n';
    const rows = payrollStaff.map((s) => {
      return `"${s.employee_number}","${s.name}","${s.designation}","${s.function_dept}","${payrollMonth}",${s.basicPay},${s.allowances},${s.totalDeductions},${s.netPay}`;
    }).join('\n');
    const blob = new Blob([headers + rows], { type: 'text/csv' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `CSS_Staff_Payroll_Register_${payrollMonth}.csv`;
    a.click();
  };

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
        <div>
          <div className="flex items-center gap-2">
            <ShieldCheck className="w-6 h-6 text-slate-800" />
            <h2 className="text-xl font-extrabold text-slate-900 tracking-tight">IT Control Panel & Security Console</h2>
          </div>
          <p className="text-2xs text-slate-500 mt-0.5">
            System administration, branch regional node creation, user branch assignments, permission matrix, and helpdesk tickets
          </p>
        </div>

        <div className="flex items-center gap-2">
          <button
            onClick={() => setShowUserModal(true)}
            className="px-3.5 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-1.5 shadow-sm"
          >
            <UserPlus className="w-4 h-4" /> Create User
          </button>
          <button
            onClick={() => setShowBranchModal(true)}
            className="px-3.5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-1.5 shadow-sm"
          >
            <Plus className="w-4 h-4" /> Create New Branch
          </button>
          <button
            onClick={() => setShowTicketModal(true)}
            className="px-4 py-2 bg-slate-900 hover:bg-black text-white rounded-xl text-xs font-bold transition flex items-center gap-1.5 shadow-sm"
          >
            <LifeBuoy className="w-4 h-4 text-emerald-400" /> Submit IT Help Ticket
          </button>
        </div>
      </div>

      {/* Infrastructure Status Banner */}
      <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs">
          <div className="flex items-center justify-between">
            <span className="text-2xs font-bold uppercase tracking-wider text-slate-500">Database Engine</span>
            <Database className="w-4 h-4 text-emerald-600" />
          </div>
          <p className="text-base font-black text-slate-900 mt-2">Supabase PostgreSQL</p>
          <span className="inline-flex items-center gap-1 text-3xs font-semibold text-emerald-600 mt-1">
            <CheckCircle className="w-3 h-3" /> Cloud Hosted (Production Active)
          </span>
        </div>

        <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs">
          <div className="flex items-center justify-between">
            <span className="text-2xs font-bold uppercase tracking-wider text-slate-500">Active Branches</span>
            <Building className="w-4 h-4 text-emerald-600" />
          </div>
          <p className="text-base font-black text-slate-900 mt-2">{branches.length} Regional Facilities</p>
          <span className="text-3xs text-slate-400 mt-1">Multi-location user allocation active</span>
        </div>

        <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs">
          <div className="flex items-center justify-between">
            <span className="text-2xs font-bold uppercase tracking-wider text-slate-500">Security Architecture</span>
            <Key className="w-4 h-4 text-blue-600" />
          </div>
          <p className="text-base font-black text-slate-900 mt-2">RLS & Role Matrix</p>
          <span className="text-3xs text-slate-400 mt-1">11 System Access Roles Protected</span>
        </div>
      </div>

      {/* Tabs */}
      <div className="flex flex-wrap gap-2 border-b border-slate-200 pb-3">
        <button
          onClick={() => setActiveTab('matrix')}
          className={`px-4 py-2.5 rounded-xl text-xs font-bold transition flex items-center gap-2 ${
            activeTab === 'matrix'
              ? 'bg-slate-900 text-white shadow-sm'
              : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
          }`}
        >
          <ShieldCheck className="w-4 h-4" />
          User Permissions & Branch Mapping ({users.length})
        </button>

        <button
          onClick={() => setActiveTab('branches')}
          className={`px-4 py-2.5 rounded-xl text-xs font-bold transition flex items-center gap-2 ${
            activeTab === 'branches'
              ? 'bg-slate-900 text-white shadow-sm'
              : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
          }`}
        >
          <Building className="w-4 h-4" />
          Branches & Regional Centres ({branches.length})
        </button>

        <button
          onClick={() => setActiveTab('tickets')}
          className={`px-4 py-2.5 rounded-xl text-xs font-bold transition flex items-center gap-2 ${
            activeTab === 'tickets'
              ? 'bg-slate-900 text-white shadow-sm'
              : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
          }`}
        >
          <LifeBuoy className="w-4 h-4" />
          IT Helpdesk Tickets ({tickets.filter(t => t.status !== 'Resolved').length} Open)
        </button>

        <button
          onClick={() => setActiveTab('unlocks')}
          className={`px-4 py-2.5 rounded-xl text-xs font-bold transition flex items-center gap-2 ${
            activeTab === 'unlocks'
              ? 'bg-slate-900 text-white shadow-sm'
              : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
          }`}
        >
          <FileEdit className="w-4 h-4" />
          Clinical Report Unlock Requests ({unlocks.filter(u => u.status === 'Pending').length} Pending)
        </button>

        <button
          onClick={() => setActiveTab('payroll')}
          className={`px-4 py-2.5 rounded-xl text-xs font-bold transition flex items-center gap-2 ${
            activeTab === 'payroll'
              ? 'bg-slate-900 text-white shadow-sm'
              : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
          }`}
        >
          <DollarSign className="w-4 h-4" />
          Staff Payroll & Salary Structure
        </button>

        <button
          onClick={() => setActiveTab('audit')}
          className={`px-4 py-2.5 rounded-xl text-xs font-bold transition flex items-center gap-2 ${
            activeTab === 'audit'
              ? 'bg-slate-900 text-white shadow-sm'
              : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
          }`}
        >
          <ShieldCheck className="w-4 h-4" />
          System Audit Logs ({auditLogs.length})
        </button>
      </div>

      {/* ------------------------------------------------------------- */}
      {/* TAB 1: USERS & PERMISSIONS MATRIX + BRANCH ASSIGNMENT */}
      {/* ------------------------------------------------------------- */}
      {activeTab === 'matrix' && (
        <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
          <div className="p-4 border-b border-slate-100 flex items-center justify-between">
            <div>
              <h3 className="font-extrabold text-slate-900 text-sm">System Users & Assigned Branches</h3>
              <p className="text-3xs text-slate-400">Assign users to their designated facility branch to prevent cross-location confusion</p>
            </div>
            <div className="flex items-center gap-3">
              <span className="text-2xs font-bold text-slate-400">{users.length} Active System Accounts</span>
              <button
                onClick={() => setShowUserModal(true)}
                className="px-3 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-1.5 shadow-xs"
              >
                <Plus className="w-3.5 h-3.5" /> + Create User Account
              </button>
            </div>
          </div>

          <table className="w-full text-left text-xs">
            <thead className="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200">
              <tr>
                <th className="px-5 py-3.5">User</th>
                <th className="px-5 py-3.5">System Role</th>
                <th className="px-5 py-3.5">Assigned Branch (Facility)</th>
                <th className="px-5 py-3.5">Centre Head Authority</th>
                <th className="px-5 py-3.5">Lockout Status</th>
                <th className="px-5 py-3.5 text-right">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {users.map(u => (
                <tr key={u.id} className="hover:bg-slate-50/50">
                  <td className="px-5 py-3.5">
                    <p className="font-bold text-slate-900">{u.full_name}</p>
                    <p className="text-3xs text-slate-400 font-mono">@{u.username} • {u.email}</p>
                    {u.password && (
                      <p className="text-3xs text-slate-500 font-mono">
                        Pwd: <span className="font-semibold text-slate-700">{u.password}</span>
                      </p>
                    )}
                  </td>
                  <td className="px-5 py-3.5 font-bold text-slate-700">{u.role}</td>
                  <td className="px-5 py-3.5">
                    <select
                      value={u.branch_id}
                      onChange={(e) => assignUserToBranch(u.id, Number(e.target.value))}
                      className="text-xs bg-slate-50 border border-slate-200 rounded-xl p-1.5 font-bold text-slate-800 outline-none focus:ring-2 focus:ring-emerald-500"
                    >
                      {branches.map(b => (
                        <option key={b.id} value={b.id}>
                          {b.branch_code} - {b.city}
                        </option>
                      ))}
                    </select>
                  </td>
                  <td className="px-5 py-3.5">
                    <button
                      onClick={() => togglePermission(u.id, 'centre_head_permission')}
                      className={`px-2.5 py-1 rounded-lg text-3xs font-bold transition ${
                        u.centre_head_permission
                          ? 'bg-blue-100 text-blue-800'
                          : 'bg-slate-100 text-slate-400'
                      }`}
                    >
                      {u.centre_head_permission ? 'Granted' : 'Revoked'}
                    </button>
                  </td>
                  <td className="px-5 py-3.5">
                    {u.is_locked ? (
                      <span className="inline-flex items-center gap-1 text-rose-600 font-bold text-3xs">
                        <Lock className="w-3 h-3" /> Locked Out
                      </span>
                    ) : (
                      <span className="inline-flex items-center gap-1 text-emerald-600 font-bold text-3xs">
                        <Unlock className="w-3 h-3" /> Normal
                      </span>
                    )}
                  </td>
                  <td className="px-5 py-3.5 text-right">
                    <div className="flex items-center justify-end gap-1.5">
                      <button
                        onClick={() => toggleLock(u.id)}
                        className={`px-3 py-1 rounded-xl font-bold text-2xs transition ${
                          u.is_locked
                            ? 'bg-emerald-600 text-white hover:bg-emerald-700'
                            : 'bg-slate-100 text-slate-700 hover:bg-rose-50 hover:text-rose-600'
                        }`}
                      >
                        {u.is_locked ? 'Unlock' : 'Lock'}
                      </button>
                      {u.id !== '1' && (
                        <button
                          onClick={() => handleDeleteUser(u.id, u.full_name)}
                          title="Delete User Account"
                          className="p-1.5 text-slate-400 hover:text-rose-600 rounded-lg hover:bg-rose-50 transition"
                        >
                          <Trash2 className="w-3.5 h-3.5" />
                        </button>
                      )}
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* TAB 2: BRANCHES & REGIONAL CENTRES */}
      {/* ------------------------------------------------------------- */}
      {activeTab === 'branches' && (
        <div className="space-y-6">
          <div className="flex items-center justify-between">
            <div>
              <h3 className="font-extrabold text-sm text-slate-900">Configured Branches & Regional Facility Nodes</h3>
              <p className="text-3xs text-slate-400">Created by IT Support to partition staff, clinical schedules, and patient files across physical centres</p>
            </div>
            <button
              onClick={() => setShowBranchModal(true)}
              className="px-3.5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-1.5 shadow-sm"
            >
              <Plus className="w-4 h-4" /> Add Regional Branch
            </button>
          </div>

          <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
            {branches.map(branch => {
              const assignedStaff = users.filter(u => u.branch_id === branch.id);
              return (
                <div key={branch.id} className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs space-y-4 flex flex-col justify-between">
                  <div className="space-y-3">
                    <div className="flex items-center justify-between">
                      <span className="font-mono text-3xs font-extrabold uppercase px-2 py-0.5 bg-emerald-50 text-emerald-800 rounded border border-emerald-200">
                        {branch.branch_code}
                      </span>
                      <span className={`px-2 py-0.5 rounded text-3xs font-bold ${
                        branch.is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-500'
                      }`}>
                        {branch.is_active ? 'Active Centre' : 'Inactive'}
                      </span>
                    </div>

                    <div>
                      <h4 className="font-extrabold text-slate-900 text-base">{branch.name}</h4>
                      <p className="text-xs text-slate-600 font-semibold">{branch.city}, {branch.state}</p>
                    </div>

                    <div className="space-y-1.5 text-xs bg-slate-50 p-3 rounded-xl border border-slate-100">
                      <p className="text-3xs text-slate-500 leading-relaxed">{branch.address}</p>
                      <div className="pt-1.5 border-t border-slate-200/60 flex items-center justify-between text-3xs text-slate-600">
                        <span>Lead: <strong className="text-slate-800">{branch.contact_person}</strong></span>
                        <span className="font-mono">{branch.phone}</span>
                      </div>
                    </div>

                    <div className="space-y-1.5 pt-1">
                      <div className="flex justify-between items-center text-2xs font-bold text-slate-600">
                        <span>Assigned Staff & Specialists ({assignedStaff.length})</span>
                      </div>
                      <div className="flex flex-wrap gap-1">
                        {assignedStaff.map(s => (
                          <span key={s.id} className="px-2 py-0.5 bg-blue-50 text-blue-700 text-3xs font-bold rounded-lg border border-blue-100">
                            {s.full_name}
                          </span>
                        ))}
                        {assignedStaff.length === 0 && (
                          <span className="text-3xs text-slate-400 italic">No users currently assigned</span>
                        )}
                      </div>
                    </div>
                  </div>

                  <div className="pt-3 border-t border-slate-100 flex items-center justify-between">
                    <button
                      onClick={() => {
                        setSelectedBranchForAssign(branch);
                        setShowAssignUserModal(true);
                      }}
                      className="px-3 py-1.5 bg-slate-100 hover:bg-emerald-50 text-slate-700 hover:text-emerald-700 rounded-lg text-2xs font-bold transition flex items-center gap-1"
                    >
                      <UserCheck className="w-3.5 h-3.5" /> Assign Users
                    </button>
                    <span className="text-3xs text-slate-400 font-mono">Created {branch.created_at}</span>
                  </div>
                </div>
              );
            })}
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* TAB 3: IT HELPDESK TICKETS */}
      {/* ------------------------------------------------------------- */}
      {activeTab === 'tickets' && (
        <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden p-5 space-y-4">
          <div className="flex items-center justify-between border-b border-slate-100 pb-3">
            <div>
              <h3 className="font-extrabold text-sm text-slate-900">Internal Helpdesk & Hardware/Software Tickets</h3>
              <p className="text-3xs text-slate-400">Issues reported by clinical specialists, frontdesk staff, and laboratory technicians</p>
            </div>
            <button
              onClick={() => setShowTicketModal(true)}
              className="px-3.5 py-1.5 bg-slate-900 hover:bg-black text-white rounded-xl text-xs font-bold transition flex items-center gap-1.5"
            >
              <Plus className="w-3.5 h-3.5" /> Submit Ticket
            </button>
          </div>

          <table className="w-full text-left text-xs">
            <thead className="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200">
              <tr>
                <th className="p-3">Ticket ID</th>
                <th className="p-3">Reported By</th>
                <th className="p-3">Category</th>
                <th className="p-3">Priority</th>
                <th className="p-3">Subject / Issue</th>
                <th className="p-3">Status</th>
                <th className="p-3 text-right">Action</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {tickets.length === 0 ? (
                <tr>
                  <td colSpan={7} className="p-8 text-center text-slate-400">
                    <LifeBuoy className="w-8 h-8 mx-auto mb-2 opacity-40" />
                    <p className="font-semibold text-xs">No IT helpdesk tickets currently logged</p>
                  </td>
                </tr>
              ) : (
                tickets.map(t => (
                  <tr key={t.id} className="hover:bg-slate-50/50">
                    <td className="p-3 font-mono font-bold text-blue-600">{t.ticket_code}</td>
                    <td className="p-3 font-bold text-slate-900">{t.requested_by}</td>
                    <td className="p-3 text-slate-600">{t.category}</td>
                    <td className="p-3">
                      <span className={`px-2 py-0.5 rounded text-3xs font-extrabold ${
                        t.priority === 'High' || t.priority === 'Urgent' ? 'bg-rose-100 text-rose-800' :
                        t.priority === 'Medium' ? 'bg-amber-100 text-amber-800' :
                        'bg-slate-100 text-slate-700'
                      }`}>
                        {t.priority}
                      </span>
                    </td>
                    <td className="p-3">
                      <p className="font-bold text-slate-800">{t.subject}</p>
                      <p className="text-3xs text-slate-500 mt-0.5 max-w-sm">{t.description}</p>
                    </td>
                    <td className="p-3">
                      <span className={`px-2 py-0.5 rounded text-3xs font-extrabold ${
                        t.status === 'Resolved' ? 'bg-emerald-100 text-emerald-800' :
                        t.status === 'In Progress' ? 'bg-blue-100 text-blue-800' :
                        'bg-amber-100 text-amber-800'
                      }`}>
                        {t.status}
                      </span>
                    </td>
                    <td className="p-3 text-right">
                      {t.status !== 'Resolved' ? (
                        <button
                          onClick={() => handleResolveTicket(t.id)}
                          className="px-2.5 py-1 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-2xs font-bold transition"
                        >
                          Resolve
                        </button>
                      ) : (
                        <span className="text-3xs text-slate-400 italic">Resolved</span>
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
      {/* TAB 4: REPORT UNLOCK REQUESTS */}
      {/* ------------------------------------------------------------- */}
      {activeTab === 'unlocks' && (
        <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden p-5 space-y-4">
          <div className="border-b border-slate-100 pb-3">
            <h3 className="font-extrabold text-sm text-slate-900">Clinical Report Unlock & Edit Authorization</h3>
            <p className="text-3xs text-slate-400">Finalized patient reports are locked for compliance; specialists require IT clearance to amend</p>
          </div>

          <table className="w-full text-left text-xs">
            <thead className="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200">
              <tr>
                <th className="p-3">Report Code</th>
                <th className="p-3">Athlete</th>
                <th className="p-3">Requesting Specialist</th>
                <th className="p-3">Clinical Justification</th>
                <th className="p-3">Status</th>
                <th className="p-3 text-right">Action</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {unlocks.length === 0 ? (
                <tr>
                  <td colSpan={6} className="p-8 text-center text-slate-400">
                    <Unlock className="w-8 h-8 mx-auto mb-2 opacity-40" />
                    <p className="font-semibold text-xs">No report unlock requests pending</p>
                  </td>
                </tr>
              ) : (
                unlocks.map(u => (
                  <tr key={u.id} className="hover:bg-slate-50/50">
                    <td className="p-3 font-mono font-bold text-slate-800">{u.report_code}</td>
                    <td className="p-3 font-bold text-slate-900">{u.athlete_name}</td>
                    <td className="p-3 text-slate-700">{u.specialist_name} ({u.department})</td>
                    <td className="p-3 text-slate-600 max-w-sm">{u.reason}</td>
                    <td className="p-3">
                      <span className={`px-2 py-0.5 rounded text-3xs font-extrabold ${
                        u.status === 'Granted' ? 'bg-emerald-100 text-emerald-800' :
                        u.status === 'Rejected' ? 'bg-rose-100 text-rose-800' :
                        'bg-amber-100 text-amber-800'
                      }`}>
                        {u.status}
                      </span>
                    </td>
                    <td className="p-3 text-right">
                      {u.status === 'Pending' ? (
                        <div className="flex items-center justify-end gap-2">
                          <button
                            onClick={() => handleUnlockDecision(u.id, 'Granted')}
                            className="px-2.5 py-1 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-2xs font-bold transition"
                          >
                            Unlock Report
                          </button>
                          <button
                            onClick={() => handleUnlockDecision(u.id, 'Rejected')}
                            className="px-2.5 py-1 bg-rose-600 hover:bg-rose-700 text-white rounded-lg text-2xs font-bold transition"
                          >
                            Decline
                          </button>
                        </div>
                      ) : (
                        <span className="text-3xs text-slate-400 italic">Actioned</span>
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
      {/* TAB 5: PAYROLL & SALARY */}
      {/* ------------------------------------------------------------- */}
      {activeTab === 'payroll' && (
        <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden p-5 space-y-4">
          <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-3">
            <div>
              <h3 className="font-extrabold text-sm text-slate-900">Staff Monthly Salary Register & Payroll Master</h3>
              <p className="text-3xs text-slate-400">Monthly compensation breakdowns, attendance adjustments, and editable payslips</p>
            </div>
            <div className="flex flex-wrap items-center gap-2">
              <input
                type="month"
                value={payrollMonth}
                onChange={(e) => setPayrollMonth(e.target.value)}
                className="px-3 py-1.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-800 outline-none cursor-pointer"
              />
              {canEditPayslip && (
                <button
                  type="button"
                  onClick={() => {
                    setPayrollMonthPublished(payrollMonth, !isMonthPublished);
                    setPayrollRevision(r => r + 1);
                  }}
                  className={`px-3.5 py-1.5 rounded-xl text-xs font-bold transition border ${
                    isMonthPublished
                      ? 'bg-red-50 hover:bg-red-100 text-red-700 border-red-200'
                      : 'bg-blue-600 hover:bg-blue-700 text-white border-blue-600'
                  }`}
                >
                  {isMonthPublished ? 'Unpublish' : 'Publish to Admin'}
                </button>
              )}
              <button
                onClick={exportSalaryCSV}
                className="px-3.5 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-bold transition flex items-center gap-1.5"
              >
                <Download className="w-3.5 h-3.5" /> Export Payroll CSV
              </button>
            </div>
          </div>

          <table className="w-full text-left text-xs border border-slate-200 rounded-xl overflow-hidden">
            <thead className="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200">
              <tr>
                <th className="p-3">Staff Member</th>
                <th className="p-3">Designation</th>
                <th className="p-3">Basic Salary</th>
                <th className="p-3">Allowances</th>
                <th className="p-3">Total Deductions</th>
                <th className="p-3 font-bold text-slate-900">Net Payable</th>
                <th className="p-3 text-right">Payslip</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {payrollStaff.map((staff) => (
                <tr key={staff.id} className="hover:bg-slate-50/50">
                  <td className="p-3 font-bold text-slate-900">{staff.name}</td>
                  <td className="p-3 text-slate-600">{staff.designation}</td>
                  <td className="p-3 font-mono">₹{staff.basicPay.toLocaleString()}</td>
                  <td className="p-3 font-mono text-emerald-600">+₹{staff.allowances.toLocaleString()}</td>
                  <td className="p-3 font-mono text-rose-600">-₹{staff.totalDeductions.toLocaleString()}</td>
                  <td className="p-3 font-mono font-black text-slate-900">₹{staff.netPay.toLocaleString()}</td>
                  <td className="p-3 text-right">
                    <button
                      type="button"
                      onClick={() => setSelectedPayslip(staff)}
                      className="inline-flex items-center gap-1.5 px-3 py-1.5 bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200 rounded-xl text-[11px] font-bold transition"
                    >
                      <ReceiptText className="w-3.5 h-3.5" />
                      {canEditPayslip ? 'View / Edit Payslip' : 'View Payslip'}
                    </button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* TAB 6: SYSTEM AUDIT LOGS */}
      {/* ------------------------------------------------------------- */}
      {activeTab === 'audit' && (
        <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden p-5 space-y-4">
          <div className="flex items-center justify-between border-b border-slate-100 pb-3">
            <div>
              <h3 className="font-extrabold text-sm text-slate-900">System Security &amp; Administrative Audit Ledger</h3>
              <p className="text-3xs text-slate-400">
                Immutable chronological log of department mappings, reassignment actions, leave approvals, and clinical unlocks
              </p>
            </div>
            <span className="text-2xs font-bold text-slate-400">{auditLogs.length} Events Captured</span>
          </div>

          <table className="w-full text-left text-xs border border-slate-200 rounded-xl overflow-hidden">
            <thead className="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200">
              <tr>
                <th className="p-3">Timestamp</th>
                <th className="p-3">Action Event</th>
                <th className="p-3">Actor / Role</th>
                <th className="p-3">Target Entity</th>
                <th className="p-3">Reason / Audit Details</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {auditLogs.length === 0 ? (
                <tr>
                  <td colSpan={5} className="p-6 text-center text-slate-400 font-medium">
                    No system audit logs recorded yet.
                  </td>
                </tr>
              ) : (
                auditLogs.map((log) => (
                  <tr key={log.id} className="hover:bg-slate-50/50">
                    <td className="p-3 font-mono text-slate-500 text-3xs whitespace-nowrap">
                      {new Date(log.created_at).toLocaleString()}
                    </td>
                    <td className="p-3">
                      <span className="px-2 py-0.5 rounded-full bg-slate-100 text-slate-800 text-[10px] font-black uppercase">
                        {log.action_type.replace(/_/g, ' ')}
                      </span>
                    </td>
                    <td className="p-3">
                      <span className="font-bold text-slate-900">{log.actor_name}</span>
                      <span className="text-3xs text-slate-400 block">{log.actor_role}</span>
                    </td>
                    <td className="p-3 font-mono text-3xs text-slate-700">
                      {log.affected_record_type} #{log.affected_record_id}
                    </td>
                    <td className="p-3 text-slate-600 max-w-md">
                      {log.reason || (log.new_value ? JSON.stringify(log.new_value).slice(0, 100) : '—')}
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* MODAL 1: CREATE NEW BRANCH */}
      {/* ------------------------------------------------------------- */}
      {showBranchModal && (
        <div className="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-lg w-full max-h-[90vh] overflow-y-auto p-6 shadow-2xl space-y-4 animate-in zoom-in-95 duration-200">
            <div className="flex items-center justify-between border-b border-slate-100 pb-3">
              <h3 className="font-extrabold text-sm text-slate-900 flex items-center gap-2">
                <Building className="w-4 h-4 text-emerald-600" />
                Create New Regional Facility / Branch
              </h3>
              <button onClick={() => setShowBranchModal(false)} className="text-slate-400 hover:text-slate-600">
                <X className="w-5 h-5" />
              </button>
            </div>

            <form onSubmit={handleCreateBranch} className="space-y-3 text-xs">
              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Branch Code <span className="text-rose-500">*</span></label>
                <input
                  type="text"
                  required
                  placeholder="e.g. MUM-01"
                  value={branchForm.branch_code}
                  onChange={(e) => setBranchForm({ ...branchForm, branch_code: e.target.value })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-mono font-bold uppercase"
                />
              </div>

              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Branch Name <span className="text-rose-500">*</span></label>
                <input
                  type="text"
                  required
                  placeholder="e.g. Mumbai Centre for Sports Science"
                  value={branchForm.name}
                  onChange={(e) => setBranchForm({ ...branchForm, name: e.target.value })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold"
                />
              </div>

              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Branch Address <span className="text-rose-500">*</span></label>
                <textarea
                  required
                  rows={2}
                  placeholder="e.g. Coastal Sports Complex, Worli, Mumbai 400018"
                  value={branchForm.address}
                  onChange={(e) => setBranchForm({ ...branchForm, address: e.target.value })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl"
                />
              </div>

              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Branch Head <span className="text-rose-500">*</span></label>
                <input
                  type="text"
                  required
                  placeholder="e.g. Dr. Rajesh Varma"
                  value={branchForm.contact_person}
                  onChange={(e) => setBranchForm({ ...branchForm, contact_person: e.target.value })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl"
                />
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Phone No <span className="text-rose-500">*</span></label>
                  <input
                    type="text"
                    required
                    placeholder="+91 22 28..."
                    value={branchForm.phone}
                    onChange={(e) => setBranchForm({ ...branchForm, phone: e.target.value })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-mono"
                  />
                </div>
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Email Address <span className="text-rose-500">*</span></label>
                  <input
                    type="email"
                    required
                    placeholder="branch@sixscss.com"
                    value={branchForm.email}
                    onChange={(e) => setBranchForm({ ...branchForm, email: e.target.value })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl"
                  />
                </div>
              </div>

              <div className="flex justify-end gap-2 pt-2">
                <button
                  type="button"
                  onClick={() => setShowBranchModal(false)}
                  className="px-4 py-2 bg-slate-100 text-slate-700 text-xs font-bold rounded-xl"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="px-4 py-2 bg-emerald-600 text-white text-xs font-bold rounded-xl hover:bg-emerald-700 shadow-sm"
                >
                  Create Branch
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* MODAL 2: ASSIGN USER TO BRANCH */}
      {/* ------------------------------------------------------------- */}
      {showAssignUserModal && selectedBranchForAssign && (
        <div className="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl space-y-4 animate-in zoom-in-95 duration-200">
            <div className="flex items-center justify-between border-b border-slate-100 pb-3">
              <h3 className="font-extrabold text-sm text-slate-900 flex items-center gap-2">
                <UserCheck className="w-4 h-4 text-emerald-600" />
                Assign User to {selectedBranchForAssign.name ? (selectedBranchForAssign.name.includes('-') ? selectedBranchForAssign.name.split('-')[0].trim() : selectedBranchForAssign.name) : 'Branch'}
              </h3>
              <button onClick={() => setShowAssignUserModal(false)} className="text-slate-400 hover:text-slate-600">
                <X className="w-5 h-5" />
              </button>
            </div>

            <form onSubmit={handleExecuteAssignUser} className="space-y-4 text-xs">
              <p className="text-slate-600">
                Assigning a staff member or specialist to <strong className="text-slate-900">{selectedBranchForAssign.name}</strong> ensures that their clinical patient rosters and attendance are linked to this facility.
              </p>

              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Select User Account</label>
                <select
                  value={userToAssignId}
                  onChange={(e) => setUserToAssignId(e.target.value)}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold"
                >
                  {users.map(u => (
                    <option key={u.id} value={u.id}>
                      {u.full_name} ({u.role}) - Current: {u.branch_name ? (u.branch_name.includes('-') ? u.branch_name.split('-')[0].trim() : u.branch_name) : 'Unassigned'}
                    </option>
                  ))}
                </select>
              </div>

              <div className="flex justify-end gap-2 pt-2">
                <button
                  type="button"
                  onClick={() => setShowAssignUserModal(false)}
                  className="px-4 py-2 bg-slate-100 text-slate-700 text-xs font-bold rounded-xl"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="px-4 py-2 bg-emerald-600 text-white text-xs font-bold rounded-xl hover:bg-emerald-700 shadow-sm"
                >
                  Confirm Assignment
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* MODAL 3: SUBMIT IT TICKET */}
      {/* ------------------------------------------------------------- */}
      {showTicketModal && (
        <div className="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl space-y-4 animate-in zoom-in-95 duration-200">
            <div className="flex items-center justify-between border-b border-slate-100 pb-3">
              <h3 className="font-extrabold text-sm text-slate-900 flex items-center gap-2">
                <LifeBuoy className="w-4 h-4 text-emerald-600" />
                Submit IT Support Helpdesk Ticket
              </h3>
              <button onClick={() => setShowTicketModal(false)} className="text-slate-400 hover:text-slate-600">
                <X className="w-5 h-5" />
              </button>
            </div>

            <form onSubmit={handleCreateTicket} className="space-y-3 text-xs">
              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Issue Category</label>
                <select
                  value={ticketForm.category}
                  onChange={(e) => setTicketForm({ ...ticketForm, category: e.target.value as any })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl"
                >
                  <option value="Hardware/Printer">Hardware / Lab Printer / Scanner</option>
                  <option value="Software/Bug">Software Error / Form Glitch</option>
                  <option value="Account Lockout">Password Reset / Account Lockout</option>
                  <option value="Network">Clinic Wi-Fi / Subnet Network</option>
                  <option value="Data Correction">Patient Data Correction Request</option>
                </select>
              </div>

              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Priority</label>
                <select
                  value={ticketForm.priority}
                  onChange={(e) => setTicketForm({ ...ticketForm, priority: e.target.value as any })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold"
                >
                  <option value="Low">Low</option>
                  <option value="Medium">Medium</option>
                  <option value="High">High</option>
                  <option value="Urgent">Urgent (Affecting Live Clinical Care)</option>
                </select>
              </div>

              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Subject</label>
                <input
                  type="text"
                  required
                  placeholder="Brief description of the problem..."
                  value={ticketForm.subject}
                  onChange={(e) => setTicketForm({ ...ticketForm, subject: e.target.value })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold"
                />
              </div>

              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Detailed Description</label>
                <textarea
                  rows={3}
                  required
                  placeholder="Provide steps to reproduce or device serial number..."
                  value={ticketForm.description}
                  onChange={(e) => setTicketForm({ ...ticketForm, description: e.target.value })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl"
                />
              </div>

              <div className="flex justify-end gap-2 pt-2">
                <button
                  type="button"
                  onClick={() => setShowTicketModal(false)}
                  className="px-4 py-2 bg-slate-100 text-slate-700 text-xs font-bold rounded-xl"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="px-4 py-2 bg-slate-900 text-white text-xs font-bold rounded-xl hover:bg-black shadow-sm"
                >
                  Submit Ticket
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* MODAL 4: CREATE NEW USER ACCOUNT (IT SUPPORT EXCLUSIVE) */}
      {/* ------------------------------------------------------------- */}
      {showUserModal && (
        <div className="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl space-y-4 animate-in zoom-in-95 duration-200">
            <div className="flex items-center justify-between border-b border-slate-100 pb-3">
              <h3 className="font-extrabold text-sm text-slate-900 flex items-center gap-2">
                <UserPlus className="w-4 h-4 text-blue-600" />
                Create New System User Account
              </h3>
              <button onClick={() => setShowUserModal(false)} className="text-slate-400 hover:text-slate-600">
                <X className="w-5 h-5" />
              </button>
            </div>

            <form onSubmit={handleCreateUser} className="space-y-3.5 text-xs">
              {userFormError && (
                <div className="p-3 bg-red-50 border border-red-200 text-red-700 rounded-xl text-2xs font-semibold">
                  {userFormError}
                </div>
              )}

              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Full Name *</label>
                  <input
                    type="text"
                    required
                    placeholder="e.g. Dr. Priya Sharma"
                    value={userForm.full_name}
                    onChange={(e) => setUserForm({ ...userForm, full_name: e.target.value })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold"
                  />
                </div>

                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Username / Login ID *</label>
                  <input
                    type="text"
                    required
                    placeholder="e.g. priya.physio"
                    value={userForm.username}
                    onChange={(e) => setUserForm({ ...userForm, username: e.target.value })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold"
                  />
                </div>
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Email ID</label>
                  <input
                    type="email"
                    placeholder="priya@sixscss.com"
                    value={userForm.email}
                    onChange={(e) => setUserForm({ ...userForm, email: e.target.value })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl"
                  />
                </div>

                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Login Password *</label>
                  <input
                    type="text"
                    required
                    minLength={6}
                    placeholder="Min 6 characters..."
                    value={userForm.password}
                    onChange={(e) => setUserForm({ ...userForm, password: e.target.value })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-mono font-bold"
                  />
                </div>
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Assigned Role *</label>
                  <select
                    value={userForm.role}
                    onChange={(e) => setUserForm({ ...userForm, role: e.target.value })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800"
                  >
                    <option value="Specialist">Specialist (Physio / S&amp;C / Nutrition)</option>
                    <option value="Admin">Admin / Frontdesk</option>
                    <option value="Centre Head">Centre Head</option>
                    <option value="Super Admin">Super Admin</option>
                    <option value="Director">Director</option>
                    <option value="Accountant">Accountant</option>
                    <option value="Coach">Coach</option>
                    <option value="Interns">Intern</option>
                    <option value="Intern Coordinator">Intern Coordinator (College/Company)</option>
                    <option value="Athlete">Athlete / Visitor</option>
                    <option value="IT Support">IT Support</option>
                  </select>
                </div>

                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Assigned Facility Branch *</label>
                  <select
                    value={userForm.branch_id}
                    onChange={(e) => setUserForm({ ...userForm, branch_id: Number(e.target.value) })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800"
                  >
                    {branches.map((b) => (
                      <option key={b.id} value={b.id}>
                        {b.branch_code} - {b.name}
                      </option>
                    ))}
                  </select>
                </div>
              </div>

              <div className="p-3 bg-slate-50 rounded-2xl border border-slate-100 space-y-2">
                <p className="text-3xs uppercase font-extrabold text-slate-400 tracking-wider">Access Privileges</p>
                <div className="flex flex-wrap gap-4 text-xs font-semibold text-slate-700">
                  <label className="flex items-center gap-2 cursor-pointer">
                    <input
                      type="checkbox"
                      checked={userForm.centre_head_permission}
                      onChange={(e) => setUserForm({ ...userForm, centre_head_permission: e.target.checked })}
                      className="w-4 h-4 rounded text-blue-600 focus:ring-blue-500"
                    />
                    Centre Head Approvals
                  </label>
                  <label className="flex items-center gap-2 cursor-pointer">
                    <input
                      type="checkbox"
                      checked={userForm.is_active}
                      onChange={(e) => setUserForm({ ...userForm, is_active: e.target.checked })}
                      className="w-4 h-4 rounded text-blue-600 focus:ring-blue-500"
                    />
                    Account Active
                  </label>
                </div>
              </div>

              <div className="flex justify-end gap-2 pt-2">
                <button
                  type="button"
                  onClick={() => setShowUserModal(false)}
                  className="px-4 py-2 bg-slate-100 text-slate-700 text-xs font-bold rounded-xl hover:bg-slate-200 transition"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  disabled={isCreatingUser}
                  className="px-5 py-2 bg-blue-600 text-white text-xs font-bold rounded-xl hover:bg-blue-700 disabled:opacity-60 shadow-sm flex items-center gap-1.5 transition"
                >
                  <UserPlus className="w-4 h-4" /> {isCreatingUser ? 'Saving...' : 'Create User & Save'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
      {selectedPayslip && (
        <OfficialPayslipModal
          payslip={selectedPayslip}
          canEdit={canEditPayslip}
          onPayslipUpdated={() => setPayrollRevision(r => r + 1)}
          onClose={() => setSelectedPayslip(null)}
        />
      )}
    </div>
  );
};
