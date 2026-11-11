import React, { useState } from 'react';
import { useAuth } from '../context/AuthContext';
import { UserRole, Branch } from '../types';
import { ShieldCheck, ChevronDown, Check, MapPin, Menu, ChevronLeft, ChevronRight, UserPlus } from 'lucide-react';

interface HeaderProps {
  currentTab?: string;
  onToggleSidebar?: () => void;
  onNavigate?: (tab: string) => void;
}

export const Header: React.FC<HeaderProps> = ({ currentTab = 'dashboard', onToggleSidebar, onNavigate }) => {
  const { 
    user, 
    role, 
    setRole, 
    rolesList, 
    activeBranch, 
    setActiveBranch, 
    branchesList, 
    isSupabaseConnected 
  } = useAuth();

  const [dropdownOpen, setDropdownOpen] = useState(false);
  const [branchDropdownOpen, setBranchDropdownOpen] = useState(false);
  const [selectedDate, setSelectedDate] = useState<Date>(new Date(2026, 10, 11)); // Nov 2026

  const monthNames = [
    'JANUARY', 'FEBRUARY', 'MARCH', 'APRIL', 'MAY', 'JUNE',
    'JULY', 'AUGUST', 'SEPTEMBER', 'OCTOBER', 'NOVEMBER', 'DECEMBER'
  ];

  const currentMonthStr = `${monthNames[selectedDate.getMonth()]} ${selectedDate.getFullYear()}`;
  const monthInputVal = `${selectedDate.getFullYear()}-${String(selectedDate.getMonth() + 1).padStart(2, '0')}`;

  const handlePrevMonth = () => {
    setSelectedDate(new Date(selectedDate.getFullYear(), selectedDate.getMonth() - 1, 1));
  };

  const handleNextMonth = () => {
    setSelectedDate(new Date(selectedDate.getFullYear(), selectedDate.getMonth() + 1, 1));
  };

  const handleMonthChange = (e: React.ChangeEvent<HTMLInputElement>) => {
    if (!e.target.value || !e.target.value.includes('-')) return;
    const parts = e.target.value.split('-').map(Number);
    if (parts.length === 2 && !isNaN(parts[0]) && !isNaN(parts[1])) {
      setSelectedDate(new Date(parts[0], parts[1] - 1, 1));
    }
  };

  // Header Title calculation matching legacy PHP view headers
  const getHeaderTitle = () => {
    switch (role) {
      case 'Specialist':
        return 'Specialist Workspace';
      case 'Centre Head':
        return 'Centre Head Hub';
      case 'IT Support':
        return 'IT System Control';
      case 'Director':
        return "Director's Desk";
      case 'Super Admin':
        return 'Super Admin Console';
      case 'Coach':
        return 'Coach Squad Matrix';
      case 'Interns':
        return 'Intern Program Hub';
      case 'Intern Coordinator':
        return 'Internship Coordinator';
      case 'Accountant':
        return 'Accounts & Billing';
      case 'Athlete':
        return 'Athlete Health Record';
      case 'Admin':
      default:
        return 'Front Desk';
    }
  };

  const displayRole = role === 'Admin' ? 'Front Desk' : role;
  const displayName = user?.full_name || user?.name || 'Admin';
  const initial = displayName.charAt(0).toUpperCase();

  return (
    <header
      className="bg-gradient-to-r from-white via-slate-50 to-[#eef2f6] backdrop-blur-2xl shadow-xs border-b border-slate-200/80 z-20 relative flex-shrink-0 p-3.5 md:p-5 flex justify-between items-center"
      style={{
        background: 'linear-gradient(135deg, #ffffff 0%, #f8fafc 45%, #eef2f6 100%)',
        borderBottom: '1px solid rgba(203, 213, 225, 0.8)',
      }}
    >
      <div className="flex items-center gap-3">
        {/* Mobile Sidebar Hamburger Toggle */}
        <button
          type="button"
          onClick={onToggleSidebar}
          className="md:hidden p-1.5 text-slate-500 hover:text-[#005af5] focus:outline-none focus:ring-2 focus:ring-[#005af5] rounded-lg transition"
          aria-label="Toggle navigation menu"
        >
          <Menu className="w-5 h-5" />
        </button>

        {/* View / Role Title */}
        <div className="flex flex-col md:flex-row md:items-center gap-2 md:gap-6">
          <h1 className="text-xl md:text-2xl font-bold text-[#0a192f] tracking-tight">
            {getHeaderTitle()}
          </h1>

          {/* Month Navigator (Identical to legacy admin_dashboard.php lines 1342-1396) */}
          <div className="hidden lg:flex items-center gap-2">
            <div className="flex items-center gap-3 bg-white/70 p-1 rounded-xl border border-white/60 shadow-xs">
              <button
                type="button"
                onClick={handlePrevMonth}
                className="w-7 h-7 flex items-center justify-center rounded-lg bg-white border border-slate-200 text-slate-400 hover:text-[#005af5] hover:border-[#005af5] transition shadow-2xs"
                title="Previous Month"
              >
                <ChevronLeft className="w-3.5 h-3.5" />
              </button>

              <span className="text-[11px] font-black text-slate-700 uppercase tracking-widest min-w-[120px] text-center select-none">
                {currentMonthStr}
              </span>

              <button
                type="button"
                onClick={handleNextMonth}
                className="w-7 h-7 flex items-center justify-center rounded-lg bg-white border border-slate-200 text-slate-400 hover:text-[#005af5] hover:border-[#005af5] transition shadow-2xs"
                title="Next Month"
              >
                <ChevronRight className="w-3.5 h-3.5" />
              </button>
            </div>

            <div className="relative">
              <input
                type="month"
                value={monthInputVal}
                onChange={handleMonthChange}
                className="text-[10px] font-black uppercase tracking-wider bg-white/80 border border-slate-200 rounded-xl px-2.5 py-1.5 outline-none focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5] transition shadow-2xs cursor-pointer hover:bg-white text-slate-700 h-9"
              />
            </div>
          </div>
        </div>
      </div>

      <div className="flex items-center gap-2.5 sm:gap-3">
        {/* + New Registration Button (Legacy PHP admin_dashboard.php line 1401) */}
        <button
          onClick={() => onNavigate && onNavigate('athletes')}
          className="bg-blue-600 hover:bg-blue-700 text-white px-3 sm:px-4 py-2 rounded-xl font-bold shadow-md shadow-blue-500/20 transition flex items-center gap-1.5 text-xs"
        >
          <UserPlus className="w-3.5 h-3.5" />
          <span className="hidden sm:inline">+ New Registration</span>
          <span className="sm:hidden">+ New</span>
        </button>

        {/* Branch Selector Pill */}
        <div className="relative">
          <button
            onClick={() => {
              setBranchDropdownOpen(!branchDropdownOpen);
              setDropdownOpen(false);
            }}
            className="flex items-center gap-1.5 px-2.5 sm:px-3 py-1.5 rounded-xl border border-slate-200/80 bg-white/80 hover:bg-white text-slate-800 text-xs font-semibold shadow-2xs transition"
          >
            <MapPin className="w-3.5 h-3.5 text-emerald-600 shrink-0" />
            <span className="text-slate-500 font-normal hidden xl:inline">Branch:</span>
            <span className="text-slate-900 font-bold truncate max-w-[90px] sm:max-w-[140px]">
              {activeBranch?.name ? (activeBranch.name.includes('-') ? activeBranch.name.split('-')[0].trim() : activeBranch.name) : 'Main Branch'}
            </span>
            <ChevronDown className="w-3 h-3 text-slate-400" />
          </button>

          {branchDropdownOpen && (
            <div className="absolute right-0 mt-2 w-72 bg-white/95 backdrop-blur-2xl rounded-2xl shadow-xl border border-slate-200/80 py-2 z-50 animate-in fade-in slide-in-from-top-2 duration-150">
              <div className="px-4 py-2 border-b border-slate-100">
                <p className="text-3xs uppercase tracking-wider font-extrabold text-slate-400">Select Active Branch Node</p>
                <p className="text-3xs text-slate-500 mt-0.5">Switch viewing facility & assigned clinical bay</p>
              </div>
              <div className="py-1 max-h-64 overflow-y-auto custom-scrollbar">
                {branchesList.map((b: Branch) => (
                  <button
                    key={b.id}
                    onClick={() => {
                      setActiveBranch(b);
                      setBranchDropdownOpen(false);
                    }}
                    className={`w-full text-left px-4 py-2.5 text-xs flex items-center justify-between hover:bg-emerald-50/60 transition ${
                      activeBranch?.id === b.id ? 'font-bold text-emerald-800 bg-emerald-50/50' : 'text-slate-700'
                    }`}
                  >
                    <div>
                      <p className="font-bold">{b.name}</p>
                      <p className="text-3xs text-slate-400 font-mono">{b.branch_code} • {b.city}, {b.state}</p>
                    </div>
                    {activeBranch?.id === b.id && <Check className="w-4 h-4 text-emerald-600 shrink-0" />}
                  </button>
                ))}
              </div>
            </div>
          )}
        </div>

        {/* Quick Role Switcher Pill */}
        <div className="relative">
          <button
            onClick={() => {
              setDropdownOpen(!dropdownOpen);
              setBranchDropdownOpen(false);
            }}
            className="flex items-center gap-1.5 px-2.5 sm:px-3 py-1.5 rounded-xl border border-slate-200/80 bg-white/80 hover:bg-white text-slate-800 text-xs font-semibold shadow-2xs transition"
          >
            <ShieldCheck className="w-3.5 h-3.5 text-blue-600 shrink-0" />
            <span className="text-slate-500 font-normal hidden xl:inline">Role:</span>
            <span className="text-blue-700 font-bold truncate max-w-[80px] sm:max-w-[120px]">{role}</span>
            <ChevronDown className="w-3 h-3 text-slate-400" />
          </button>

          {dropdownOpen && (
            <div className="absolute right-0 mt-2 w-56 bg-white/95 backdrop-blur-2xl rounded-2xl shadow-xl border border-slate-200/80 py-1.5 z-50 animate-in fade-in slide-in-from-top-2 duration-150">
              <div className="px-3.5 py-2 border-b border-slate-100">
                <p className="text-3xs uppercase tracking-wider font-extrabold text-slate-400">Switch Workspace Role</p>
              </div>
              <div className="max-h-64 overflow-y-auto py-1 custom-scrollbar">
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

        {/* Legacy Header Profile Pill (admin_dashboard.php lines 1406-1418) */}
        <div
          onClick={() => onNavigate && onNavigate('profile')}
          className="hidden sm:flex items-center gap-3 pl-3 md:pl-4 border-l border-slate-200 hover:opacity-85 transition group cursor-pointer"
          title="View Profile"
        >
          <div className="text-right">
            <p className="text-xs font-bold text-slate-800 group-hover:text-blue-600 transition leading-tight truncate max-w-[110px]">
              {displayName}
            </p>
            <p className="text-[9px] uppercase font-bold text-slate-400 tracking-wider">
              {displayRole}
            </p>
          </div>
          <div className="w-9 h-9 rounded-xl bg-gradient-to-br from-blue-600 to-indigo-600 text-white font-black flex items-center justify-center text-xs shadow-sm group-hover:scale-105 transition flex-shrink-0">
            {initial}
          </div>
        </div>
      </div>
    </header>
  );
};
