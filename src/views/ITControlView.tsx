import React, { useState } from 'react';
import { ShieldCheck, Key, Lock, Unlock, Server, Database, RefreshCw, AlertCircle, CheckCircle, Search } from 'lucide-react';
import { isSupabaseConfigured } from '../lib/supabase';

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
  const [users, setUsers] = useState<UserAccount[]>(DEMO_USERS);
  const [search, setSearch] = useState('');

  const togglePermission = (id: string, field: 'ams_permission' | 'centre_head_permission' | 'is_active') => {
    setUsers(users.map(u => u.id === id ? { ...u, [field]: !u[field] } : u));
  };

  const toggleLock = (id: string) => {
    setUsers(users.map(u => u.id === id ? { ...u, is_locked: !u.is_locked } : u));
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
        <div>
          <div className="flex items-center gap-2">
            <ShieldCheck className="w-6 h-6 text-slate-800" />
            <h2 className="text-xl font-bold text-slate-900">IT Control Panel & Security Console</h2>
          </div>
          <p className="text-xs text-slate-500">
            System administration, user permission matrix, brute-force lockout resets, and Supabase cloud infrastructure.
          </p>
        </div>
      </div>

      {/* Infrastructure Status */}
      <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs">
          <div className="flex items-center justify-between">
            <span className="text-2xs font-bold uppercase tracking-wider text-slate-500">Database Engine</span>
            <Database className="w-4 h-4 text-emerald-600" />
          </div>
          <p className="text-lg font-black text-slate-900 mt-2">Supabase PostgreSQL</p>
          <span className="inline-flex items-center gap-1 text-3xs font-semibold text-emerald-600 mt-1">
            <CheckCircle className="w-3 h-3" /> Cloud Hosted (Production)
          </span>
        </div>

        <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs">
          <div className="flex items-center justify-between">
            <span className="text-2xs font-bold uppercase tracking-wider text-slate-500">Authentication</span>
            <Key className="w-4 h-4 text-blue-600" />
          </div>
          <p className="text-lg font-black text-slate-900 mt-2">RLS & Role-Based</p>
          <span className="text-3xs text-slate-400 mt-1">10 System Access Roles</span>
        </div>

        <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs">
          <div className="flex items-center justify-between">
            <span className="text-2xs font-bold uppercase tracking-wider text-slate-500">Legacy PHP Server</span>
            <Server className="w-4 h-4 text-slate-400" />
          </div>
          <p className="text-lg font-black text-slate-900 mt-2">Archived in legacy-php/</p>
          <span className="text-3xs text-slate-400 mt-1">No dependency on cPanel</span>
        </div>
      </div>

      {/* Users & Permissions Table */}
      <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div className="p-4 border-b border-slate-100 flex items-center justify-between">
          <h3 className="font-bold text-slate-900 text-sm">System Users & Role Permission Matrix</h3>
          <span className="text-2xs font-bold text-slate-400">{users.length} Active Accounts</span>
        </div>

        <table className="w-full text-left text-xs">
          <thead className="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200">
            <tr>
              <th className="px-5 py-3.5">User</th>
              <th className="px-5 py-3.5">System Role</th>
              <th className="px-5 py-3.5">AMS Access</th>
              <th className="px-5 py-3.5">Centre Head Approvals</th>
              <th className="px-5 py-3.5">Last Login</th>
              <th className="px-5 py-3.5">Lockout Status</th>
              <th className="px-5 py-3.5">Actions</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100">
            {users.map((u) => (
              <tr key={u.id} className="hover:bg-slate-50/80 transition">
                <td className="px-5 py-3.5 font-bold text-slate-900">
                  <p>{u.full_name}</p>
                  <p className="text-3xs text-slate-400 font-mono">@{u.username}</p>
                </td>
                <td className="px-5 py-3.5 font-semibold text-blue-700">{u.role}</td>
                <td className="px-5 py-3.5">
                  <button
                    onClick={() => togglePermission(u.id, 'ams_permission')}
                    className={`px-2.5 py-1 rounded-full text-3xs font-bold ${
                      u.ams_permission ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-500'
                    }`}
                  >
                    {u.ams_permission ? 'Granted' : 'Denied'}
                  </button>
                </td>
                <td className="px-5 py-3.5">
                  <button
                    onClick={() => togglePermission(u.id, 'centre_head_permission')}
                    className={`px-2.5 py-1 rounded-full text-3xs font-bold ${
                      u.centre_head_permission ? 'bg-purple-100 text-purple-800' : 'bg-slate-100 text-slate-500'
                    }`}
                  >
                    {u.centre_head_permission ? 'Granted' : 'Denied'}
                  </button>
                </td>
                <td className="px-5 py-3.5 font-mono text-slate-500">{u.last_login}</td>
                <td className="px-5 py-3.5">
                  <span className={`px-2.5 py-1 rounded-full text-3xs font-bold ${
                    u.is_locked ? 'bg-rose-100 text-rose-800' : 'bg-emerald-100 text-emerald-800'
                  }`}>
                    {u.is_locked ? 'Locked Out' : 'Normal'}
                  </span>
                </td>
                <td className="px-5 py-3.5">
                  <button
                    onClick={() => toggleLock(u.id)}
                    className="p-1.5 rounded-lg border border-slate-200 hover:bg-slate-100 text-slate-600 transition"
                    title={u.is_locked ? 'Unlock Account' : 'Lock Account'}
                  >
                    {u.is_locked ? <Unlock className="w-3.5 h-3.5 text-emerald-600" /> : <Lock className="w-3.5 h-3.5 text-slate-400" />}
                  </button>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </div>
  );
};
