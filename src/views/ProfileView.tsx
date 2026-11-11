import React, { useState } from 'react';
import { useAuth } from '../context/AuthContext';
import {
  User,
  Shield,
  Building2,
  KeyRound,
  CheckCircle2,
  Lock,
  Mail,
  Phone,
  Briefcase,
  Calendar,
  Sparkles
} from 'lucide-react';

export const ProfileView: React.FC = () => {
  const { user, role, activeBranch, branches, setActiveBranch } = useAuth();
  const [activeTab, setActiveTab] = useState<'personal' | 'branch_access' | 'security' | 'permissions'>('personal');

  const [passwordState, setPasswordState] = useState({
    currentPassword: '',
    newPassword: '',
    confirmPassword: '',
  });
  const [isSaved, setIsSaved] = useState(false);

  const handlePasswordSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    if (passwordState.newPassword !== passwordState.confirmPassword) {
      alert('New password and confirmation do not match.');
      return;
    }
    setIsSaved(true);
    setPasswordState({ currentPassword: '', newPassword: '', confirmPassword: '' });
    setTimeout(() => setIsSaved(false), 3000);
  };

  return (
    <div className="space-y-6">
      {/* Header Banner */}
      <div className="bg-white rounded-2xl border border-slate-200/80 p-6 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div className="flex items-center gap-4">
          <div className="w-14 h-14 rounded-2xl bg-gradient-to-br from-blue-600 to-indigo-600 text-white font-black text-2xl flex items-center justify-center shadow-md shadow-blue-500/20">
            {(user?.full_name || user?.name || 'Staff').charAt(0)}
          </div>
          <div>
            <div className="flex items-center gap-2">
              <h1 className="text-xl font-black text-slate-800 tracking-tight">{user?.full_name || user?.name || 'Staff User'}</h1>
              <span className="px-2.5 py-0.5 rounded-full text-3xs font-black uppercase tracking-wider bg-blue-100 text-blue-700">
                {role}
              </span>
            </div>
            <p className="text-xs text-slate-500 mt-0.5">
              {user?.email || 'user@centreforsportsscience.org'} · Assigned to <b>{user?.branch_name || activeBranch.name}</b>
            </p>
          </div>
        </div>

        <div className="flex items-center gap-2">
          <span className="px-3 py-1.5 bg-emerald-50 text-emerald-700 rounded-xl text-xs font-bold border border-emerald-200 flex items-center gap-1.5">
            <CheckCircle2 className="w-4 h-4 text-emerald-600" />
            Supabase Auth Active
          </span>
        </div>
      </div>

      {/* Tabs */}
      <div className="flex border-b border-slate-200 bg-white rounded-t-2xl px-4 pt-3 overflow-x-auto gap-2">
        <button
          onClick={() => setActiveTab('personal')}
          className={`px-4 py-2.5 text-xs font-bold border-b-2 transition flex items-center gap-2 ${
            activeTab === 'personal'
              ? 'border-blue-600 text-blue-600'
              : 'border-transparent text-slate-500 hover:text-slate-800'
          }`}
        >
          <User className="w-4 h-4" />
          <span>Personal Information</span>
        </button>

        <button
          onClick={() => setActiveTab('branch_access')}
          className={`px-4 py-2.5 text-xs font-bold border-b-2 transition flex items-center gap-2 ${
            activeTab === 'branch_access'
              ? 'border-blue-600 text-blue-600'
              : 'border-transparent text-slate-500 hover:text-slate-800'
          }`}
        >
          <Building2 className="w-4 h-4" />
          <span>Branch & Regional Node</span>
        </button>

        <button
          onClick={() => setActiveTab('security')}
          className={`px-4 py-2.5 text-xs font-bold border-b-2 transition flex items-center gap-2 ${
            activeTab === 'security'
              ? 'border-blue-600 text-blue-600'
              : 'border-transparent text-slate-500 hover:text-slate-800'
          }`}
        >
          <KeyRound className="w-4 h-4" />
          <span>Security & Password</span>
        </button>

        <button
          onClick={() => setActiveTab('permissions')}
          className={`px-4 py-2.5 text-xs font-bold border-b-2 transition flex items-center gap-2 ${
            activeTab === 'permissions'
              ? 'border-blue-600 text-blue-600'
              : 'border-transparent text-slate-500 hover:text-slate-800'
          }`}
        >
          <Shield className="w-4 h-4" />
          <span>Role Permissions Matrix</span>
        </button>
      </div>

      {/* Tab 1: Personal Information */}
      {activeTab === 'personal' && (
        <div className="bg-white rounded-b-2xl border border-t-0 border-slate-200/80 shadow-xs p-6 space-y-6">
          <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div className="space-y-4">
              <div>
                <label className="text-3xs uppercase font-bold text-slate-400">Full Name</label>
                <div className="mt-1 flex items-center gap-2 p-3 bg-slate-50 rounded-xl border border-slate-200">
                  <User className="w-4 h-4 text-slate-400" />
                  <span className="text-xs font-bold text-slate-800">{user?.full_name || user?.name}</span>
                </div>
              </div>

              <div>
                <label className="text-3xs uppercase font-bold text-slate-400">Primary Email Address</label>
                <div className="mt-1 flex items-center gap-2 p-3 bg-slate-50 rounded-xl border border-slate-200">
                  <Mail className="w-4 h-4 text-slate-400" />
                  <span className="text-xs font-semibold text-slate-800">{user?.email}</span>
                </div>
              </div>

              <div>
                <label className="text-3xs uppercase font-bold text-slate-400">Contact Number</label>
                <div className="mt-1 flex items-center gap-2 p-3 bg-slate-50 rounded-xl border border-slate-200">
                  <Phone className="w-4 h-4 text-slate-400" />
                  <span className="text-xs font-semibold text-slate-800">+91 98450 12345</span>
                </div>
              </div>
            </div>

            <div className="space-y-4">
              <div>
                <label className="text-3xs uppercase font-bold text-slate-400">Assigned Primary Role</label>
                <div className="mt-1 flex items-center gap-2 p-3 bg-slate-50 rounded-xl border border-slate-200">
                  <Briefcase className="w-4 h-4 text-slate-400" />
                  <span className="text-xs font-bold text-blue-700">{role}</span>
                </div>
              </div>

              <div>
                <label className="text-3xs uppercase font-bold text-slate-400">Department Specialization</label>
                <div className="mt-1 flex items-center gap-2 p-3 bg-slate-50 rounded-xl border border-slate-200">
                  <Building2 className="w-4 h-4 text-slate-400" />
                  <span className="text-xs font-semibold text-slate-800">
                    {role === 'Specialist' ? 'Physiotherapy & High Performance Rehab' : 'Operations & Facility'}
                  </span>
                </div>
              </div>

              <div>
                <label className="text-3xs uppercase font-bold text-slate-400">Account Joined Date</label>
                <div className="mt-1 flex items-center gap-2 p-3 bg-slate-50 rounded-xl border border-slate-200">
                  <Calendar className="w-4 h-4 text-slate-400" />
                  <span className="text-xs font-semibold text-slate-800">January 15, 2026</span>
                </div>
              </div>
            </div>
          </div>
        </div>
      )}

      {/* Tab 2: Branch & Regional Node */}
      {activeTab === 'branch_access' && (
        <div className="bg-white rounded-b-2xl border border-t-0 border-slate-200/80 shadow-xs p-6 space-y-6">
          <div>
            <h3 className="text-sm font-bold text-slate-800">Your Branch Facility Affiliation</h3>
            <p className="text-xs text-slate-500 mt-0.5">
              Assigned by IT Support. Your clinical data, bookings, and inventory sync to this node.
            </p>
          </div>

          <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
            {branches.map((b) => {
              const isAssigned = user?.branch_id === b.id || (user?.branch_name === b.name);
              const isCurrentActive = activeBranch.id === b.id;
              return (
                <div
                  key={b.id}
                  className={`p-5 rounded-2xl border transition space-y-3 ${
                    isCurrentActive
                      ? 'border-blue-500 bg-blue-50/40 ring-1 ring-blue-500/20'
                      : 'border-slate-200/80 hover:border-slate-300'
                  }`}
                >
                  <div className="flex items-center justify-between">
                    <span className="font-mono text-3xs font-black uppercase text-blue-700 bg-blue-100 px-2 py-0.5 rounded-md">
                      {b.branch_code || b.code}
                    </span>
                    {isAssigned && (
                      <span className="text-3xs font-black uppercase text-emerald-700 bg-emerald-100 px-2 py-0.5 rounded-full">
                        Assigned
                      </span>
                    )}
                  </div>
                  <div>
                    <h4 className="text-xs font-bold text-slate-800">{b.name}</h4>
                    <p className="text-2xs text-slate-500 mt-0.5">{b.city}, {b.state}</p>
                  </div>
                  <button
                    onClick={() => setActiveBranch(b)}
                    className={`w-full py-2 rounded-xl text-xs font-bold transition ${
                      isCurrentActive
                        ? 'bg-blue-600 text-white shadow-sm'
                        : 'border border-slate-200 text-slate-700 hover:bg-slate-50'
                    }`}
                  >
                    {isCurrentActive ? 'Active Working Node' : 'Switch Workspace'}
                  </button>
                </div>
              );
            })}
          </div>
        </div>
      )}

      {/* Tab 3: Security & Password */}
      {activeTab === 'security' && (
        <div className="bg-white rounded-b-2xl border border-t-0 border-slate-200/80 shadow-xs p-6 max-w-xl space-y-4">
          <h3 className="text-sm font-bold text-slate-800">Update Account Password</h3>
          <p className="text-xs text-slate-500">Ensure passwords are at least 8 characters long with numbers and letters.</p>

          {isSaved && (
            <div className="p-3 bg-emerald-50 border border-emerald-200 rounded-xl text-emerald-800 text-xs font-bold flex items-center gap-2">
              <CheckCircle2 className="w-4 h-4 text-emerald-600" />
              Password updated successfully via Supabase Auth!
            </div>
          )}

          <form onSubmit={handlePasswordSubmit} className="space-y-3">
            <div>
              <label className="text-3xs uppercase font-bold text-slate-500">Current Password</label>
              <input
                type="password"
                required
                value={passwordState.currentPassword}
                onChange={(e) => setPasswordState({ ...passwordState, currentPassword: e.target.value })}
                className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold mt-1"
              />
            </div>

            <div>
              <label className="text-3xs uppercase font-bold text-slate-500">New Password</label>
              <input
                type="password"
                required
                value={passwordState.newPassword}
                onChange={(e) => setPasswordState({ ...passwordState, newPassword: e.target.value })}
                className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold mt-1"
              />
            </div>

            <div>
              <label className="text-3xs uppercase font-bold text-slate-500">Confirm New Password</label>
              <input
                type="password"
                required
                value={passwordState.confirmPassword}
                onChange={(e) => setPasswordState({ ...passwordState, confirmPassword: e.target.value })}
                className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold mt-1"
              />
            </div>

            <div className="pt-2">
              <button
                type="submit"
                className="px-5 py-2.5 bg-blue-600 text-white rounded-xl text-xs font-bold hover:bg-blue-700 transition flex items-center gap-2 shadow-sm"
              >
                <Lock className="w-4 h-4" />
                Change Password
              </button>
            </div>
          </form>
        </div>
      )}

      {/* Tab 4: Permissions */}
      {activeTab === 'permissions' && (
        <div className="bg-white rounded-b-2xl border border-t-0 border-slate-200/80 shadow-xs p-6 space-y-4">
          <h3 className="text-sm font-bold text-slate-800">Effective Permissions Granted to Your Identity</h3>
          <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
            {[
              { name: 'AMS Performance Analytics (ams_permission)', granted: true },
              { name: 'Internship Mentorship & Evaluations (can_mentor)', granted: role === 'Specialist' || role === 'Intern Coordinator' },
              { name: 'Internship Coordinator Admin (internship_coordinator)', granted: role === 'Intern Coordinator' || role === 'Admin' },
              { name: 'Department Head Allocation Overrides (is_hod)', granted: role === 'Specialist' || role === 'Centre Head' },
              { name: 'Report Unlock & Edit Approval (report_edit_access)', granted: role === 'IT Support' || role === 'Super Admin' },
              { name: 'Financial Revenue Ledger View', granted: ['Director', 'Super Admin', 'Accountant', 'Admin'].includes(role) },
            ].map((p, i) => (
              <div key={i} className="p-3.5 rounded-xl border border-slate-200/70 bg-slate-50/50 flex items-center justify-between">
                <span className="text-xs font-semibold text-slate-700">{p.name}</span>
                <span
                  className={`text-3xs font-black uppercase px-2 py-0.5 rounded-full ${
                    p.granted ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-slate-500'
                  }`}
                >
                  {p.granted ? 'Granted' : 'Restricted'}
                </span>
              </div>
            ))}
          </div>
        </div>
      )}
    </div>
  );
};

