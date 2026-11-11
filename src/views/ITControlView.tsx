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
  X
} from 'lucide-react';
import { 
  DEMO_STAFF, 
  DEMO_IT_TICKETS, 
  DEMO_REPORT_UNLOCKS, 
  isSupabaseConfigured 
} from '../lib/supabase';
import { ITTicket, ReportUnlockRequest } from '../types';

interface UserAccount {
  id: string;
  username: string;
  role: string;
  full_name: string;
  is_active: boolean;
  is_locked: boolean;
  ams_permission: boolean;
  centre_head_permission: boolean;
  last_login: string;
}

const DEMO_USERS: UserAccount[] = [
  { id: '1', username: 'superadmin', role: 'Super Admin', full_name: 'System Administrator', is_active: true, is_locked: false, ams_permission: true, centre_head_permission: true, last_login: '2026-11-11 10:45 AM' },
  { id: '2', username: 'dr.arunkumar', role: 'Specialist', full_name: 'Dr. Arunkumar Physio', is_active: true, is_locked: false, ams_permission: true, centre_head_permission: false, last_login: '2026-11-11 09:12 AM' },
  { id: '3', username: 'coach.vikram', role: 'Specialist', full_name: 'Coach Vikram S&C', is_active: true, is_locked: false, ams_permission: true, centre_head_permission: false, last_login: '2026-11-11 08:50 AM' },
  { id: '4', username: 'frontdesk', role: 'Admin', full_name: 'Frontdesk Team Lead', is_active: true, is_locked: false, ams_permission: true, centre_head_permission: false, last_login: '2026-11-11 08:30 AM' },
  { id: '5', username: 'centre.head', role: 'Centre Head', full_name: 'Dr. Rajesh (HOD)', is_active: true, is_locked: false, ams_permission: true, centre_head_permission: true, last_login: '2026-11-10 05:20 PM' }
];

