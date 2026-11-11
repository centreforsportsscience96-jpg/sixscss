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
  ArrowRightLeft
} from 'lucide-react';

interface SidebarProps {
  currentTab: string;
  onSelectTab: (tab: string) => void;
}

interface NavItem {
  id: string;
  label: string;
  icon: any;
  badge?: string | number;
  badgeColor?: string;
  section?: string;
}

export const Sidebar: React.FC<SidebarProps> = ({ currentTab, onSelectTab }) => {
  const { user, role, activeBranch } = useAuth();

  const getRoleNavItems = (): { sections: { title?: string; items: NavItem[] }[] } => {
    switch (role) {
      case 'Admin':
        return {
          sections: [
            {
              items: [
                { id: 'dashboard', label: 'Dashboard Hub', icon: LayoutDashboard },
                { id: 'athletes', label: 'Book Appointment / Registrations', icon: Users, badge: 3, badgeColor: 'bg-red-500' },
                { id: 'attendance', label: 'Staff Presence Hub', icon: Clock },
                { id: 'messages', label: 'Messages & Notifications', icon: Mail, badge: 1, badgeColor: 'bg-blue-600' },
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
                { id: 'ams', label: 'AMS', icon: Activity },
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
                { id: 'ams', label: 'AMS', icon: Activity },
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
                { id: 'leave_requests', label: 'Leave Requests', icon: CalendarDays, badge: 2, badgeColor: 'bg-rose-500' },
                { id: 'promotions', label: 'Staff Promotions', icon: Award },
                { id: 'transfers', label: 'Patient Transfers', icon: ArrowRightLeft },
                { id: 'meetings', label: 'Case Conferences', icon: Users },
                { id: 'profile', label: 'My Profile', icon: User },
                { id: 'ams', label: 'AMS', icon: Activity },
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
                { id: 'leave_requests', label: 'Leave Requests', icon: CalendarDays, badge: 2, badgeColor: 'bg-rose-500' },
                { id: 'messages', label: 'Messages', icon: Mail },
              ],
            },
            {
              title: 'Management',
              items: [
                { id: 'interns', label: 'Interns Hub', icon: GraduationCap },
                { id: 'management', label: 'Departments', icon: Building2 },
                { id: 'coach_colleges', label: 'Organization & Colleges', icon: Award },
                { id: 'branches', label: 'Regional Branches', icon: Building2 },
                { id: 'billing', label: 'Financial Revenue', icon: DollarSign },
                { id: 'inventory', label: 'Facility Inventory', icon: Package },
                { id: 'it_tickets', label: 'IT Tickets', icon: Ticket },
                { id: 'ams', label: 'AMS', icon: Activity },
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
                { id: 'ams', label: 'AMS', icon: Activity },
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
                { id: 'ams', label: 'AMS', icon: Activity },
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
                { id: 'it_tickets', label: 'Tickets Raised', icon: Ticket, badge: 2, badgeColor: 'bg-red-500' },
              ],
            },
            {
              title: 'Communications',
              items: [
                { id: 'messages', label: 'Messages', icon: Mail },
                { id: 'it_requests', label: 'Report Unlock Requests', icon: ShieldCheck, badge: 1, badgeColor: 'bg-amber-500' },
              ],
            },
            {
              title: 'Systems Management',
              items: [
                { id: 'it_control', label: 'User & Access Matrix', icon: ShieldCheck },
                { id: 'management', label: 'Departments', icon: Building2 },
                { id: 'branches', label: 'Regional Branches', icon: Building2 },
                { id: 'it_faq_roles', label: 'FAQ & Roles', icon: BookOpen },
                { id: 'ams', label: 'AMS', icon: Activity },
              ],
            },
            {
              title: 'Scheduling',
              items: [
                { id: 'appointments', label: 'Scheduler', icon: Calendar },
                { id: 'telehealth', label: 'Video Call Slots', icon: Video },
              ],
            },
            {
              title: 'Registries',
              items: [
                { id: 'athletes', label: 'Onboard & Visitors', icon: Users },
                { id: 'interns', label: 'Interns', icon: GraduationCap },
                { id: 'billing', label: 'Billing', icon: ReceiptText },
                { id: 'attendance', label: 'Attendance Registry', icon: Clock },
                { id: 'leave_requests', label: 'Leave Management', icon: CalendarDays },
                { id: 'payroll', label: 'Payroll', icon: DollarSign },
                { id: 'inventory', label: 'Inventory', icon: Package },
                { id: 'database', label: 'Supabase Cloud Hub', icon: Database },
              ],
            },
            {
              title: 'Staff Utility',
              items: [
                { id: 'profile', label: 'My Profile', icon: User },
              ],
            },
          ],
        };
    }
  };

  const navConfig = getRoleNavItems();

  return (
    <aside className="w-64 bg-white border-r border-slate-200/80 flex flex-col shrink-0 min-h-[calc(100vh-61px)]">
      {/* Brand & Role Header badge */}
      <div className="p-4 border-b border-slate-100 bg-slate-50/50">
        <div className="flex items-center gap-2.5">
          <div className="w-8 h-8 rounded-lg bg-blue-600 text-white font-black text-sm flex items-center justify-center shadow-xs">
            ⚡
          </div>
          <div className="min-w-0 flex-1">
            <p className="text-xs font-black text-slate-900 tracking-tight leading-none truncate">
              Sports Science Engine
            </p>
            <p className="text-3xs font-bold text-blue-600 uppercase tracking-wider mt-1 truncate">
              {role}
            </p>
          </div>
        </div>

        {/* Current Branch indicator */}
        <div className="mt-2.5 px-2.5 py-1 rounded-lg bg-white border border-slate-200/80 text-3xs text-slate-600 flex items-center justify-between">
          <span className="text-slate-400 font-medium">Node:</span>
          <span className="font-bold text-slate-800 truncate max-w-[120px]" title={activeBranch.name}>
            {activeBranch.name}
          </span>
        </div>
      </div>

      {/* Nav List */}
      <div className="p-3 flex-1 space-y-4 overflow-y-auto custom-scrollbar">
        {navConfig.sections.map((section, sIdx) => (
          <div key={sIdx} className="space-y-1">
            {section.title && (
              <p className="px-3 text-3xs font-black uppercase tracking-wider text-slate-400 mb-1.5">
                {section.title}
              </p>
            )}
            {section.items.map((item) => {
              const Icon = item.icon;
              const isActive = currentTab === item.id;
              return (
                <button
                  key={item.id}
                  onClick={() => onSelectTab(item.id)}
                  className={`w-full flex items-center justify-between px-3 py-2 rounded-xl text-xs font-semibold transition ${
                    isActive
                      ? 'bg-blue-600 text-white shadow-sm shadow-blue-500/20'
                      : 'text-slate-600 hover:text-slate-900 hover:bg-slate-100/80'
                  }`}
                >
                  <div className="flex items-center gap-2.5 min-w-0">
                    <Icon className={`w-4 h-4 shrink-0 ${isActive ? 'text-white' : 'text-slate-400'}`} />
                    <span className="truncate">{item.label}</span>
                  </div>

                  {item.badge !== undefined && (
                    <span
                      className={`min-w-[18px] h-[18px] px-1.5 rounded-full text-white text-3xs font-black flex items-center justify-center shrink-0 ${
                        isActive ? 'bg-white/30 text-white' : item.badgeColor || 'bg-red-500'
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
      </div>

      {/* Footer Info */}
      <div className="p-3 border-t border-slate-100 bg-slate-50/50">
        <div className="text-3xs text-slate-400 flex items-center justify-between font-mono">
          <span>Role: {role}</span>
          <span>v2.4.0</span>
        </div>
      </div>
    </aside>
  );
};
