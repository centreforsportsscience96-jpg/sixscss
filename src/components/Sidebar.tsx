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
  FileSpreadsheet,
  Settings,
  HelpCircle
} from 'lucide-react';

interface SidebarProps {
  currentTab: string;
  onSelectTab: (tab: string) => void;
}

export const Sidebar: React.FC<SidebarProps> = ({ currentTab, onSelectTab }) => {
  const { role } = useAuth();

  const getNavItems = () => {
    const baseItems = [
      { id: 'dashboard', label: 'Dashboard', icon: LayoutDashboard },
    ];

    if (['Admin', 'Super Admin', 'Director', 'Centre Head', 'Specialist', 'Intern Coordinator'].includes(role)) {
      baseItems.push({ id: 'athletes', label: 'Athletes & Registrations', icon: Users });
    }

    if (['Admin', 'Super Admin', 'Director', 'Centre Head', 'Specialist', 'Athlete'].includes(role)) {
      baseItems.push({ id: 'appointments', label: 'Appointments & Schedule', icon: Calendar });
    }

    if (['Specialist', 'Centre Head', 'Super Admin', 'Director', 'Athlete'].includes(role)) {
      baseItems.push({ id: 'clinical', label: 'Clinical Workspace & SOAP', icon: Stethoscope });
    }

    if (['Admin', 'Accountant', 'Super Admin', 'Director'].includes(role)) {
      baseItems.push({ id: 'billing', label: 'Billing & Invoicing', icon: ReceiptText });
    }

    if (['Admin', 'Centre Head', 'Specialist', 'Intern Coordinator', 'Interns', 'Super Admin'].includes(role)) {
      baseItems.push({ id: 'attendance', label: 'Attendance & Clock-In', icon: Clock });
    }

    if (['Centre Head', 'Super Admin', 'Director', 'IT Support'].includes(role)) {
      baseItems.push({ id: 'management', label: 'Department Management', icon: Building2 });
    }

    baseItems.push({ id: 'database', label: 'Supabase Data & SQL', icon: Database });

    return baseItems;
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