export const ITControlView: React.FC = () => {
  const [activeTab, setActiveTab] = useState<'matrix' | 'tickets' | 'unlocks' | 'payroll' | 'infra'>('matrix');
  const [users, setUsers] = useState<UserAccount[]>(DEMO_USERS);
  const [tickets, setTickets] = useState<ITTicket[]>(DEMO_IT_TICKETS);
  const [unlocks, setUnlocks] = useState<ReportUnlockRequest[]>(DEMO_REPORT_UNLOCKS);
  const [search, setSearch] = useState('');
  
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
    setUsers(users.map(u => u.id === id ? { ...u, [field]: !u[field] } : u));
  };

  const toggleLock = (id: string) => {
    setUsers(users.map(u => u.id === id ? { ...u, is_locked: !u.is_locked } : u));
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
    const headers = 'Staff ID,Name,Designation,Department,Basic Salary,Allowances,PF Deduction,Net Salary\n';
    const rows = DEMO_STAFF.map((s, idx) => {
      const basic = 70000 + (idx * 5000);
      const allow = 15000;
      const pf = 4500;
      const net = basic + allow - pf;
      return `"${s.staff_id}","${s.full_name}","${s.designation}","${s.department_name}",${basic},${allow},${pf},${net}`;
    }).join('\n');
    const blob = new Blob([headers + rows], { type: 'text/csv' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `CSS_Staff_Payroll_Register.csv`;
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
            System administration, user permissions, brute-force lockout resets, helpdesk tickets, and report edit permissions
          </p>
        </div>

        <button
          onClick={() => setShowTicketModal(true)}
          className="px-4 py-2 bg-slate-900 hover:bg-black text-white rounded-xl text-xs font-bold transition flex items-center gap-1.5 shadow-sm"
        >
          <LifeBuoy className="w-4 h-4 text-emerald-400" /> Submit IT Help Ticket
        </button>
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
            <span className="text-2xs font-bold uppercase tracking-wider text-slate-500">Security Architecture</span>
            <Key className="w-4 h-4 text-blue-600" />
          </div>
          <p className="text-base font-black text-slate-900 mt-2">Row Level Security (RLS)</p>
          <span className="text-3xs text-slate-400 mt-1">11 System Access Roles Protected</span>
        </div>

        <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs">
          <div className="flex items-center justify-between">
            <span className="text-2xs font-bold uppercase tracking-wider text-slate-500">Legacy PHP Codebase</span>
            <Server className="w-4 h-4 text-slate-400" />
          </div>
          <p className="text-base font-black text-slate-900 mt-2">Archived in legacy-php/</p>
          <span className="text-3xs text-slate-400 mt-1">Independent of external cPanel</span>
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
          User Permissions Matrix ({users.length})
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
      </div>

      {/* ------------------------------------------------------------- */}
      {/* TAB 1: USERS & PERMISSIONS MATRIX */}
      {/* ------------------------------------------------------------- */}
      {activeTab === 'matrix' && (
        <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
          <div className="p-4 border-b border-slate-100 flex items-center justify-between">
            <h3 className="font-extrabold text-slate-900 text-sm">System Users & Security Permissions Matrix</h3>
            <span className="text-2xs font-bold text-slate-400">{users.length} Active System Accounts</span>
          </div>

          <table className="w-full text-left text-xs">
            <thead className="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200">
              <tr>
                <th className="px-5 py-3.5">User</th>
                <th className="px-5 py-3.5">System Role</th>
                <th className="px-5 py-3.5">AMS Access</th>
                <th className="px-5 py-3.5">Centre Head Authority</th>
                <th className="px-5 py-3.5">Last Login</th>
                <th className="px-5 py-3.5">Lockout Status</th>
                <th className="px-5 py-3.5 text-right">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {users.map(u => (
                <tr key={u.id} className="hover:bg-slate-50/50">
                  <td className="px-5 py-3.5">
                    <p className="font-bold text-slate-900">{u.full_name}</p>
                    <p className="text-3xs text-slate-400 font-mono">@{u.username}</p>
                  </td>
                  <td className="px-5 py-3.5 font-bold text-slate-700">{u.role}</td>
                  <td className="px-5 py-3.5">
                    <button
                      onClick={() => togglePermission(u.id, 'ams_permission')}
                      className={`px-2.5 py-1 rounded-lg text-3xs font-bold transition ${
                        u.ams_permission
                          ? 'bg-emerald-100 text-emerald-800'
                          : 'bg-slate-100 text-slate-400'
                      }`}
                    >
                      {u.ams_permission ? 'Enabled' : 'Disabled'}
                    </button>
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
                  <td className="px-5 py-3.5 font-mono text-slate-500">{u.last_login}</td>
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
                    <button
                      onClick={() => toggleLock(u.id)}
                      className={`px-3 py-1 rounded-xl font-bold text-2xs transition ${
                        u.is_locked
                          ? 'bg-emerald-600 text-white hover:bg-emerald-700'
                          : 'bg-slate-100 text-slate-700 hover:bg-rose-50 hover:text-rose-600'
                      }`}
                    >
                      {u.is_locked ? 'Unlock Account' : 'Force Lock'}
                    </button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* TAB 2: IT HELPDESK TICKETS */}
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
              {tickets.map(t => (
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
              ))}
            </tbody>
          </table>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* TAB 3: REPORT UNLOCK REQUESTS */}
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
              {unlocks.map(u => (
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
              ))}
            </tbody>
          </table>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* TAB 4: PAYROLL & SALARY */}
      {/* ------------------------------------------------------------- */}
      {activeTab === 'payroll' && (
        <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden p-5 space-y-4">
          <div className="flex items-center justify-between border-b border-slate-100 pb-3">
            <div>
              <h3 className="font-extrabold text-sm text-slate-900">Staff Monthly Salary Register & Payroll Master</h3>
              <p className="text-3xs text-slate-400">Monthly compensation breakdowns, allowances, and statutory provident fund deductions</p>
            </div>
            <button
              onClick={exportSalaryCSV}
              className="px-3.5 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-bold transition flex items-center gap-1.5"
            >
              <Download className="w-3.5 h-3.5" /> Export Payroll CSV
            </button>
          </div>

          <table className="w-full text-left text-xs border border-slate-200 rounded-xl overflow-hidden">
            <thead className="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200">
              <tr>
                <th className="p-3">Staff Member</th>
                <th className="p-3">Designation</th>
                <th className="p-3">Basic Salary</th>
                <th className="p-3">Allowances</th>
                <th className="p-3">PF / Deductions</th>
                <th className="p-3 font-bold text-slate-900">Net Payable</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {DEMO_STAFF.map((staff, idx) => {
                const basic = 70000 + (idx * 5000);
                const allow = 15000;
                const pf = 4500;
                const net = basic + allow - pf;
                return (
                  <tr key={staff.id} className="hover:bg-slate-50/50">
                    <td className="p-3 font-bold text-slate-900">{staff.full_name}</td>
                    <td className="p-3 text-slate-600">{staff.designation}</td>
                    <td className="p-3 font-mono">₹{basic.toLocaleString()}</td>
                    <td className="p-3 font-mono text-emerald-600">+₹{allow.toLocaleString()}</td>
                    <td className="p-3 font-mono text-rose-600">-₹{pf.toLocaleString()}</td>
                    <td className="p-3 font-mono font-black text-slate-900">₹{net.toLocaleString()}</td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* MODAL: SUBMIT IT TICKET */}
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
    </div>
  );
};
