import React from 'react';
import { useAuth } from '../context/AuthContext';
import { UserRole } from '../types';
import { Activity, ShieldCheck, UserCheck, ChevronDown, Bell, LogOut, Check } from 'lucide-react';

interface HeaderProps {
  onToggleSidebar?: () => void;
}

export const Header: React.FC<HeaderProps> = () => {
  const { user, role, setRole, rolesList, isSupabaseConnected, logout } = useAuth();
  const [dropdownOpen, setDropdownOpen] = React.useState(false);

  return (
    <header className="sticky top-0 z-40 bg-white/90 backdrop-blur-md border-b border-slate-200/80 px-4 md:px-8 py-3 flex items-center justify-between shadow-2xs">
      <div className="flex items-center gap-3">
        <div className="flex items-center gap-2.5">
          <div className="w-9 h-9 rounded-xl bg-gradient-to-br from-blue-600 to-blue-700 text-white flex items-center justify-center font-black text-lg shadow-sm">
            <Activity className="w-5 h-5 text-white" />
          </div>
          <div>
            <div className="flex items-center gap-2">
              <span className="font-extrabold text-slate-900 text-base tracking-tight">SIXS / CSS</span>
              <span className="text-3xs uppercase tracking-widest px-1.5 py-0.5 rounded-full font-bold bg-blue-100 text-blue-700">
                v2.0
              </span>
            </div>
            <p className="text-2xs text-slate-500 font-medium hidden sm:block">Centre for Sports Science • Cloud Platform</p>
          </div>
        </div>
      </div>

      <div className="flex items-center gap-3">
        {/* Quick Role Switcher Pill */}
        <div className="relative">
          <button
            onClick={() => setDropdownOpen(!dropdownOpen)}
            className="flex items-center gap-2 px-3 py-1.5 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-800 text-xs font-semibold transition"
          >
            <ShieldCheck className="w-3.5 h-3.5 text-blue-600" />
            <span className="text-slate-500 font-normal">Active Role:</span>
            <span className="text-blue-700 font-bold">{role}</span>
            <ChevronDown className="w-3 h-3 text-slate-400" />
          </button>

          {dropdownOpen && (
            <div className="absolute right-0 mt-2 w-56 bg-white rounded-xl shadow-xl border border-slate-100 py-1.5 z-50 animate-in fade-in slide-in-from-top-2 duration-150">
              <div className="px-3 py-2 border-b border-slate-100">
                <p className="text-3xs uppercase tracking-wider font-bold text-slate-400">Switch Workspace Role</p>
              </div>
              <div className="max-h-64 overflow-y-auto py-1">
                {rolesList.map((r: UserRole) => (
                  <button
                    key={r}
                    onClick={() => {
                      setRole(r);
                      setDropdownOpen(false);
                    }}
                    className={`w-full text-left px-3.5 py-2 text-xs flex items-center justify-between hover:bg-blue-50 transition ${
                      role === r ? 'font-bold text-blue-700 bg-blue-50/60' : 'text-slate-700'
                    }`}
                  >
                    <span>{r}</span>
                    {role === r && <Check className="w-3.5 h-3.5 text-blue-600" />}
                  </button>
                ))}
              </div>
            </div>
          )}
        </div>

        {/* Database Status indicator */}
        <div className="hidden md:flex items-center gap-1.5 px-2.5 py-1 rounded-full text-2xs font-medium bg-slate-100 border border-slate-200/80 text-slate-600">
          <span className={`w-2 h-2 rounded-full ${isSupabaseConnected ? 'bg-emerald-500 animate-pulse' : 'bg-amber-500'}`} />
          <span>{isSupabaseConnected ? 'Supabase Live' : 'Supabase (Demo Mode)'}</span>
        </div>

        {/* User Card */}
        <div className="flex items-center gap-2 pl-2 border-l border-slate-200">
          <div className="w-8 h-8 rounded-full bg-blue-600 text-white flex items-center justify-center font-bold text-xs shadow-xs">
            {user?.full_name?.charAt(0) || 'U'}
          </div>
          <div className="hidden lg:block text-left text-xs">
            <p className="font-semibold text-slate-800 leading-tight">{user?.full_name}</p>
            <p className="text-3xs text-slate-500 leading-tight">{user?.department_name || role}</p>
          </div>
        </div>
      </div>
    </header>
  );
};
