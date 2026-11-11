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
  FileText
} from 'lucide-react';
import { DEMO_ATHLETES, DEMO_SESSIONS, DEMO_INVOICES, DEMO_DEPARTMENTS } from '../lib/supabase';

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

  return (
    <div className="space-y-6">
      {/* Welcome Banner */}
      <div className="bg-gradient-to-r from-blue-700 via-blue-600 to-indigo-700 rounded-3xl p-6 md:p-8 text-white shadow-xl relative overflow-hidden">
        <div className="absolute right-0 top-0 bottom-0 w-1/3 opacity-10 bg-radial from-white to-transparent pointer-events-none" />
        <div className="relative z-10 max-w-2xl">
          <div className="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/15 backdrop-blur-md text-white text-3xs font-bold uppercase tracking-wider mb-3">
            <span>Centre for Sports Science • {role} Workspace</span>
          </div>
          <h1 className="text-2xl md:text-3xl font-extrabold tracking-tight">
            Welcome back, {user?.full_name || 'Team Member'}
          </h1>
          <p className="mt-2 text-blue-100 text-xs md:text-sm leading-relaxed">
            All systems are functioning in high performance mode. You have {todaySessions} scheduled sessions and {activeSessions} active consultation in progress today.
          </p>

          <div className="flex flex-wrap gap-3 mt-5">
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
              onClick={() => navigate('clinical')}
              className="px-4 py-2 bg-blue-800/80 hover:bg-blue-800 text-white border border-white/20 rounded-xl font-bold text-xs shadow-sm transition flex items-center gap-1.5"
            >
              <Activity className="w-3.5 h-3.5" />
              Open Clinical Workspace
            </button>
          </div>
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
          <p className="mt-1 text-3xs text-slate-400">Across all sports departments</p>
        </div>

        <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs hover:shadow-md transition">
          <div className="flex items-center justify-between">
            <span className="text-2xs font-bold uppercase tracking-wider text-slate-500">Monthly Invoicing</span>
            <div className="w-9 h-9 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center">
              <ReceiptText className="w-4 h-4" />
            </div>
          </div>
          <div className="mt-3 flex items-baseline gap-2">
            <span className="text-2xl font-extrabold text-slate-900">₹{totalRevenue.toLocaleString()}</span>
            <span className="text-2xs font-semibold text-emerald-600">92% Collected</span>
          </div>
          <p className="mt-1 text-3xs text-slate-400">Includes packages & treatments</p>
        </div>

        <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs hover:shadow-md transition">
          <div className="flex items-center justify-between">
            <span className="text-2xs font-bold uppercase tracking-wider text-slate-500">Specialist Attendance</span>
            <div className="w-9 h-9 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center">
              <Clock className="w-4 h-4" />
            </div>
          </div>
          <div className="mt-3 flex items-baseline gap-2">
            <span className="text-2xl font-extrabold text-slate-900">100%</span>
            <span className="text-2xs font-semibold text-emerald-600">5 on duty</span>
          </div>
          <p className="mt-1 text-3xs text-slate-400">All departments fully covered</p>
        </div>
      </div>

      {/* Main Content Split: Today's Appointments & Departments Overview */}
      <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {/* Today's Appointments Queue */}
        <div className="lg:col-span-2 bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs">
          <div className="flex items-center justify-between pb-4 border-b border-slate-100">
            <div>
              <h2 className="text-sm font-bold text-slate-900">Today's Appointment Queue</h2>
              <p className="text-3xs text-slate-500">Live scheduling & patient intake tracking</p>
            </div>
            <button
              onClick={() => navigate('appointments')}
              className="text-xs font-semibold text-blue-600 hover:text-blue-700 flex items-center gap-1"
            >
              View Full Calendar <ArrowUpRight className="w-3.5 h-3.5" />
            </button>
          </div>

          <div className="divide-y divide-slate-100 mt-2">
            {DEMO_SESSIONS.slice(0, 4).map((session) => (
              <div key={session.id} className="py-3 flex items-center justify-between hover:bg-slate-50/80 px-2 rounded-xl transition">
                <div className="flex items-center gap-3">
                  <div className="w-10 h-10 rounded-xl bg-blue-50 border border-blue-100 text-blue-700 flex flex-col items-center justify-center font-bold text-2xs">
                    <span>{session.scheduled_time.split(' ')[0]}</span>
                    <span className="text-3xs uppercase font-medium">{session.scheduled_time.split(' ')[1]}</span>
                  </div>
                  <div>
                    <h4 className="text-xs font-bold text-slate-900 flex items-center gap-2">
                      {session.athlete_name}
                      <span className="text-3xs px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 font-medium">
                        {session.sport_type}
                      </span>
                    </h4>
                    <p className="text-2xs text-slate-500">
                      {session.department_name} • <span className="font-semibold text-slate-700">{session.specialist_name}</span>
                    </p>
                  </div>
                </div>

                <div className="flex items-center gap-3">
                  <span className={`text-3xs px-2.5 py-1 rounded-full font-bold uppercase tracking-wider ${
                    session.status === 'in_progress'
                      ? 'bg-amber-100 text-amber-800 animate-pulse'
                      : session.status === 'completed'
                      ? 'bg-emerald-100 text-emerald-800'
                      : 'bg-blue-100 text-blue-800'
                  }`}>
                    {session.status.replace('_', ' ')}
                  </span>
                  <button
                    onClick={() => navigate('clinical')}
                    className="px-2.5 py-1 text-2xs font-semibold text-blue-600 hover:bg-blue-50 rounded-lg transition"
                  >
                    View Notes
                  </button>
                </div>
              </div>
            ))}
          </div>
        </div>

        {/* Sports Science Departments */}
        <div className="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs flex flex-col">
          <div className="flex items-center justify-between pb-3 border-b border-slate-100">
            <div>
              <h2 className="text-sm font-bold text-slate-900">Active Departments</h2>
              <p className="text-3xs text-slate-500">Centres of Sports Science Excellence</p>
            </div>
          </div>

          <div className="space-y-3 mt-4 flex-1">
            {DEMO_DEPARTMENTS.slice(0, 5).map((dept) => (
              <div key={dept.id} className="p-3 rounded-xl border border-slate-100 bg-slate-50/50 hover:bg-slate-50 transition">
                <div className="flex items-center justify-between mb-1">
                  <h4 className="text-xs font-bold text-slate-800">{dept.name}</h4>
                  <span className="text-3xs font-mono font-bold bg-blue-100 text-blue-700 px-1.5 py-0.5 rounded">
                    {dept.code}
                  </span>
                </div>
                <p className="text-3xs text-slate-500">Head: {dept.hod_name}</p>
              </div>
            ))}
          </div>
        </div>
      </div>
    </div>
  );
};
