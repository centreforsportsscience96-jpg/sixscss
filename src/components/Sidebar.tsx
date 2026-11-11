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
  ShieldCheck
} from 'lucide-react';

interface SidebarProps {
  currentTab: string;
  onSelectTab: (tab: string) => void;
}

export const Sidebar: React.FC<SidebarProps> = ({ currentTab, onSelectTab }) => {
  const { role } = useAuth();

  const getNavItems = () => {
    const items = [
      { id: 'dashboard', label: 'Dashboard', icon: LayoutDashboard },
    ];

    // Athletes & Registrations
    if (['Admin', 'Super Admin', 'Director', 'Centre Head', 'Specialist', 'Intern Coordinator', 'Accountant'].includes(role)) {
      items.push({ id: 'athletes', label: 'Athletes & Registrations', icon: Users });
    }

    // Appointments & Schedule
    if (['Admin', 'Super Admin', 'Director', 'Centre Head', 'Specialist', 'Athlete'].includes(role)) {
      items.push({ id: 'appointments', label: 'Appointments & Schedule', icon: Calendar });
    }

    // Clinical Workspace & SOAP Notes
    if (['Specialist', 'Centre Head', 'Super Admin', 'Director', 'Athlete'].includes(role)) {
      items.push({ id: 'clinical', label: 'Clinical Workspace & SOAP', icon: Stethoscope });
    }

    // Billing & Invoicing
    if (['Admin', 'Accountant', 'Super Admin', 'Director'].includes(role)) {
      items.push({ id: 'billing', label: 'Billing & Invoicing', icon: ReceiptText });
    }

    // Attendance Hub
    if (['Admin', 'Centre Head', 'Specialist', 'Intern Coordinator', 'Interns', 'Super Admin', 'IT Support'].includes(role)) {
      items.push({ id: 'attendance', label: 'Attendance Hub', icon: Clock });
    }

    // Interns & Learning Hub (Intern Coordinator & Interns)
    if (['Intern Coordinator', 'Interns', 'Super Admin', 'Director', 'Centre Head'].includes(role)) {
      items.push({ id: 'interns', label: 'Interns & Mentor Hub', icon: GraduationCap });
    }

    // Coach & Squad Performance
    if (['Coach', 'Super Admin', 'Director'].includes(role)) {
      items.push({ id: 'coach', label: 'Squad & Injury Status', icon: Target });
    }

    // Department Governance (Centre Head & Executives)
    if (['Centre Head', 'Super Admin', 'Director'].includes(role)) {
      items.push({ id: 'management', label: 'Centre Head Governance', icon: Building2 });
    }

    // IT Control Panel & Security Console
    if (['IT Support', 'Super Admin'].includes(role)) {
      items.push({ id: 'it_control', label: 'IT Security & Matrix', icon: ShieldCheck });
    }

    // Supabase Cloud Hub
    items.push({ id: 'database', label: 'Supabase Cloud Hub', icon: Database });

    return items;
  };

  const navItems = getNavItems();

  return (
    <aside className="w-64 bg-white border-r border-slate-200/80 flex flex-col shrink-0 min-h-[calc(100vh-61px)]">
      <div className="p-4 flex-1 space-y-1">
        <p className="px-3 text-3xs font-bold uppercase tracking-wider text-slate-400 mb-2">Navigation</p>
        {navItems.map((item) => {
          const Icon = item.icon;
          const isActive = currentTab === item.id;
          return (
            <button
              key={item.id}
              onClick={() => onSelectTab(item.id)}
              className={`w-full flex items-center gap-3 px-3 py-2.5 rounded-xl text-xs font-semibold transition ${
                isActive
                  ? 'bg-blue-600 text-white shadow-sm shadow-blue-500/20'
                  : 'text-slate-600 hover:text-slate-900 hover:bg-slate-100/80'
              }`}
            >
              <Icon className={`w-4 h-4 ${isActive ? 'text-white' : 'text-slate-400'}`} />
              <span>{item.label}</span>
            </button>
          );
        })}
      </div>

      {/* Bottom Information card */}
      <div className="p-4 border-t border-slate-100">
        <div className="bg-slate-50 p-3 rounded-xl border border-slate-200/70">
          <div className="flex items-center gap-2 mb-1">
            <span className="w-2 h-2 rounded-full bg-blue-600"></span>
            <span className="text-3xs uppercase tracking-wider font-bold text-slate-600">GitHub Repo</span>
          </div>
          <p className="text-2xs text-slate-500 font-mono truncate" title="centreforsportsscience96-jpg/sixscss">
            sixscss.git
          </p>
          <div className="mt-2 text-3xs text-slate-400 flex items-center justify-between">
            <span>Server: Supabase</span>
            <span>Stack: React+Vite</span>
          </div>
        </div>
      </div>
    </aside>
  );
};
