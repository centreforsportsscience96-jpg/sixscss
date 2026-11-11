import React from 'react';
import { useAuth } from '../context/AuthContext';
import { 
  Users, 
  Calendar, 
  ReceiptText, 
  Clock, 
  TrendingUp, 
  Activity, 
  CheckCircle2, 
  AlertCircle,
  ArrowUpRight,
  UserPlus,
  FileText,
  Stethoscope,
  Building2,
  GraduationCap,
  Target,
  ShieldCheck,
  CreditCard,
  Heart,
  Video,
  Play
} from 'lucide-react';
import { 
  DEMO_ATHLETES, 
  DEMO_SESSIONS, 
  DEMO_INVOICES, 
  DEMO_DEPARTMENTS, 
  DEMO_LEAVE_REQUESTS,
  DEMO_TRANSFERS,
  DEMO_PATIENT_PACKAGES
} from '../lib/supabase';

interface DashboardViewProps {
  onNavigate?: (tab: string) => void;
  onSelectTab?: (tab: string) => void;
}

export const DashboardView: React.FC<DashboardViewProps> = ({ onNavigate, onSelectTab }) => {
  const { user, role } = useAuth();
  const navigate = onNavigate || onSelectTab || (() => {});

  const totalAthletes = DEMO_ATHLETES.length;
  const todaySessions = DEMO_SESSIONS.filter(s => s.scheduled_date === '2026-11-11').length;
  const activeSessions = DEMO_SESSIONS.filter(s => s.status === 'in_progress').length;
  const totalRevenue = DEMO_INVOICES.reduce((acc, curr) => acc + curr.final_amount, 0);

  // Role-specific action buttons and subheadings
  const renderRoleActions = () => {
    switch (role) {
      case 'Specialist':
        return (
          <div className="flex flex-wrap gap-2.5 mt-5">
            <button
              onClick={() => navigate('clinical')}
              className="px-4 py-2 bg-white text-blue-700 hover:bg-blue-50 rounded-xl font-bold text-xs shadow-md transition flex items-center gap-1.5"
            >
              <Stethoscope className="w-3.5 h-3.5" />
              Open Clinical Workspace & SOAP
            </button>
            <button
              onClick={() => navigate('appointments')}
              className="px-4 py-2 bg-blue-800/80 hover:bg-blue-800 text-white border border-white/20 rounded-xl font-bold text-xs shadow-sm transition flex items-center gap-1.5"
            >
              <Calendar className="w-3.5 h-3.5" />
              My Patient Schedule ({todaySessions})
            </button>
            <button
              onClick={() => navigate('attendance')}
              className="px-4 py-2 bg-blue-800/80 hover:bg-blue-800 text-white border border-white/20 rounded-xl font-bold text-xs shadow-sm transition flex items-center gap-1.5"
            >
              <Clock className="w-3.5 h-3.5" />
              Biometric Clock In
            </button>
          </div>
        );

      case 'Centre Head':
        return (
          <div className="flex flex-wrap gap-2.5 mt-5">
            <button
              onClick={() => navigate('management')}
              className="px-4 py-2 bg-white text-blue-700 hover:bg-blue-50 rounded-xl font-bold text-xs shadow-md transition flex items-center gap-1.5"
            >
              <Building2 className="w-3.5 h-3.5" />
              Governance & Leave Approvals
            </button>
            <button
              onClick={() => navigate('attendance')}
              className="px-4 py-2 bg-blue-800/80 hover:bg-blue-800 text-white border border-white/20 rounded-xl font-bold text-xs shadow-sm transition flex items-center gap-1.5"
            >
              <Clock className="w-3.5 h-3.5" />
              Specialist Attendance Hub
            </button>
            <button
              onClick={() => navigate('clinical')}
              className="px-4 py-2 bg-blue-800/80 hover:bg-blue-800 text-white border border-white/20 rounded-xl font-bold text-xs shadow-sm transition flex items-center gap-1.5"
            >
              <FileText className="w-3.5 h-3.5" />
              Review Clinical Reports
            </button>
          </div>
        );

      case 'Accountant':
        return (
          <div className="flex flex-wrap gap-2.5 mt-5">
            <button
              onClick={() => navigate('billing')}
              className="px-4 py-2 bg-white text-blue-700 hover:bg-blue-50 rounded-xl font-bold text-xs shadow-md transition flex items-center gap-1.5"
            >
              <ReceiptText className="w-3.5 h-3.5" />
              Create Tax Invoice
            </button>
            <button
              onClick={() => navigate('billing')}
              className="px-4 py-2 bg-blue-800/80 hover:bg-blue-800 text-white border border-white/20 rounded-xl font-bold text-xs shadow-sm transition flex items-center gap-1.5"
            >
              <CreditCard className="w-3.5 h-3.5" />
              Log Operating Expense
            </button>
          </div>
        );

      case 'Intern Coordinator':
      case 'Interns':
        return (
          <div className="flex flex-wrap gap-2.5 mt-5">
            <button
              onClick={() => navigate('interns')}
              className="px-4 py-2 bg-white text-blue-700 hover:bg-blue-50 rounded-xl font-bold text-xs shadow-md transition flex items-center gap-1.5"
            >
              <GraduationCap className="w-3.5 h-3.5" />
              Intern Learning & Mentors
            </button>
            <button
              onClick={() => navigate('attendance')}
              className="px-4 py-2 bg-blue-800/80 hover:bg-blue-800 text-white border border-white/20 rounded-xl font-bold text-xs shadow-sm transition flex items-center gap-1.5"
            >
              <Clock className="w-3.5 h-3.5" />
              Intern Biometric Punches
            </button>
          </div>
        );

      case 'Coach':
        return (
          <div className="flex flex-wrap gap-2.5 mt-5">
            <button
              onClick={() => navigate('coach')}
              className="px-4 py-2 bg-white text-blue-700 hover:bg-blue-50 rounded-xl font-bold text-xs shadow-md transition flex items-center gap-1.5"
            >
              <Target className="w-3.5 h-3.5" />
              Squad Medical Clearance
            </button>
            <button
              onClick={() => navigate('appointments')}
              className="px-4 py-2 bg-blue-800/80 hover:bg-blue-800 text-white border border-white/20 rounded-xl font-bold text-xs shadow-sm transition flex items-center gap-1.5"
            >
              <Users className="w-3.5 h-3.5" />
              Schedule Squad S&C Session
            </button>
          </div>
        );

      case 'Athlete':
        return (
          <div className="flex flex-wrap gap-2.5 mt-5">
            <button
              onClick={() => navigate('appointments')}
              className="px-4 py-2 bg-white text-blue-700 hover:bg-blue-50 rounded-xl font-bold text-xs shadow-md transition flex items-center gap-1.5"
            >
              <Calendar className="w-3.5 h-3.5" />
              Book Next Rehab Session
            </button>
            <button
              onClick={() => navigate('clinical')}
              className="px-4 py-2 bg-blue-800/80 hover:bg-blue-800 text-white border border-white/20 rounded-xl font-bold text-xs shadow-sm transition flex items-center gap-1.5"
            >
              <Activity className="w-3.5 h-3.5" />
              View My Prescribed Exercises
            </button>
          </div>
        );

      case 'IT Support':
        return (
          <div className="flex flex-wrap gap-2.5 mt-5">
            <button
              onClick={() => navigate('it_control')}
              className="px-4 py-2 bg-white text-blue-700 hover:bg-blue-50 rounded-xl font-bold text-xs shadow-md transition flex items-center gap-1.5"
            >
              <ShieldCheck className="w-3.5 h-3.5" />
              IT Security & Permission Matrix
            </button>
            <button
              onClick={() => navigate('database')}
              className="px-4 py-2 bg-blue-800/80 hover:bg-blue-800 text-white border border-white/20 rounded-xl font-bold text-xs shadow-sm transition flex items-center gap-1.5"
            >
              <Activity className="w-3.5 h-3.5" />
              Supabase Health & RLS
            </button>
          </div>
        );

      default: // Admin, Super Admin, Director
        return (
          <div className="flex flex-wrap gap-2.5 mt-5">
            <button
              onClick={() => navigate('athletes')}
              className="px-4 py-2 bg-white text-blue-700 hover:bg-blue-50 rounded-xl font-bold text-xs shadow-md transition flex items-center gap-1.5"
            >
              <UserPlus className="w-3.5 h-3.5" />
              Register New Athlete
            </button>
            <button
              onClick={() => navigate('appointments')}
              className="px-4 py-2 bg-blue-800/80 hover:bg-blue-800 text-white border border-white/20 rounded-xl font-bold text-xs shadow-sm transition flex items-center gap-1.5"
            >
              <Calendar className="w-3.5 h-3.5" />
              Book Appointment
            </button>
            <button
              onClick={() => navigate('billing')}
              className="px-4 py-2 bg-blue-800/80 hover:bg-blue-800 text-white border border-white/20 rounded-xl font-bold text-xs shadow-sm transition flex items-center gap-1.5"
            >
              <ReceiptText className="w-3.5 h-3.5" />
              Billing & Packages
            </button>
            <button
              onClick={() => navigate('attendance')}
              className="px-4 py-2 bg-blue-800/80 hover:bg-blue-800 text-white border border-white/20 rounded-xl font-bold text-xs shadow-sm transition flex items-center gap-1.5"
            >
              <Clock className="w-3.5 h-3.5" />
              Attendance Hub
            </button>
          </div>
        );
    }
  };

  return (
    <div className="space-y-6">
      {/* Welcome Banner */}
      <div className="bg-gradient-to-r from-blue-700 via-blue-600 to-indigo-700 rounded-3xl p-6 md:p-8 text-white shadow-xl relative overflow-hidden">
        <div className="absolute right-0 top-0 bottom-0 w-1/3 opacity-10 bg-radial from-white to-transparent pointer-events-none" />
        <div className="relative z-10 max-w-2xl">
          <div className="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/15 backdrop-blur-md text-white text-3xs font-bold uppercase tracking-wider mb-3">
            <span>Centre for Sports Science (SIXS) • {role} Portal</span>
          </div>
          <h1 className="text-2xl md:text-3xl font-extrabold tracking-tight">
            Welcome back, {user?.full_name || 'Team Member'}
          </h1>
          <p className="mt-2 text-blue-100 text-xs md:text-sm leading-relaxed">
            All clinical and sports science systems running with full high performance capability on Supabase PostgreSQL.
          </p>

          {renderRoleActions()}
        </div>
      </div>

      {/* KPI Stats Grid */}
      <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs hover:shadow-md transition">
          <div className="flex items-center justify-between">
            <span className="text-2xs font-bold uppercase tracking-wider text-slate-500">Total Registered</span>
            <div className="w-9 h-9 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center">
              <Users className="w-4 h-4" />
            </div>
          </div>
          <div className="mt-3 flex items-baseline gap-2">
            <span className="text-2xl font-extrabold text-slate-900">{totalAthletes}</span>
            <span className="text-2xs font-semibold text-emerald-600 flex items-center">
              <ArrowUpRight className="w-3 h-3" /> +12% this month
            </span>
          </div>
          <p className="mt-1 text-3xs text-slate-400">Athletes, visitors & interns</p>
        </div>

        <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs hover:shadow-md transition">
          <div className="flex items-center justify-between">
            <span className="text-2xs font-bold uppercase tracking-wider text-slate-500">Today's Sessions</span>
            <div className="w-9 h-9 rounded-xl bg-purple-50 text-purple-600 flex items-center justify-center">
              <Calendar className="w-4 h-4" />
            </div>
          </div>
          <div className="mt-3 flex items-baseline gap-2">
            <span className="text-2xl font-extrabold text-slate-900">{todaySessions}</span>
            <span className="text-2xs font-semibold text-purple-600">
              {activeSessions} In Progress
            </span>
          </div>
          <p className="mt-1 text-3xs text-slate-400">Across 6 sports departments</p>
        </div>

        <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs hover:shadow-md transition">
          <div className="flex items-center justify-between">
            <span className="text-2xs font-bold uppercase tracking-wider text-slate-500">Monthly Billing</span>
            <div className="w-9 h-9 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center">
              <ReceiptText className="w-4 h-4" />
            </div>
          </div>
          <div className="mt-3 flex items-baseline gap-2">
            <span className="text-2xl font-extrabold text-slate-900">₹{totalRevenue.toLocaleString()}</span>
            <span className="text-2xs font-semibold text-emerald-600">92% Collected</span>
          </div>
          <p className="mt-1 text-3xs text-slate-400">Packages, consultations & DYES</p>
        </div>

        <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs hover:shadow-md transition">
          <div className="flex items-center justify-between">
            <span className="text-2xs font-bold uppercase tracking-wider text-slate-500">Duty Attendance</span>
            <div className="w-9 h-9 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center">
              <Clock className="w-4 h-4" />
            </div>
          </div>
          <div className="mt-3 flex items-baseline gap-2">
            <span className="text-2xl font-extrabold text-slate-900">100%</span>
            <span className="text-2xs font-semibold text-emerald-600">All Specialists In</span>
          </div>
          <p className="mt-1 text-3xs text-slate-400">Biometric verified duty status</p>
        </div>
      </div>

      {/* Main Split Content: Active Consultations & Clinical Governance */}
      <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {/* Left Column: Today's Session Queue */}
        <div className="lg:col-span-2 bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
          <div className="p-5 border-b border-slate-100 flex items-center justify-between">
            <div>
              <h2 className="font-extrabold text-sm text-slate-900">Today's Scheduled Consultations</h2>
              <p className="text-3xs text-slate-400">Live feed of patient sessions in progress across clinical bays</p>
            </div>
            <button
              onClick={() => navigate('appointments')}
              className="text-xs font-bold text-blue-600 hover:text-blue-700 transition"
            >
              View Full Schedule →
            </button>
          </div>

          <div className="divide-y divide-slate-100">
            {DEMO_SESSIONS.slice(0, 4).map((session) => (
              <div key={session.id} className="p-4 hover:bg-slate-50/70 transition flex items-center justify-between">
                <div className="flex items-center gap-3">
                  <div className={`w-9 h-9 rounded-xl flex items-center justify-center font-bold text-xs ${
                    session.status === 'in_progress' ? 'bg-emerald-100 text-emerald-700 animate-pulse' : 'bg-slate-100 text-slate-600'
                  }`}>
                    {session.scheduled_time.split(' ')[0]}
                  </div>
                  <div>
                    <h3 className="font-bold text-slate-900 text-xs">{session.athlete_name}</h3>
                    <p className="text-3xs text-slate-400 font-mono">
                      {session.athlete_uid} • {session.department_name} ({session.specialist_name})
                    </p>
                  </div>
                </div>

                <div className="flex items-center gap-3">
                  <span className={`px-2.5 py-1 rounded-lg text-3xs font-extrabold ${
                    session.status === 'in_progress' ? 'bg-emerald-100 text-emerald-800' :
                    session.status === 'completed' ? 'bg-blue-100 text-blue-800' :
                    'bg-slate-100 text-slate-600'
                  }`}>
                    {session.status.replace('_', ' ')}
                  </span>
                  <button
                    onClick={() => navigate('clinical')}
                    className="px-2.5 py-1 bg-blue-50 text-blue-700 hover:bg-blue-100 rounded-lg text-2xs font-bold transition"
                  >
                    Open SOAP
                  </button>
                </div>
              </div>
            ))}
          </div>
        </div>

        {/* Right Column: Governance Alerts & Active Subscriptions */}
        <div className="space-y-6">
          {/* Active Packages Widget */}
          <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-5 space-y-3">
            <div className="flex items-center justify-between border-b border-slate-100 pb-2">
              <h3 className="font-extrabold text-sm text-slate-900">Active Multi-Session Care</h3>
              <button onClick={() => navigate('billing')} className="text-3xs font-bold text-blue-600 hover:underline">
                View All
              </button>
            </div>

            <div className="space-y-2.5">
              {DEMO_PATIENT_PACKAGES.map(pkg => (
                <div key={pkg.id} className="p-3 bg-slate-50 rounded-xl border border-slate-200 text-xs space-y-1">
                  <div className="flex justify-between items-center">
                    <span className="font-bold text-slate-900">{pkg.athlete_name}</span>
                    <span className="text-3xs font-extrabold text-blue-600 font-mono">
                      {pkg.sessions_completed}/{pkg.total_sessions} Used
                    </span>
                  </div>
                  <p className="text-3xs text-slate-500">{pkg.package_name}</p>
                </div>
              ))}
            </div>
          </div>

          {/* Pending Governance Approvals */}
          <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-5 space-y-3">
            <div className="flex items-center justify-between border-b border-slate-100 pb-2">
              <h3 className="font-extrabold text-sm text-slate-900">Clinical Governance Alerts</h3>
              <span className="w-2 h-2 rounded-full bg-amber-500" />
            </div>

            <div className="space-y-2 text-xs">
              <div className="p-2.5 bg-amber-50/70 border border-amber-200 rounded-xl flex items-start gap-2">
                <AlertCircle className="w-4 h-4 text-amber-600 shrink-0 mt-0.5" />
                <div>
                  <p className="font-bold text-amber-900 text-2xs">Pending Leave Request</p>
                  <p className="text-3xs text-amber-700 mt-0.5">
                    {DEMO_LEAVE_REQUESTS[1].staff_name} applied for Casual Leave ({DEMO_LEAVE_REQUESTS[1].start_date}).
                  </p>
                </div>
              </div>

              <div className="p-2.5 bg-blue-50/70 border border-blue-200 rounded-xl flex items-start gap-2">
                <Activity className="w-4 h-4 text-blue-600 shrink-0 mt-0.5" />
                <div>
                  <p className="font-bold text-blue-900 text-2xs">Patient Transfer Pending</p>
                  <p className="text-3xs text-blue-700 mt-0.5">
                    {DEMO_TRANSFERS[0].athlete_name}: {DEMO_TRANSFERS[0].from_specialist} → {DEMO_TRANSFERS[0].to_specialist}.
                  </p>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  );
};
