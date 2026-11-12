import React from 'react';
import { useAuth } from '../context/AuthContext';
import {
  LayoutDashboard,
  Users,
  Calendar,
  Stethoscope,
  ReceiptText,
  Clock,
  Building2,
  Database,
  GraduationCap,
  Target,
  ShieldCheck,
  Package,
  Ticket,
  Mail,
  User,
  Activity,
  FileText,
  CalendarDays,
  Link,
  BookOpen,
  DollarSign,
  TrendingUp,
  Video,
  Award,
  Layers,
  ArrowRightLeft,
  LogOut,
  ClipboardList
} from 'lucide-react';

interface SidebarProps {
  currentTab: string;
  onSelectTab: (tab: string) => void;
  mobileOpen?: boolean;
  onCloseMobile?: () => void;
}

interface NavItem {
  id: string;
  label: string;
  icon: any;
  badge?: string | number;
  badgeColor?: string;
  section?: string;
}

export const Sidebar: React.FC<SidebarProps> = ({ currentTab, onSelectTab, mobileOpen, onCloseMobile }) => {
  const { user, role, activeBranch, logout } = useAuth();

  const getRoleNavItems = (): { sections: { title?: string; items: NavItem[] }[] } => {
    switch (role) {
      case 'Admin':
        return {
          sections: [
            {
              items: [
                { id: 'dashboard', label: 'Dashboard Hub', icon: LayoutDashboard },
                { id: 'athletes', label: 'Book Appointment / Registrations', icon: Users },
                { id: 'attendance', label: 'Staff Presence Hub', icon: Clock },
                { id: 'messages', label: 'Messages & Notifications', icon: Mail },
                { id: 'my_attendance', label: 'My Attendance', icon: Clock },
                { id: 'leave_requests', label: 'Leave Requests', icon: CalendarDays },
                { id: 'profile', label: 'My Profile', icon: User },
                { id: 'appointments', label: 'Scheduler', icon: Calendar },
                { id: 'interns', label: 'Interns', icon: GraduationCap },
                { id: 'billing', label: 'Billing & Invoices', icon: ReceiptText },
                { id: 'payroll', label: 'Payroll', icon: DollarSign },
                { id: 'inventory', label: 'Clinic Inventory', icon: Package },
                { id: 'it_tickets', label: 'IT Tickets', icon: Ticket },
                { id: 'booked_appts', label: 'Booked Appointments', icon: FileText },
                { id: 'database', label: 'Supabase Cloud Hub', icon: Database },
              ],
            },
          ],
        };

      case 'Specialist':
        return {
          sections: [
            {
              items: [
                { id: 'clinical', label: 'Workspace (Clinical SOAP)', icon: Stethoscope },
                { id: 'profile', label: 'My Profile', icon: User },
                { id: 'attendance', label: 'My Attendance', icon: Clock },
                { id: 'appointments', label: 'Book Appointment', icon: Calendar },
                { id: 'inventory', label: 'My Inventory', icon: Package },
                { id: 'scheduler', label: 'Scheduler', icon: Calendar },
                { id: 'reports', label: 'Reports', icon: FileText },
                { id: 'analytics', label: 'HOD Analytics', icon: TrendingUp },
                { id: 'it_tickets', label: 'IT Tickets', icon: Ticket },
                { id: 'messages', label: 'Messages', icon: Mail },
                { id: 'interns', label: 'Mentorship', icon: GraduationCap },
                { id: 'intern_feedback', label: 'Intern Feedback', icon: Award },
                { id: 'database', label: 'Supabase Cloud Hub', icon: Database },
              ],
            },
          ],
        };

      case 'Centre Head':
        return {
          sections: [
            {
              title: 'Main Menu',
              items: [
                { id: 'management', label: 'Centre Head Dashboard', icon: Building2 },
                { id: 'attendance', label: 'Specialist Attendance', icon: Clock },
                { id: 'appointments', label: 'Central Scheduler', icon: Calendar },
                { id: 'leave_requests', label: 'Leave Requests', icon: CalendarDays },
                { id: 'promotions', label: 'Staff Promotions', icon: Award },
                { id: 'transfers', label: 'Patient Transfers', icon: ArrowRightLeft },
                { id: 'meetings', label: 'Case Conferences', icon: Users },
                { id: 'profile', label: 'My Profile', icon: User },
                { id: 'database', label: 'Supabase Cloud Hub', icon: Database },
              ],
            },
          ],
        };

      case 'Director':
      case 'Super Admin':
        return {
          sections: [
            {
              title: 'Executive Overview',
              items: [
                { id: 'analytics', label: 'Executive Intelligence', icon: TrendingUp },
                { id: 'dashboard', label: 'Dashboard', icon: LayoutDashboard },
                { id: 'attendance', label: 'Staff Attendance', icon: Clock },
                { id: 'profile', label: 'My Profile', icon: User },
                { id: 'appointments', label: 'Master Scheduler', icon: Calendar },
                { id: 'leave_requests', label: 'Leave Requests', icon: CalendarDays },
                { id: 'messages', label: 'Messages', icon: Mail },
              ],
            },
            {
              title: 'Management',
              items: [
                { id: 'interns', label: 'Interns Hub', icon: GraduationCap },
                { id: 'management', label: 'Departments', icon: Building2 },
                { id: 'roles', label: 'Roles', icon: ShieldCheck },
                { id: 'coach_colleges', label: 'Organization & Colleges', icon: Award },
                { id: 'branches', label: 'Branches', icon: Building2 },
                { id: 'billing', label: 'Financial Revenue', icon: DollarSign },
                { id: 'inventory', label: 'Facility Inventory', icon: Package },
                { id: 'it_tickets', label: 'IT Tickets', icon: Ticket },
                { id: 'database', label: 'Supabase Cloud Hub', icon: Database },
              ],
            },
          ],
        };

      case 'Accountant':
        return {
          sections: [
            {
              title: 'Finance & Accounts',
              items: [
                { id: 'dashboard', label: 'Accountant Dashboard', icon: DollarSign },
                { id: 'billing', label: 'Billing & Invoices', icon: ReceiptText },
                { id: 'tariffs', label: 'Treatment Tariffs Master', icon: Layers },
                { id: 'expenditures', label: 'Operating Expenditures', icon: DollarSign },
                { id: 'payroll', label: 'Staff Payroll', icon: ReceiptText },
                { id: 'profile', label: 'My Profile', icon: User },
                { id: 'database', label: 'Supabase Cloud Hub', icon: Database },
              ],
            },
          ],
        };

      case 'Intern Coordinator':
        return {
          sections: [
            {
              title: 'Internship Program',
              items: [
                { id: 'interns', label: 'Coordinator Hub', icon: GraduationCap },
                { id: 'batch_link', label: 'Batch Link & Quotas', icon: Link },
                { id: 'assessments', label: 'Assessments', icon: FileText },
                { id: 'intern_feedback', label: 'Intern Feedback', icon: Award },
                { id: 'holidays', label: 'Manage Holidays', icon: Calendar },
                { id: 'colleges', label: 'Partner Colleges', icon: Building2 },
                { id: 'profile', label: 'My Profile', icon: User },
                { id: 'database', label: 'Supabase Cloud Hub', icon: Database },
              ],
            },
          ],
        };

      case 'Interns':
        return {
          sections: [
            {
              title: 'Student Workspace',
              items: [
                { id: 'interns', label: 'Intern Dashboard', icon: LayoutDashboard },
                { id: 'attendance', label: 'My Attendance', icon: Clock },
                { id: 'intern_program', label: 'Internship Program', icon: BookOpen },
                { id: 'profile', label: 'My Profile', icon: User },
                { id: 'database', label: 'Supabase Cloud Hub', icon: Database },
              ],
            },
          ],
        };

      case 'Coach':
        return {
          sections: [
            {
              title: 'Squad & Academy',
              items: [
                { id: 'coach', label: 'Coach Dashboard', icon: Target },
                { id: 'group_sessions', label: 'Squad Training Drills', icon: Users },
                { id: 'profile', label: 'My Profile', icon: User },
                { id: 'database', label: 'Supabase Cloud Hub', icon: Database },
              ],
            },
          ],
        };

      case 'Athlete':
        return {
          sections: [
            {
              title: 'Athlete Portal',
              items: [
                { id: 'athlete_portal', label: 'My Profile & Bio', icon: User },
                { id: 'appointments', label: 'Appointments', icon: Calendar },
                { id: 'scheduler', label: 'Scheduler', icon: Clock },
                { id: 'reports', label: 'Reports & Prescriptions', icon: FileText },
                { id: 'database', label: 'Supabase Cloud Hub', icon: Database },
              ],
            },
          ],
        };

      case 'IT Support':
      default:
        return {
          sections: [
            {
              title: 'Overview',
              items: [
                { id: 'dashboard', label: 'Dashboard', icon: LayoutDashboard },
                { id: 'analytics', label: 'Analytics', icon: TrendingUp },
                { id: 'it_tickets', label: 'Tickets Raised', icon: Ticket },
              ],
            },
            {
              title: 'Communications',
              items: [
                { id: 'messages', label: 'Messages', icon: Mail },
                { id: 'it_requests', label: 'Requests', icon: ShieldCheck },
              ],
            },
            {
              title: 'Systems Management',
              items: [
                { id: 'it_control', label: 'User & Access', icon: ShieldCheck },
                { id: 'management', label: 'Departments', icon: Building2 },
                { id: 'roles', label: 'Roles', icon: ShieldCheck },
                { id: 'branches', label: 'Branches', icon: Building2 },
                { id: 'it_faq_roles', label: 'FAQ & Roles', icon: BookOpen },
              ],
            },
            {
              title: 'Scheduling',
              items: [
                { id: 'appointments', label: 'Scheduler', icon: Calendar },
                { id: 'booked_appts', label: 'Appointments', icon: CalendarDays },
                { id: 'telehealth', label: 'Video Call Slots', icon: Video },
              ],
            },
            {
              title: 'Registries',
              items: [
                { id: 'athletes', label: 'Onboard', icon: Users },
                { id: 'interns', label: 'Interns', icon: GraduationCap },
                { id: 'forms', label: 'Forms', icon: ClipboardList },
                { id: 'billing', label: 'Billing', icon: ReceiptText },
                { id: 'payroll', label: 'Payroll', icon: DollarSign },
                { id: 'attendance', label: 'Attendance Registry', icon: Clock },
                { id: 'leave_requests', label: 'Leave Management', icon: CalendarDays },
                { id: 'inventory', label: 'Inventory', icon: Package },
                { id: 'database', label: 'Supabase Cloud Hub', icon: Database },
              ],
            },
            {
              title: 'Staff Utility',
              items: [
                { id: 'leave_requests', label: 'Leave Requests', icon: CalendarDays },
                { id: 'messages', label: 'Messages', icon: Mail },
                { id: 'my_attendance', label: 'My Attendance', icon: Clock },
                { id: 'profile', label: 'My Profile', icon: User },
              ],
            },
          ],
        };
    }
  };

  const navConfig = getRoleNavItems();
  const displayName = user?.full_name || user?.name || 'Admin';
  const displayRole = role === 'Admin' ? 'Admin / Front Desk' : role;
  const initial = displayName.charAt(0).toUpperCase();

  return (
    <aside
      className={`w-72 bg-[#f4f7fb] md:bg-white/80 md:backdrop-blur-2xl border-r border-slate-200/80 shadow-xl md:shadow-xs z-50 fixed inset-y-0 left-0 transform transition-transform duration-300 ease-in-out md:relative md:translate-x-0 flex flex-col flex-shrink-0 min-h-0 overflow-hidden text-[#0a192f] ${
        mobileOpen ? 'translate-x-0' : '-translate-x-full md:translate-x-0'
      }`}
    >
      {/* Top Brand Bar: Perfectly aligned with main Header (80px) and border line */}
      <div className="h-20 px-5 border-b border-slate-200/80 bg-white/70 backdrop-blur-xl flex items-center shrink-0">
        <div className="flex items-center gap-2.5 text-[#0a192f] select-none min-w-0">
          <span className="text-blue-500 text-2xl leading-none shrink-0">⚡</span>
          <span className="text-lg font-black tracking-tight text-slate-900 whitespace-nowrap">
            Sports Science Engine
          </span>
        </div>
      </div>

      {/* User & Node Profile Block */}
      <div className="p-4 border-b border-slate-200/60 bg-white/40 shrink-0 space-y-2.5">
        <div
          onClick={() => {
            onSelectTab('profile');
            if (onCloseMobile) onCloseMobile();
          }}
          className="flex items-center gap-3 bg-white/90 hover:bg-white p-2.5 rounded-2xl border border-slate-200/60 shadow-2xs transition group cursor-pointer"
          title="View Profile"
        >
          <div className="w-10 h-10 rounded-xl bg-gradient-to-br from-blue-600 to-indigo-600 text-white font-black flex items-center justify-center text-sm shadow-sm group-hover:scale-105 transition flex-shrink-0">
            {initial}
          </div>
          <div className="min-w-0 flex-1">
            <p className="text-xs font-black text-slate-800 truncate group-hover:text-blue-600 transition">
              {displayName}
            </p>
            <p className="text-[10px] font-bold text-blue-600 uppercase tracking-wider truncate">
              {displayRole}
            </p>
          </div>
        </div>

        {/* Current Branch indicator */}
        <div className="px-3 py-1.5 rounded-xl bg-white/70 border border-slate-200/60 text-[10px] text-slate-700 flex items-center justify-between shadow-2xs">
          <span className="text-slate-400 font-semibold uppercase tracking-wider text-[9px]">Node:</span>
          <span className="font-extrabold text-[#005af5] truncate max-w-[140px]" title={activeBranch?.name || 'Main Branch'}>
            {activeBranch?.name ? (activeBranch.name.includes('-') ? activeBranch.name.split('-')[0].trim() : activeBranch.name) : 'Main Branch'}
          </span>
        </div>
      </div>

      {/* Nav List with custom scrollbar */}
      <nav className="p-3.5 space-y-1.5 flex-1 min-h-0 overflow-y-auto custom-scrollbar">
        {navConfig.sections.map((section, sIdx) => (
          <div key={sIdx} className="space-y-1 mb-3">
            {section.title && (
              <p className="text-[10px] font-black text-slate-400 uppercase tracking-[0.2em] px-4 mt-3 mb-1.5">
                {section.title}
              </p>
            )}
            {section.items.map((item) => {
              const Icon = item.icon;
              const isActive = currentTab === item.id;
              return (
                <button
                  key={item.id}
                  onClick={() => {
                    onSelectTab(item.id);
                    if (onCloseMobile) onCloseMobile();
                  }}
                  className={`w-full flex items-center justify-between px-3.5 py-2.5 rounded-xl transition-all text-xs font-semibold ${
                    isActive
                      ? 'bg-blue-100 text-[#005af5] font-bold shadow-sm shadow-blue-500/10'
                      : 'text-slate-600 hover:text-[#005af5] hover:bg-white'
                  }`}
                >
                  <div className="flex items-center gap-2.5 min-w-0">
                    <Icon className={`w-4 h-4 shrink-0 ${isActive ? 'text-[#005af5]' : 'text-slate-400'}`} />
                    <span className="truncate">{item.label}</span>
                  </div>

                  {item.badge !== undefined && (
                    <span
                      className={`min-w-[18px] h-[18px] px-1 rounded-full text-white text-[10px] font-bold flex items-center justify-center shrink-0 ${
                        item.badgeColor || 'bg-red-600'
                      }`}
                    >
                      {item.badge}
                    </span>
                  )}
                </button>
              );
            })}
          </div>
        ))}
      </nav>

      {/* Footer with authentic Legacy Logout button (admin_sidebar.php line 157) */}
      <div className="p-4 border-t border-white/60 bg-white/40 shrink-0">
        <button
          onClick={logout}
          className="flex items-center justify-center gap-2 w-full text-center px-4 py-2.5 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/20 rounded-xl transition-all font-bold text-xs uppercase tracking-widest shadow-2xs"
        >
          <LogOut className="w-3.5 h-3.5" />
          <span>Logout</span>
        </button>
      </div>
    </aside>
  );
};
