import React, { useState, useEffect } from 'react';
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
  Play,
  RotateCcw,
  Search,
  Check,
  X,
  ChevronDown,
  Package
} from 'lucide-react';
import { 
  DEMO_ATHLETES, 
  DEMO_SESSIONS, 
  DEMO_GROUP_SESSIONS,
  DEMO_INVOICES, 
  DEMO_DEPARTMENTS, 
  DEMO_LEAVE_REQUESTS,
  DEMO_TRANSFERS,
  DEMO_PATIENT_PACKAGES,
  supabase,
  isSupabaseConfigured
} from '../lib/supabase';

interface DashboardViewProps {
  onNavigate?: (tab: string) => void;
  onSelectTab?: (tab: string) => void;
}

export const DashboardView: React.FC<DashboardViewProps> = ({ onNavigate, onSelectTab }) => {
  const { user, role, activeBranch } = useAuth();
  const navigate = onNavigate || onSelectTab || (() => {});

  const [activeFrontdeskTab, setActiveFrontdeskTab] = useState<'walkins' | 'groups' | 'reschedule'>('walkins');
  const [searchTerm, setSearchTerm] = useState('');
  const [showPackagesPanel, setShowPackagesPanel] = useState(false);
  const [userPackageSearch, setUserPackageSearch] = useState('');
  const [expandedPkgUserId, setExpandedPkgUserId] = useState<number | null>(null);

  const [athletesList, setAthletesList] = useState<any[]>(DEMO_ATHLETES);
  const [sessionsList, setSessionsList] = useState<any[]>(DEMO_SESSIONS);

  // Synchronize real registrations and sessions from Supabase
  useEffect(() => {
    let isMounted = true;
    const fetchRealData = async () => {
      if (isSupabaseConfigured) {
        try {
          const { data: regData } = await supabase.from('registrations').select('*');
          if (regData && isMounted) {
            const mapped = regData.map((r: any) => ({
              id: r.id,
              athlete_uid: r.uhid || `ATH-${r.id}`,
              full_name: r.full_name,
              category: r.category || 'Athlete',
              sport_type: r.primary_sport || 'General Athletics',
              visit_purpose: r.visit_purpose || '',
              phone: r.phone || '',
              created_at: r.created_at
            }));
            setAthletesList(mapped);
          }
          const { data: sessData } = await supabase.from('session_allocations').select('*');
          if (sessData && isMounted) {
            setSessionsList(sessData);
          }
        } catch (e) {
          console.warn('Dashboard real data load notice:', e);
        }
      }
    };
    fetchRealData();
    return () => { isMounted = false; };
  }, []);

  const athleteCount = athletesList.filter(a => a.category === 'Athlete' || (!a.category && (a as any).role !== 'Intern')).length;
  const internCount = athletesList.filter(a => a.category === 'Intern' || (a as any).role === 'Intern').length;
  const visitorCount = athletesList.filter(a => a.category === 'Visitor').length;
  const packageCount = DEMO_PATIENT_PACKAGES.length;

  const todaySessions = sessionsList.filter(s => s.scheduled_date === '2026-11-12').length;
  const activeSessions = sessionsList.filter(s => s.status === 'in_progress').length;
  const totalRevenue = DEMO_INVOICES.reduce((acc, curr) => acc + curr.final_amount, 0);

  // Clusters for interns matching legacy admin_dashboard.php lines 1850-1920
  const internClusters = [
    { cluster: 1, count: 0, capacity: 50 },
    { cluster: 2, count: 0, capacity: 50 },
    { cluster: 3, count: 0, capacity: 50 },
  ];

  // Reschedule Requests Queue (matching reschedule_queue_ensure_table in legacy admin_dashboard.php)
  const [rescheduleQueue, setRescheduleQueue] = useState<any[]>([]);

  // Group Sessions
  const [demoGroupSessions] = useState<any[]>(DEMO_GROUP_SESSIONS);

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
              Department KPI Reports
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
              Generate Tax Invoice
            </button>
            <button
              onClick={() => navigate('billing')}
              className="px-4 py-2 bg-blue-800/80 hover:bg-blue-800 text-white border border-white/20 rounded-xl font-bold text-xs shadow-sm transition flex items-center gap-1.5"
            >
              <CreditCard className="w-3.5 h-3.5" />
              Collections Ledger
            </button>
          </div>
        );

      default: // Admin, Super Admin, Director, IT Support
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
              Staff Presence
            </button>
          </div>
        );
    }
  };

  const handleApproveReschedule = (id: number) => {
    setRescheduleQueue(rescheduleQueue.map(item => item.id === id ? { ...item, status: 'Approved' } : item));
  };

  const handleRejectReschedule = (id: number) => {
    setRescheduleQueue(rescheduleQueue.map(item => item.id === id ? { ...item, status: 'Rejected' } : item));
  };

  return (
    <div className="space-y-6">
      {/* Welcome Banner */}
      <div className="bg-gradient-to-r from-blue-700 via-blue-600 to-indigo-700 rounded-3xl p-6 md:p-8 text-white shadow-xl relative overflow-hidden">
        <div className="absolute right-0 top-0 bottom-0 w-1/3 opacity-10 bg-radial from-white to-transparent pointer-events-none" />
        <div className="relative z-10 max-w-2xl">
          <div className="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/15 backdrop-blur-md text-white text-3xs font-bold uppercase tracking-wider mb-3">
            <span>Centre for Sports Science • {role} Hub</span>
            <span>·</span>
            <span>Node: {activeBranch.name}</span>
          </div>
          <h1 className="text-2xl md:text-3xl font-extrabold tracking-tight">
            Welcome back, {user?.full_name || user?.name || 'Team Member'}
          </h1>
          <p className="mt-2 text-blue-100 text-xs md:text-sm leading-relaxed">
            All clinical and sports science systems running with full high performance capability on Supabase PostgreSQL.
          </p>

          {renderRoleActions()}
        </div>
      </div>

      {/* 4 Legacy KPI Stats Cards (admin_dashboard.php lines 1432-1520) */}
      <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
        <div className="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 p-6 rounded-2xl flex items-center justify-between">
          <div>
            <p className="text-slate-500 text-sm font-semibold uppercase tracking-wider">Total Athletes</p>
            <p className="text-3xl font-extrabold text-[#0a192f] mt-1">{athleteCount}</p>
          </div>
          <div className="w-12 h-12 rounded-full bg-blue-500/20 flex items-center justify-center text-blue-500 text-2xl select-none">
            🏃
          </div>
        </div>

        <div className="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 p-6 rounded-2xl flex items-center justify-between">
          <div>
            <p className="text-slate-500 text-sm font-semibold uppercase tracking-wider">Total Interns</p>
            <p className="text-3xl font-extrabold text-[#0a192f] mt-1">{internCount}</p>
          </div>
          <div className="w-12 h-12 rounded-full bg-yellow-500/20 flex items-center justify-center text-yellow-500 text-2xl select-none">
            🎓
          </div>
        </div>

        <div className="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 p-6 rounded-2xl flex items-center justify-between">
          <div>
            <p className="text-slate-500 text-sm font-semibold uppercase tracking-wider">Total Visitors</p>
            <p className="text-3xl font-extrabold text-[#0a192f] mt-1">{visitorCount}</p>
          </div>
          <div className="w-12 h-12 rounded-full bg-green-500/20 flex items-center justify-center text-green-500 text-2xl select-none">
            👁️
          </div>
        </div>

        <div
          id="kpi-packages-card"
          onClick={() => setShowPackagesPanel(!showPackagesPanel)}
          className="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 p-6 rounded-2xl flex items-center justify-between cursor-pointer hover:shadow-md transition group"
          title="Click to toggle user packages breakdown"
        >
          <div>
            <p className="text-slate-500 text-sm font-semibold uppercase tracking-wider group-hover:text-purple-600 transition">
              Packages
            </p>
            <p className="text-3xl font-extrabold text-[#0a192f] mt-1">{packageCount}</p>
          </div>
          <div className="w-12 h-12 rounded-full bg-purple-500/20 flex items-center justify-center text-purple-500 text-2xl select-none group-hover:scale-110 transition">
            📦
          </div>
        </div>
      </div>

      {/* Packages List Panel (admin_dashboard.php lines 1526-1780) */}
      {showPackagesPanel && (
        <div className="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 p-6 rounded-2xl fade-in space-y-4">
          <div className="flex flex-col sm:flex-row sm:items-center justify-between border-b border-slate-200/60 pb-4 gap-3">
            <div className="flex items-center gap-3">
              <div className="w-8 h-8 bg-purple-50 text-purple-600 rounded-lg flex items-center justify-center text-sm shadow-xs border border-purple-100">
                📦
              </div>
              <div>
                <h2 className="text-sm font-black uppercase tracking-widest text-[#0a192f]">User Packages</h2>
                <p className="text-[11px] text-slate-500 font-medium">Click a user's name to view package history</p>
              </div>
            </div>

            <div className="flex items-center gap-3">
              <div className="relative">
                <Search className="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-2.5" />
                <input
                  type="text"
                  placeholder="Search user name..."
                  value={userPackageSearch}
                  onChange={(e) => setUserPackageSearch(e.target.value)}
                  className="w-48 sm:w-64 pl-8 pr-3 py-1.5 text-xs bg-white/80 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-purple-500/20 focus:border-purple-500 transition"
                />
              </div>
              <button
                onClick={() => setShowPackagesPanel(false)}
                className="text-slate-400 hover:text-slate-600 p-1.5 rounded-lg hover:bg-slate-100 transition"
              >
                ✕
              </button>
            </div>
          </div>

          <div className="overflow-x-auto max-h-[480px] overflow-y-auto rounded-xl border border-slate-200/70 shadow-inner bg-white/30 custom-scrollbar">
            <table className="w-full text-left border-collapse text-sm">
              <thead className="sticky top-0 bg-slate-50/95 backdrop-blur-md z-10 shadow-2xs border-b border-slate-200">
                <tr className="text-slate-500 text-xs uppercase tracking-wider">
                  <th className="p-4 font-bold">Name</th>
                  <th className="p-4 font-bold">Package</th>
                  <th className="p-4 font-bold text-center">Total</th>
                  <th className="p-4 font-bold text-center">Completed</th>
                  <th className="p-4 font-bold text-center">Remaining</th>
                  <th className="p-4 font-bold text-right">Action</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {DEMO_PATIENT_PACKAGES.filter(p => p.athlete_name.toLowerCase().includes(userPackageSearch.toLowerCase())).map((pkg) => {
                  const remaining = pkg.total_sessions - pkg.sessions_completed;
                  const isDone = remaining <= 0;
                  const isExpanded = expandedPkgUserId === pkg.id;
                  return (
                    <React.Fragment key={pkg.id}>
                      <tr
                        onClick={() => setExpandedPkgUserId(isExpanded ? null : pkg.id)}
                        className="hover:bg-purple-50/40 transition cursor-pointer group"
                      >
                        <td className="p-4 font-bold text-[#0a192f]">
                          <div className="flex items-center gap-2">
                            <span className="group-hover:text-purple-600 transition flex items-center gap-1.5">
                              {pkg.athlete_name}
                              <ChevronDown className={`w-3.5 h-3.5 text-slate-400 group-hover:text-purple-600 transition-transform ${isExpanded ? 'rotate-180' : ''}`} />
                            </span>
                          </div>
                        </td>
                        <td className="p-4 text-slate-600 font-medium">{pkg.package_name}</td>
                        <td className="p-4 text-center font-bold text-slate-500">{pkg.total_sessions}</td>
                        <td className="p-4 text-center font-bold text-blue-600">{pkg.sessions_completed}</td>
                        <td className={`p-4 text-center font-bold ${isDone ? 'text-red-500' : 'text-green-600'}`}>{remaining}</td>
                        <td className="p-4 text-right" onClick={(e) => e.stopPropagation()}>
                          {isDone ? (
                            <button
                              onClick={() => alert(`Renew package for ${pkg.athlete_name}`)}
                              className="bg-blue-600 hover:bg-blue-700 text-white text-xs px-3 py-1.5 rounded-lg font-bold shadow-xs transition"
                            >
                              Renew
                            </button>
                          ) : (
                            <span className="text-[10px] uppercase font-black text-slate-400 tracking-wider">Active</span>
                          )}
                        </td>
                      </tr>
                      {isExpanded && (
                        <tr className="bg-slate-50/90 border-b border-slate-200/80">
                          <td colSpan={6} className="p-4 pl-8">
                            <div className="bg-white p-4 rounded-xl border border-slate-200/80 shadow-xs space-y-2">
                              <p className="text-xs font-bold uppercase tracking-wider text-slate-500">📜 Package Allocation Record</p>
                              <p className="text-xs text-slate-700">Assigned: <b>{(pkg as any).assigned_at || (pkg as any).start_date || '2026-11-01'}</b> | Status: <b>{pkg.status}</b></p>
                              <div className="w-full bg-slate-100 h-2 rounded-full overflow-hidden">
                                <div className="bg-purple-600 h-full" style={{ width: `${(pkg.sessions_completed / pkg.total_sessions) * 100}%` }} />
                              </div>
                            </div>
                          </td>
                        </tr>
                      )}
                    </React.Fragment>
                  );
                })}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {/* Intern Clusters Panel (admin_dashboard.php lines 1850-1920) */}
      <div className="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 p-6 rounded-2xl">
        <div className="flex items-center justify-between border-b border-white/50 pb-4 mb-4">
          <div className="flex items-center gap-3">
            <div className="w-8 h-8 bg-blue-50 text-blue-600 rounded-lg flex items-center justify-center text-sm shadow-xs border border-blue-100">
              🎓
            </div>
            <h2 className="text-sm font-black uppercase tracking-widest text-[#0a192f]">Intern Clusters</h2>
          </div>
        </div>

        <div className="flex flex-wrap gap-4" id="intern-batch-list-container">
          {internClusters.map((batch) => {
            const pct = Math.min(100, (batch.count / batch.capacity) * 100);
            const color = batch.count >= batch.capacity ? 'text-red-500' : (batch.count > 40 ? 'text-amber-500' : 'text-blue-600');
            return (
              <div
                key={batch.cluster}
                className="bg-white/60 border border-white/50 rounded-xl p-4 shadow-2xs min-w-[160px] flex-1 md:flex-none"
              >
                <div className="flex justify-between items-center mb-2">
                  <span className="text-[10px] font-black text-slate-400 uppercase tracking-wider">
                    Cluster {batch.cluster}
                  </span>
                  <span className={`text-[10px] font-bold ${color}`}>
                    {batch.count}/{batch.capacity}
                  </span>
                </div>
                <div className="h-1.5 w-full bg-slate-100 rounded-full overflow-hidden">
                  <div className="h-full bg-blue-500 rounded-full transition-all" style={{ width: `${pct}%` }} />
                </div>
              </div>
            );
          })}
        </div>
      </div>

      {/* Frontdesk Tabs (Matching Legacy PHP admin_dashboard.php lines 1928-1960) */}
      <div>
        <div className="inline-flex bg-white/90 backdrop-blur-2xl border border-white/50 rounded-xl p-1 gap-1 shadow-xs">
          <button
            type="button"
            onClick={() => setActiveFrontdeskTab('walkins')}
            className={`px-4 py-2 rounded-lg text-xs font-bold uppercase tracking-wider transition ${
              activeFrontdeskTab === 'walkins'
                ? 'bg-[#005af5] text-white shadow-sm'
                : 'text-slate-600 hover:text-[#005af5] hover:bg-white/80'
            }`}
          >
            Recent Walk-ins & Registrations
            {athletesList.length > 0 && (
              <span className="ml-2 inline-flex items-center justify-center min-w-[18px] h-[18px] px-1 rounded-full bg-red-600 text-white text-[10px] font-bold">
                {athletesList.length}
              </span>
            )}
          </button>

          <button
            type="button"
            onClick={() => setActiveFrontdeskTab('groups')}
            className={`px-4 py-2 rounded-lg text-xs font-bold uppercase tracking-wider transition ${
              activeFrontdeskTab === 'groups'
                ? 'bg-[#005af5] text-white shadow-sm'
                : 'text-slate-600 hover:text-[#005af5] hover:bg-white/80'
            }`}
          >
            Group Sessions
          </button>

          <button
            type="button"
            onClick={() => setActiveFrontdeskTab('reschedule')}
            className={`px-4 py-2 rounded-lg text-xs font-bold uppercase tracking-wider transition flex items-center gap-1.5 ${
              activeFrontdeskTab === 'reschedule'
                ? 'bg-[#005af5] text-white shadow-sm'
                : 'text-slate-600 hover:text-[#005af5] hover:bg-white/80'
            }`}
          >
            <span>Reschedule</span>
            {rescheduleQueue.filter(r => r.status === 'Pending').length > 0 && (
              <span className="inline-flex items-center justify-center min-w-[18px] h-[18px] px-1 rounded-full bg-red-600 text-white text-[10px] font-bold">
                {rescheduleQueue.filter(r => r.status === 'Pending').length}
              </span>
            )}
          </button>
        </div>
      </div>

      {/* Frontdesk Panel (Matching Legacy PHP admin_dashboard.php lines 1964-2035) */}
      <div className="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
        <div className="p-5 border-b border-white/50 flex flex-wrap items-center justify-between gap-4">
          <div className="flex items-center gap-4">
            <h2 className="text-lg font-bold text-[#0a192f]">
              {activeFrontdeskTab === 'walkins' && 'Recent Walk-ins & Registrations'}
              {activeFrontdeskTab === 'groups' && 'High Performance Group Sessions'}
              {activeFrontdeskTab === 'reschedule' && 'Reschedule Queue'}
            </h2>
            <div className="relative group">
              <Search className="h-4 w-4 text-slate-400 absolute left-3 top-2.5" />
              <input
                type="text"
                placeholder="Search by name, sport, or ID..."
                value={searchTerm}
                onChange={(e) => setSearchTerm(e.target.value)}
                className="pl-9 pr-4 py-1.5 bg-slate-50 border border-slate-200 rounded-xl text-xs focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5] outline-none transition-all w-64 md:w-80"
              />
            </div>
          </div>
        </div>

        {/* Sub-tab 1: Walk-ins (Matching legacy admin_dashboard.php lines 2008-2035) */}
        {activeFrontdeskTab === 'walkins' && (
          <div className="overflow-x-auto">
            <table className="w-full text-left border-collapse text-xs">
              <thead>
                <tr className="bg-slate-50/70 text-slate-500 font-semibold backdrop-blur-sm border-b border-slate-200 uppercase tracking-wider text-[11px]">
                  <th className="py-3 px-4">Name</th>
                  <th className="py-3 px-4">Category</th>
                  <th className="py-3 px-4">Purpose / Sport</th>
                  <th className="py-3 px-4">Contact</th>
                  <th className="py-3 px-4">Date Registered</th>
                  <th className="py-3 px-4">Day & Slot</th>
                  <th className="py-3 px-4">Referred to</th>
                  <th className="py-3 px-4">Notes & Remarks</th>
                  <th className="py-3 px-4 text-right">Action</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100 text-sm">
                {athletesList.filter(a => (a.full_name || '').toLowerCase().includes(searchTerm.toLowerCase())).length === 0 ? (
                  <tr>
                    <td colSpan={9} className="py-12 text-center text-slate-400">
                      <Users className="w-8 h-8 text-slate-300 stroke-[1.5] mx-auto mb-2" />
                      <p className="text-xs font-semibold text-slate-600">No walk-ins or registrations recorded</p>
                      <p className="text-3xs text-slate-400 mt-0.5">Click "+ New Registration" above to register an athlete or visitor.</p>
                    </td>
                  </tr>
                ) : (
                  athletesList.filter(a => (a.full_name || '').toLowerCase().includes(searchTerm.toLowerCase())).map((ath, idx) => {
                    const getHistoryText = (): string => {
                      if (typeof (ath as any).medical_history === 'string' && (ath as any).medical_history) {
                        return (ath as any).medical_history;
                      }
                      if (typeof ath.visit_purpose === 'string' && ath.visit_purpose) {
                        return ath.visit_purpose;
                      }
                      if (Array.isArray(ath.medical_history_docs) && ath.medical_history_docs.length > 0) {
                        return ath.medical_history_docs.map(d => d.name || '').filter(Boolean).join(', ');
                      }
                      return '';
                    };
                    const historyText = getHistoryText();
                    const isUrgent = idx === 0 || historyText.toLowerCase().includes('acute');
                    return (
                      <tr
                        key={ath.id}
                        className={`hover:bg-blue-50/40 transition text-xs ${isUrgent ? 'urgent-glow' : ''}`}
                      >
                        <td className="py-3 px-4 font-bold text-[#0a192f]">
                          <div className="flex items-center gap-2">
                            <span>{ath.full_name}</span>
                            {isUrgent && (
                              <span className="glass-badge">URGENT</span>
                            )}
                          </div>
                          <p className="text-[10px] font-mono text-slate-400 font-normal">{ath.athlete_uid}</p>
                        </td>
                        <td className="py-3 px-4">
                          <span className={`px-2 py-0.5 rounded-full text-[10px] font-extrabold uppercase tracking-wider ${
                            ath.category === 'Athlete' ? 'bg-blue-100 text-blue-800' :
                            ath.category === 'Intern' ? 'bg-yellow-100 text-yellow-800' :
                            'bg-emerald-100 text-emerald-800'
                          }`}>
                            {ath.category || 'Athlete'}
                          </span>
                        </td>
                        <td className="py-3 px-4 text-slate-700 font-medium">
                          {ath.sport || ath.sport_type || 'General Conditioning'}
                        </td>
                        <td className="py-3 px-4 font-mono text-slate-600">
                          {ath.phone || '+91 98765 43210'}
                        </td>
                        <td className="py-3 px-4 text-slate-600">
                          11 Nov 2026
                        </td>
                        <td className="py-3 px-4 font-bold text-slate-800">
                          11:30 AM
                        </td>
                        <td className="py-3 px-4 text-blue-700 font-medium">
                          {ath.assigned_specialist || 'Dr. Sarah Jenkins (Physio)'}
                        </td>
                        <td className="py-3 px-4 text-slate-500 italic max-w-xs truncate" title={historyText || 'Routine assessment'}>
                          {historyText || 'Routine biomechanical assessment'}
                        </td>
                        <td className="py-3 px-4 text-right">
                          <div className="inline-flex items-center gap-1.5">
                            <button
                              onClick={() => navigate('clinical')}
                              className="bg-blue-600 hover:bg-blue-700 text-white text-[11px] px-2.5 py-1 rounded-lg font-bold shadow-xs transition"
                            >
                              Open
                            </button>
                            <button
                              onClick={() => navigate('billing')}
                              className="bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] px-2.5 py-1 rounded-lg font-bold shadow-xs transition"
                            >
                              Bill
                            </button>
                          </div>
                        </td>
                      </tr>
                    );
                  })
                )}
              </tbody>
            </table>
          </div>
        )}

        {/* Sub-tab 2: Groups */}
        {activeFrontdeskTab === 'groups' && (
          <div className="p-5 space-y-4">
            <div className="flex items-center justify-between">
              <div>
                <h3 className="text-sm font-bold text-slate-800">High Performance Group Conditioning Sessions</h3>
                <p className="text-xs text-slate-500">Multi-athlete tactical conditioning and injury prevention drills</p>
              </div>
              <button
                onClick={() => alert('New Group Session Creator opened!')}
                className="px-3.5 py-1.5 bg-blue-600 text-white rounded-xl text-xs font-bold hover:bg-blue-700 transition"
              >
                + Create Group Session
              </button>
            </div>

            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              {demoGroupSessions.length === 0 ? (
                <div className="col-span-2 py-10 text-center text-slate-400 bg-slate-50/50 rounded-2xl border border-slate-200/60">
                  <Users className="w-8 h-8 text-slate-300 stroke-[1.5] mx-auto mb-2" />
                  <p className="text-xs font-semibold text-slate-600">No active group conditioning sessions</p>
                  <p className="text-3xs text-slate-400 mt-0.5">Click "+ Create Group Session" to schedule group drills.</p>
                </div>
              ) : (
                demoGroupSessions.map((group) => (
                  <div key={group.id} className="p-4 rounded-xl border border-slate-200/80 bg-slate-50/50 space-y-3">
                    <div className="flex items-center justify-between">
                      <span className="font-mono text-3xs font-bold text-blue-700 bg-blue-50 px-2.5 py-1 rounded-md border border-blue-200">
                        {group.sport}
                      </span>
                      <span className="text-xs font-bold text-slate-600">
                        {group.enrolled}/{group.capacity} Athletes
                      </span>
                    </div>
                    <div>
                      <h4 className="text-xs font-bold text-slate-900">{group.name}</h4>
                      <p className="text-2xs text-slate-500 mt-0.5">Trainer: <b>{group.coach_specialist}</b></p>
                    </div>
                    <div className="pt-2 border-t border-slate-200 flex items-center justify-between text-2xs text-slate-600">
                      <span>{group.time}</span>
                      <span className="font-semibold text-slate-700">{group.location}</span>
                    </div>
                  </div>
                ))
              )}
            </div>
          </div>
        )}

        {/* Sub-tab 3: Reschedule Queue */}
        {activeFrontdeskTab === 'reschedule' && (
          <div className="p-5 space-y-4">
            <h3 className="text-sm font-bold text-slate-800">Pending Reschedule Requests Queue</h3>
            <div className="overflow-x-auto">
              <table className="w-full text-left text-xs border-collapse">
                <thead>
                  <tr className="bg-slate-50 text-slate-500 font-bold border-b border-slate-200">
                    <th className="py-3 px-4">Athlete</th>
                    <th className="py-3 px-4">Department & Specialist</th>
                    <th className="py-3 px-4">Original Slot</th>
                    <th className="py-3 px-4">Requested Shift Slot</th>
                    <th className="py-3 px-4">Athlete Reason</th>
                    <th className="py-3 px-4">Status</th>
                    <th className="py-3 px-4">Front Desk Decision</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {rescheduleQueue.length === 0 ? (
                    <tr>
                      <td colSpan={7} className="py-8 text-center text-slate-400">
                        No pending reschedule requests.
                      </td>
                    </tr>
                  ) : (
                    rescheduleQueue.map((item) => (
                      <tr key={item.id} className="hover:bg-slate-50/60 transition">
                        <td className="py-3 px-4 font-bold text-slate-800">
                          {item.athlete_name}
                          <p className="text-3xs text-slate-400 font-normal">{item.sport}</p>
                        </td>
                        <td className="py-3 px-4 text-slate-700">
                          {item.department}
                          <p className="text-3xs text-slate-400 font-normal">{item.specialist}</p>
                        </td>
                        <td className="py-3 px-4 font-mono text-slate-500 line-through">{item.original_slot}</td>
                        <td className="py-3 px-4 font-mono font-bold text-blue-700">{item.requested_slot}</td>
                        <td className="py-3 px-4 text-slate-600 italic">"{item.reason}"</td>
                        <td className="py-3 px-4">
                          <span className={`px-2 py-0.5 rounded-full text-3xs font-black uppercase ${
                            item.status === 'Approved' ? 'bg-emerald-100 text-emerald-800' :
                            item.status === 'Rejected' ? 'bg-red-100 text-red-800' : 'bg-amber-100 text-amber-800'
                          }`}>
                            {item.status}
                          </span>
                        </td>
                        <td className="py-3 px-4">
                          {item.status === 'Pending' ? (
                            <div className="flex items-center gap-1.5">
                              <button
                                onClick={() => handleApproveReschedule(item.id)}
                                className="px-2.5 py-1 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-3xs font-bold flex items-center gap-1 transition"
                              >
                                <Check className="w-3 h-3" /> Approve
                              </button>
                              <button
                                onClick={() => handleRejectReschedule(item.id)}
                                className="px-2.5 py-1 border border-red-200 text-red-600 hover:bg-red-50 rounded-lg text-3xs font-bold flex items-center gap-1 transition"
                              >
                                <X className="w-3 h-3" /> Reject
                              </button>
                            </div>
                          ) : (
                            <span className="text-3xs text-slate-400 font-bold">Processed</span>
                          )}
                        </td>
                      </tr>
                    ))
                  )}
                </tbody>
              </table>
            </div>
          </div>
        )}
      </div>

      {/* Main Split Content: Active Consultations & Clinical Governance */}
      <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {/* Left Column: Today's Session Queue */}
        <div className="lg:col-span-2 bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
          <div className="p-5 border-b border-slate-100 flex items-center justify-between">
            <div>
              <h2 className="font-extrabold text-sm text-[#0a192f]">Today's Scheduled Consultations</h2>
              <p className="text-3xs text-slate-400">Live feed of patient sessions in progress across clinical bays</p>
            </div>
            <button
              onClick={() => navigate('appointments')}
              className="text-xs font-bold text-[#005af5] hover:underline transition"
            >
              View Full Schedule →
            </button>
          </div>

          <div className="divide-y divide-slate-100">
            {sessionsList.length === 0 ? (
              <div className="p-8 text-center text-slate-400">
                <Calendar className="w-8 h-8 text-slate-300 stroke-[1.5] mx-auto mb-2" />
                <p className="text-xs font-semibold text-slate-600">No consultations scheduled for today</p>
                <p className="text-3xs text-slate-400 mt-0.5">Scheduled sessions will appear here as appointments are booked.</p>
              </div>
            ) : (
              sessionsList.slice(0, 4).map((session) => (
                <div key={session.id} className="p-4 hover:bg-slate-50/70 transition flex items-center justify-between">
                  <div className="flex items-center gap-3">
                    <div className={`w-9 h-9 rounded-xl flex items-center justify-center font-bold text-xs ${
                      session.status === 'in_progress' ? 'bg-emerald-100 text-emerald-700 animate-pulse' : 'bg-slate-100 text-slate-600'
                    }`}>
                      {session.scheduled_time ? session.scheduled_time.split(' ')[0] : '10:00'}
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
              ))
            )}
          </div>
        </div>

        {/* Right Column: Governance Alerts & Active Subscriptions */}
        <div className="space-y-6">
          {/* Active Packages Widget */}
          <div className="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl p-5 space-y-3">
            <div className="flex items-center justify-between border-b border-slate-100 pb-2">
              <h3 className="font-extrabold text-sm text-[#0a192f]">Active Multi-Session Care</h3>
              <button onClick={() => navigate('billing')} className="text-3xs font-bold text-[#005af5] hover:underline">
                View All
              </button>
            </div>

            <div className="space-y-2.5">
              {DEMO_PATIENT_PACKAGES.length === 0 ? (
                <div className="p-6 text-center text-slate-400">
                  <Package className="w-6 h-6 text-slate-300 stroke-[1.5] mx-auto mb-1.5" />
                  <p className="text-xs font-semibold text-slate-600">No active care packages</p>
                  <p className="text-3xs text-slate-400 mt-0.5">Assign packages to athletes from the Billing module.</p>
                </div>
              ) : (
                DEMO_PATIENT_PACKAGES.map(pkg => (
                  <div key={pkg.id} className="p-3 bg-white/70 rounded-xl border border-slate-200/80 text-xs space-y-1 shadow-2xs">
                    <div className="flex justify-between items-center">
                      <span className="font-bold text-slate-900">{pkg.athlete_name}</span>
                      <span className="text-3xs font-extrabold text-blue-600 font-mono">
                        {pkg.sessions_completed}/{pkg.total_sessions} Used
                      </span>
                    </div>
                    <p className="text-3xs text-slate-500">{pkg.package_name}</p>
                  </div>
                ))
              )}
            </div>
          </div>

          {/* Pending Governance Approvals */}
          <div className="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl p-5 space-y-3">
            <div className="flex items-center justify-between border-b border-slate-100 pb-2">
              <h3 className="font-extrabold text-sm text-[#0a192f]">Clinical Governance Alerts</h3>
              <span className="w-2 h-2 rounded-full bg-amber-500" />
            </div>

            {DEMO_LEAVE_REQUESTS.length > 0 || DEMO_TRANSFERS.length > 0 ? (
              <div className="space-y-2 text-xs">
                {DEMO_LEAVE_REQUESTS.map(req => (
                  <div key={req.id} className="p-2.5 bg-amber-50/70 border border-amber-200 rounded-xl flex items-start gap-2">
                    <AlertCircle className="w-4 h-4 text-amber-600 shrink-0 mt-0.5" />
                    <div>
                      <p className="font-bold text-amber-900 text-2xs">Pending Leave Request</p>
                      <p className="text-3xs text-amber-700 mt-0.5">
                        {req.staff_name} applied for {req.leave_type} ({req.start_date}).
                      </p>
                    </div>
                  </div>
                ))}
                {DEMO_TRANSFERS.map(t => (
                  <div key={t.id} className="p-2.5 bg-blue-50/70 border border-blue-200 rounded-xl flex items-start gap-2">
                    <Activity className="w-4 h-4 text-blue-600 shrink-0 mt-0.5" />
                    <div>
                      <p className="font-bold text-blue-900 text-2xs">Patient Transfer Pending</p>
                      <p className="text-3xs text-blue-700 mt-0.5">
                        {t.athlete_name}: {t.from_specialist} → {t.to_specialist}.
                      </p>
                    </div>
                  </div>
                ))}
              </div>
            ) : (
              <div className="p-4 text-center text-slate-400">
                <CheckCircle2 className="w-5 h-5 text-emerald-500 mx-auto mb-1" />
                <p className="text-xs font-semibold text-slate-600">All systems clear</p>
                <p className="text-3xs text-slate-400 mt-0.5">No pending clinical governance alerts or approvals.</p>
              </div>
            )}
          </div>
        </div>
      </div>
    </div>
  );
};
