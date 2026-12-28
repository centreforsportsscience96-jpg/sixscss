import React, { useState } from 'react';
import { useAuth } from '../context/AuthContext';
import { NotificationBell } from './NotificationBell';
import { UserRole, Branch } from '../types';
import { 
  ShieldCheck, 
  ChevronDown, 
  Check, 
  MapPin, 
  Menu, 
  ChevronLeft, 
  ChevronRight, 
  UserPlus,
  Calendar
} from 'lucide-react';

interface HeaderProps {
  currentTab?: string;
  onToggleSidebar?: () => void;
  onNavigate?: (tab: string) => void;
}

export const Header: React.FC<HeaderProps> = ({ currentTab = 'dashboard', onToggleSidebar, onNavigate }) => {
  const { 
    user, 
    role, 
    canSwitchRole,
    setRole, 
    rolesList, 
    activeBranch, 
    setActiveBranch, 
    branchesList 
  } = useAuth();

  const [dropdownOpen, setDropdownOpen] = useState(false);
  const [branchDropdownOpen, setBranchDropdownOpen] = useState(false);
  const [selectedDate, setSelectedDate] = useState<Date>(() => new Date());

  const monthNames = [
    'January', 'February', 'March', 'April', 'May', 'June',
    'July', 'August', 'September', 'October', 'November', 'December'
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

  // Header Title calculation based on current tab & role
  const getHeaderTitle = () => {
    switch (currentTab) {
      case 'branches':
        return 'Regional Branches';
      case 'roles':
        return 'Roles & Access Matrix';
      case 'forms':
      case 'it_forms':
        return 'Registration & Forms';
      case 'it_control':
        return 'User & Access Matrix';
      case 'management':
        return 'Departments & Facilities';
      case 'athletes':
        return 'Onboard Hub';
      case 'register':
        return 'New Registration';
      case 'interns':
        return role === 'Interns' ? 'Intern Dashboard' : role === 'College Coordinator' ? 'My Interns' : 'Internship Coordinator Hub';
      case 'intern_mentor':
        return 'Intern Mentoring';
      case 'intern_holidays':
        return 'Internship Holidays';
      case 'it_tickets':
        return 'IT Service Tickets';
      case 'it_requests':
      case 'requests':
        return 'Requests';
      case 'it_faq_roles':
        return 'FAQ & Role Access';
      case 'appointments':
        return 'Master Scheduler';
      case 'scheduler':
        return 'Department Scheduler';
      case 'booked_appts':
        return 'Booked Appointments';
      case 'telehealth':
        return 'Telehealth Video Slots';
      case 'group_sessions':
        return 'Squad Training Drills';
      case 'clinical':
        return 'Specialist Workspace';
      case 'reports':
        return 'Clinical Reports Hub';
      case 'billing':
        return role === 'Admin' || role === 'IT Support' ? 'Billing' : 'Billing & Revenue';
      case 'tariffs':
        return 'Treatment Tariffs Master';
      case 'expenditures':
        return 'Operating Expenditures';
      case 'payroll':
        return 'Staff Payroll';
      case 'attendance':
      case 'staff_attendance':
        return 'Attendance Registry';
      case 'my_attendance':
        return 'My Attendance';
      case 'holidays':
        return 'Manage Holidays';
      case 'leave_requests':
        return ['Admin', 'Admin/Frontdesk', 'Frontdesk', 'Front Desk', 'IT Support'].includes(role)
          ? 'Leave Requests'
          : 'Leave Management';
      case 'batch_link':
        return 'Batch Link & Quotas';
      case 'assessments':
        return 'Internship Assessments';
      case 'intern_program':
        return 'Internship Program';
      case 'intern_feedback':
        return 'Intern Feedback Responses';
      case 'colleges':
        return 'Partner Colleges Directory';
      case 'coach':
        return 'Coach Squad Matrix';
      case 'coach_colleges':
        return 'Organizations & Colleges Directory';
      case 'promotions':
        return 'Staff Promotions';
      case 'transfers':
        return 'Patient Transfers';
      case 'meetings':
        return 'Case Conferences';
      case 'athlete_portal':
        return 'Athlete Health Record';
      case 'inventory':
        return 'Facility Inventory';
      case 'messages':
        return 'Communications Hub';
      case 'profile':
        return 'My Profile';
      case 'database':
        return 'Supabase Cloud Hub';
      case 'analytics':
        return role === 'Specialist'
          ? 'HOD Analytics'
          : role === 'IT Support'
          ? 'Patient Analytics'
          : 'Executive Analytics';
      case 'dashboard':
      default:
        switch (role) {
          case 'Specialist':
            return 'Specialist Workspace';
          case 'Centre Head':
            return 'Centre Head Hub';
          case 'IT Support':
            return 'IT Support Dashboard';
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
          case 'College Coordinator':
            return 'College Coordinator';
          case 'Accountant':
            return 'Accounts & Billing';
          case 'Athlete':
            return 'Athlete Health Record';
          case 'Admin':
          default:
            return 'Front Desk';
        }
    }
  };

  const displayRole = role === 'Admin' ? 'Front Desk' : role;
  const displayName = user?.full_name || user?.name || 'Admin';
  const initial = displayName.charAt(0).toUpperCase();

  const isScheduleView = 
    currentTab === 'dashboard' || 
    currentTab === 'appointments' || 
    currentTab === 'attendance' || 
    currentTab === 'analytics';

  return (
    <header
      className="bg-white/95 backdrop-blur-2xl shadow-xs border-b border-slate-200/80 z-20 relative flex-shrink-0 px-4 sm:px-6 md:px-8 h-20 flex justify-between items-center gap-3 sm:gap-4"
      style={{
        background: 'linear-gradient(135deg, #ffffff 0%, #f8fafc 50%, #f1f5f9 100%)',
        borderBottom: '1px solid rgba(203, 213, 225, 0.8)',
      }}
    >
      {/* Left Section: Title & Optional Sleek Month Stepper */}
      <div className="flex items-center gap-3 sm:gap-4 md:gap-5 min-w-0 shrink-0">
        {/* Mobile Sidebar Hamburger Toggle */}
        <button
          type="button"
          onClick={onToggleSidebar}
          className="md:hidden p-2 text-slate-500 hover:text-[#005af5] focus:outline-none focus:ring-2 focus:ring-[#005af5] rounded-xl transition"
          aria-label="Toggle navigation menu"
        >
          <Menu className="w-5 h-5" />
        </button>

        {/* View / Role Title */}
        <div className="min-w-0">
          <h1 className="text-lg sm:text-xl md:text-2xl font-black text-slate-900 tracking-tight whitespace-nowrap">
            {getHeaderTitle()}
          </h1>
        </div>

        {/* Unified Compact Month Navigator (Shown on Schedule/Dashboard views) */}
        {isScheduleView && (
          <div className="hidden xl:flex items-center bg-white/90 border border-slate-200/90 rounded-xl p-1.5 shadow-2xs">
            <button
              type="button"
              onClick={handlePrevMonth}
              className="w-7 h-7 flex items-center justify-center rounded-lg text-slate-400 hover:text-[#005af5] hover:bg-slate-100 transition"
              title="Previous Month"
            >
              <ChevronLeft className="w-4 h-4" />
            </button>

            <div 
              className="relative px-2.5 flex items-center gap-1.5 cursor-pointer group hover:text-blue-600 transition"
              title="Click to select month & year"
            >
              <Calendar className="w-3.5 h-3.5 text-blue-600 shrink-0" />
              <span className="text-xs sm:text-sm font-bold text-slate-700 group-hover:text-blue-600 tracking-wide select-none whitespace-nowrap">
                {currentMonthStr}
              </span>
              <input
                type="month"
                value={monthInputVal}
                onChange={handleMonthChange}
                className="absolute inset-0 opacity-0 cursor-pointer w-full h-full"
                title="Choose month & year"
              />
            </div>

            <button
              type="button"
              onClick={handleNextMonth}
              className="w-7 h-7 flex items-center justify-center rounded-lg text-slate-400 hover:text-[#005af5] hover:bg-slate-100 transition"
              title="Next Month"
            >
              <ChevronRight className="w-4 h-4" />
            </button>
          </div>
        )}
      </div>

      {/* Right Section: Actions, Branch, Role, & Profile */}
      <div className="flex items-center gap-2 sm:gap-3 shrink-0">
        <NotificationBell />

        {/* + New Registration Action Button (staff only; portal logins have no registration desk) */}
        {!['Athlete', 'Visitor', 'Coach', 'Interns', 'Intern', 'College Coordinator'].includes(String(role)) && (
        <button
          onClick={() => onNavigate && onNavigate('register')}
          className="bg-[#005af5] hover:bg-blue-700 text-white px-3 sm:px-4 py-2 sm:py-2.5 rounded-xl font-bold shadow-xs hover:shadow-md transition flex items-center gap-1.5 text-xs sm:text-sm active:scale-95 shrink-0"
        >
          <UserPlus className="w-4 h-4" />
          <span className="hidden md:inline">+ New Registration</span>
          <span className="md:hidden">+ New</span>
        </button>
        )}

        {/* Branch Selector Pill */}
        <div className="relative">
          <button
            onClick={() => {
              setBranchDropdownOpen(!branchDropdownOpen);
              setDropdownOpen(false);
            }}
            className="flex items-center gap-1.5 px-2.5 sm:px-3.5 py-2 sm:py-2.5 rounded-xl border border-slate-200/90 bg-white/90 hover:bg-white text-slate-800 text-xs sm:text-sm font-bold shadow-2xs hover:border-slate-300 transition shrink-0"
            title="Switch active branch facility"
          >
            <MapPin className="w-4 h-4 text-emerald-600 shrink-0" />
            <span className="text-slate-900 font-bold truncate max-w-[80px] sm:max-w-[120px]">
              {activeBranch?.name ? (activeBranch.name.includes('-') ? activeBranch.name.split('-')[0].trim() : activeBranch.name) : 'Main Branch'}
            </span>
            <ChevronDown className="w-3.5 h-3.5 text-slate-400 shrink-0" />
          </button>

          {branchDropdownOpen && (
            <div className="absolute right-0 mt-2 w-72 bg-white/95 backdrop-blur-2xl rounded-2xl shadow-xl border border-slate-200/80 py-2 z-50 animate-in fade-in slide-in-from-top-2 duration-150">
              <div className="px-4 py-2 border-b border-slate-100">
                <p className="text-3xs uppercase tracking-wider font-extrabold text-slate-400">Select Active Branch Node</p>
                <p className="text-3xs text-slate-500 mt-0.5">Switch viewing facility &amp; assigned clinical bay</p>
              </div>
              <div className="py-1 max-h-64 overflow-y-auto custom-scrollbar">
                {branchesList.map((b: Branch) => (
                  <button
                    key={b.id}
                    onClick={() => {
                      setActiveBranch(b);
                      setBranchDropdownOpen(false);
                    }}
                    className={`w-full text-left px-4 py-2 text-xs flex items-center justify-between hover:bg-emerald-50/60 transition ${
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

        {/* Role Switcher Pill (Strictly restricted to IT Support login only) */}
        {canSwitchRole && (
          <div className="relative">
            <button
              onClick={() => {
                setDropdownOpen(!dropdownOpen);
                setBranchDropdownOpen(false);
              }}
              className="flex items-center gap-1.5 px-2.5 sm:px-3.5 py-2 sm:py-2.5 rounded-xl border border-slate-200/90 bg-white/90 hover:bg-white text-slate-800 text-xs sm:text-sm font-bold shadow-2xs hover:border-slate-300 transition shrink-0"
              title="Switch workspace role"
            >
              <ShieldCheck className="w-4 h-4 text-blue-600 shrink-0" />
              <span className="text-blue-700 font-bold truncate max-w-[70px] sm:max-w-[110px]">{displayRole}</span>
              <ChevronDown className="w-3.5 h-3.5 text-slate-400 shrink-0" />
            </button>

            {dropdownOpen && (
              <div className="absolute right-0 mt-2 w-56 bg-white/95 backdrop-blur-2xl rounded-2xl shadow-xl border border-slate-200/80 py-1.5 z-50 animate-in fade-in slide-in-from-top-2 duration-150">
                <div className="px-3.5 py-2 border-b border-slate-100">
                  <p className="text-3xs uppercase tracking-wider font-extrabold text-slate-400">Switch Workspace Role</p>
                </div>
                <div className="max-h-64 overflow-y-auto py-1 custom-scrollbar">
                  {rolesList.map((r: any) => {
                    const roleKey = typeof r === 'string' ? r : r.id;
                    const roleLabel = typeof r === 'string' ? r : r.label || r.id;
                    const normalizedOption =
                      roleKey === 'Admin/Frontdesk' ? 'Admin' :
                      roleKey === 'College/Company' ? 'College Coordinator' :
                      roleKey === 'Visitor' ? 'Athlete' :
                      roleKey === 'Intern' ? 'Interns' :
                      roleKey;
                    const isActive = role === roleKey || role === normalizedOption;
                    return (
                      <button
                        key={roleKey}
                        onClick={() => {
                          setRole(roleKey);
                          setDropdownOpen(false);
                        }}
                        className={`w-full text-left px-3.5 py-2 text-xs flex items-center justify-between hover:bg-blue-50 transition ${
                          isActive ? 'font-bold text-blue-700 bg-blue-50/60' : 'text-slate-700'
                        }`}
                      >
                        <span>{roleLabel}</span>
                        {isActive && <Check className="w-3.5 h-3.5 text-blue-600" />}
                      </button>
                    );
                  })}
                </div>
              </div>
            )}
          </div>
        )}

        {/* Hairline Vertical Divider */}
        <div className="hidden sm:block h-7 w-px bg-slate-200/90 mx-0.5 shrink-0" />

        {/* Profile Card Pill */}
        <div
          onClick={() => onNavigate && onNavigate('profile')}
          className="flex items-center gap-2.5 hover:opacity-90 transition group cursor-pointer shrink-0 pl-0.5"
          title="View Profile"
        >
          <div className="hidden xl:block text-right">
            <p className="text-xs sm:text-sm font-bold text-slate-800 group-hover:text-blue-600 transition leading-tight truncate max-w-[120px]">
              {displayName}
            </p>
            <p className="text-[10px] uppercase font-bold text-slate-400 tracking-wider">
              {displayRole}
            </p>
          </div>
          <div className="w-9 h-9 sm:w-10 sm:h-10 rounded-xl bg-gradient-to-br from-blue-600 to-indigo-600 text-white font-black flex items-center justify-center text-xs sm:text-sm shadow-xs group-hover:scale-105 transition shrink-0">
            {initial}
          </div>
        </div>
      </div>
    </header>
  );
};
