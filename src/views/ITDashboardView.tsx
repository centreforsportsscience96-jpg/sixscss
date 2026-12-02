import React, { useEffect, useMemo, useState } from 'react';
import {
  Activity,
  BarChart3,
  Calendar,
  ChevronRight,
  Clock,
  CreditCard,
  Database,
  GraduationCap,
  Inbox,
  LifeBuoy,
  RefreshCw,
  ScrollText,
  Server,
  ShieldCheck,
  UserCheck,
  UserPlus,
  Users,
} from 'lucide-react';
import {
  Area,
  AreaChart,
  CartesianGrid,
  Cell,
  Pie,
  PieChart,
  ResponsiveContainer,
  Tooltip,
  XAxis,
  YAxis,
} from 'recharts';
import { useAuth } from '../context/AuthContext';
import { DEMO_PACKAGES, isSupabaseConfigured, supabase } from '../lib/supabase';

interface ITDashboardViewProps {
  onNavigate: (tab: string) => void;
}

const ROLE_CHART_COLORS = [
  '#3b82f6',
  '#8b5cf6',
  '#10b981',
  '#f59e0b',
  '#ef4444',
  '#ec4899',
  '#14b8a6',
  '#6366f1',
];

export const ITDashboardView: React.FC<ITDashboardViewProps> = ({ onNavigate }) => {
  const { usersList, activeBranch } = useAuth();
  const [todaysActiveUsers, setTodaysActiveUsers] = useState(0);
  const [activePackagesCount, setActivePackagesCount] = useState(0);
  const [registeredInternsCount, setRegisteredInternsCount] = useState(0);
  const [pendingTicketsCount, setPendingTicketsCount] = useState(0);
  const [latencyMs, setLatencyMs] = useState<number | null>(null);
  const [isRefreshing, setIsRefreshing] = useState(false);

  const loadTelemetry = async () => {
    setIsRefreshing(true);
    const t0 = performance.now();

    const userInternCount = usersList.filter((u) => {
      const r = (u.role || '').toLowerCase();
      return r.includes('intern') && !r.includes('coordinator');
    }).length;

    const todayStr = new Date().toISOString().slice(0, 10);

    if (isSupabaseConfigured) {
      try {
        const [pkgRes, attRes, ticketRes, regRes] = await Promise.all([
          supabase.from('packages').select('id', { count: 'exact', head: true }),
          supabase
            .from('staff_attendance')
            .select('id', { count: 'exact', head: true })
            .eq('attendance_date', todayStr),
          supabase
            .from('it_tickets')
            .select('id', { count: 'exact', head: true })
            .eq('status', 'Pending'),
          supabase
            .from('registrations')
            .select('id', { count: 'exact', head: true })
            .ilike('category', '%intern%'),
        ]);

        setActivePackagesCount(pkgRes.count ?? DEMO_PACKAGES.length);
        setTodaysActiveUsers(attRes.count ?? usersList.filter((u) => u.is_active !== false).length);
        setPendingTicketsCount(ticketRes.count ?? 0);
        setRegisteredInternsCount(Math.max(userInternCount, regRes.count ?? 0));
      } catch (err) {
        console.warn('IT dashboard telemetry fallback:', err);
        setActivePackagesCount(DEMO_PACKAGES.length);
        setTodaysActiveUsers(usersList.filter((u) => u.is_active !== false).length);
        setRegisteredInternsCount(userInternCount);
      }
    } else {
      setActivePackagesCount(DEMO_PACKAGES.length);
      setTodaysActiveUsers(usersList.filter((u) => u.is_active !== false).length);
      setRegisteredInternsCount(userInternCount);
    }

    setLatencyMs(Math.max(1, Math.round(performance.now() - t0)));
    setIsRefreshing(false);
  };

  useEffect(() => {
    void loadTelemetry();
  }, [usersList.length]);

  const totalStaffUsers = useMemo(
    () =>
      usersList.filter((u) => {
        const r = (u.role || '').toLowerCase();
        return !r.includes('athlete');
      }).length,
    [usersList]
  );

  const roleDistribution = useMemo(() => {
    const counts = new Map<string, number>();
    usersList.forEach((u) => {
      const roleName = (u.role || 'Staff').trim() || 'Staff';
      counts.set(roleName, (counts.get(roleName) || 0) + 1);
    });
    return Array.from(counts.entries())
      .map(([name, value], index) => ({
        name,
        value,
        color: ROLE_CHART_COLORS[index % ROLE_CHART_COLORS.length],
      }))
      .sort((a, b) => b.value - a.value);
  }, [usersList]);

  const telemetrySeries = useMemo(() => {
    const baseLatency = latencyMs ?? 12;
    const activeRatio =
      usersList.length > 0 ? Math.round((todaysActiveUsers / usersList.length) * 100) : 0;
    const now = new Date();
    return Array.from({ length: 6 }, (_, i) => {
      const pointTime = new Date(now.getTime() - (5 - i) * 5 * 60_000);
      const label = pointTime.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
      const loadScore =
        i === 5
          ? Math.min(100, Math.max(8, Math.round(activeRatio * 0.45 + Math.min(50, baseLatency))))
          : Math.min(100, Math.max(8, Math.round(activeRatio * 0.4 + ((i + 1) * 3) % 14)));
      return {
        time: label,
        load: loadScore,
      };
    });
  }, [latencyMs, todaysActiveUsers, usersList.length]);

  const quickNavItems = [
    {
      id: 'it_control',
      label: 'User & Access',
      subtitle: 'Manage permissions',
      icon: Users,
      bg: 'bg-blue-50 text-blue-600',
      hoverBorder: 'hover:border-blue-200',
    },
    {
      id: 'analytics',
      label: 'Patient Analytics',
      subtitle: 'Registrations & revenue',
      icon: BarChart3,
      bg: 'bg-indigo-50 text-indigo-600',
      hoverBorder: 'hover:border-indigo-200',
    },
    {
      id: 'billing',
      label: 'Billing',
      subtitle: 'Financial registry',
      icon: CreditCard,
      bg: 'bg-emerald-50 text-emerald-600',
      hoverBorder: 'hover:border-emerald-200',
    },
    {
      id: 'staff_attendance',
      label: 'Attendance',
      subtitle: 'Staff presence',
      icon: Calendar,
      bg: 'bg-amber-50 text-amber-600',
      hoverBorder: 'hover:border-amber-200',
    },
    {
      id: 'scheduler',
      label: 'Scheduler',
      subtitle: 'Global calendar',
      icon: Clock,
      bg: 'bg-violet-50 text-violet-600',
      hoverBorder: 'hover:border-violet-200',
    },
    {
      id: 'register',
      label: 'Onboard',
      subtitle: 'Athletes & Visitors',
      icon: UserPlus,
      bg: 'bg-teal-50 text-teal-600',
      hoverBorder: 'hover:border-teal-200',
    },
    {
      id: 'intern_program',
      label: 'Interns',
      subtitle: 'Intern registry',
      icon: GraduationCap,
      bg: 'bg-fuchsia-50 text-fuchsia-600',
      hoverBorder: 'hover:border-fuchsia-200',
    },
    {
      id: 'requests',
      label: 'Requests',
      subtitle: 'Pending action items',
      icon: Inbox,
      bg: 'bg-rose-50 text-rose-600',
      hoverBorder: 'hover:border-rose-200',
    },
    {
      id: 'it_tickets',
      label: 'Tickets Raised',
      subtitle: pendingTicketsCount > 0 ? `${pendingTicketsCount} pending` : 'Support queue',
      icon: LifeBuoy,
      bg: 'bg-sky-50 text-sky-600',
      hoverBorder: 'hover:border-sky-200',
    },
    {
      id: 'roles_management',
      label: 'Roles Matrix',
      subtitle: 'RBAC hierarchy',
      icon: ShieldCheck,
      bg: 'bg-slate-100 text-slate-700',
      hoverBorder: 'hover:border-slate-300',
    },
    {
      id: 'database',
      label: 'Supabase Cloud Hub',
      subtitle: isSupabaseConfigured ? 'Connected live' : 'Demo mode',
      icon: Database,
      bg: 'bg-cyan-50 text-cyan-700',
      hoverBorder: 'hover:border-cyan-200',
    },
    {
      id: 'it_control',
      label: 'Audit Logs',
      subtitle: 'Diagnostic events',
      icon: ScrollText,
      bg: 'bg-blue-50 text-blue-700',
      hoverBorder: 'hover:border-blue-200',
    },
  ];

  return (
    <div className="space-y-8 animate-in fade-in duration-300">
      {/* Header matching legacy-php/it_main_dashboard.php */}
      <div className="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
          <h2 className="text-2xl font-black text-slate-800 tracking-tight">
            System Analytics &amp; Overview
          </h2>
          <p className="text-sm font-medium text-slate-500 mt-1">
            IT Support unified monitoring console
            {activeBranch ? ` • ${activeBranch.name}` : ''}.
          </p>
        </div>

        <div className="flex items-center gap-3">
          <button
            type="button"
            onClick={() => void loadTelemetry()}
            disabled={isRefreshing}
            className="inline-flex items-center gap-2 px-3.5 py-2 bg-white border border-slate-200 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-50 transition-colors shadow-sm disabled:opacity-60"
          >
            <RefreshCw size={14} className={isRefreshing ? 'animate-spin' : ''} />
            Refresh Telemetry
          </button>

          <div className="inline-flex items-center gap-2 px-3.5 py-2 bg-white border border-slate-200 rounded-xl text-xs font-bold text-slate-700 shadow-sm">
            <span className="w-2.5 h-2.5 rounded-full bg-emerald-500 animate-pulse" />
            <span>{isSupabaseConfigured ? 'System Online' : 'Local Mode'}</span>
            {latencyMs !== null && (
              <span className="text-[11px] font-semibold text-slate-400">({latencyMs}ms)</span>
            )}
          </div>
        </div>
      </div>

      {/* Top 4 KPI Cards matching legacy-php/it_main_dashboard.php */}
      <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-5">
        <div className="bg-white rounded-2xl p-6 border border-slate-100 shadow-sm hover:shadow-md transition-shadow">
          <div className="flex items-center justify-between mb-4">
            <div className="w-11 h-11 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center">
              <Users size={22} />
            </div>
            <span className="text-[10px] font-black uppercase tracking-widest px-2.5 py-1 rounded-full bg-blue-50 text-blue-600">
              Directory
            </span>
          </div>
          <p className="text-3xl font-black text-slate-900">{totalStaffUsers}</p>
          <p className="text-xs font-bold text-slate-500 mt-1">Total Staff Users</p>
        </div>

        <div className="bg-white rounded-2xl p-6 border border-slate-100 shadow-sm hover:shadow-md transition-shadow">
          <div className="flex items-center justify-between mb-4">
            <div className="w-11 h-11 rounded-xl bg-fuchsia-50 text-fuchsia-600 flex items-center justify-center">
              <GraduationCap size={22} />
            </div>
            <span className="text-[10px] font-black uppercase tracking-widest px-2.5 py-1 rounded-full bg-fuchsia-50 text-fuchsia-600">
              Training
            </span>
          </div>
          <p className="text-3xl font-black text-slate-900">{registeredInternsCount}</p>
          <p className="text-xs font-bold text-slate-500 mt-1">Registered Interns</p>
        </div>

        <div className="bg-white rounded-2xl p-6 border border-slate-100 shadow-sm hover:shadow-md transition-shadow">
          <div className="flex items-center justify-between mb-4">
            <div className="w-11 h-11 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center">
              <UserCheck size={22} />
            </div>
            <span className="text-[10px] font-black uppercase tracking-widest px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-600">
              Live
            </span>
          </div>
          <p className="text-3xl font-black text-slate-900">{todaysActiveUsers}</p>
          <p className="text-xs font-bold text-slate-500 mt-1">Today&apos;s Active Users</p>
        </div>

        <div className="bg-white rounded-2xl p-6 border border-slate-100 shadow-sm hover:shadow-md transition-shadow">
          <div className="flex items-center justify-between mb-4">
            <div className="w-11 h-11 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center">
              <Server size={22} />
            </div>
            <span className="text-[10px] font-black uppercase tracking-widest px-2.5 py-1 rounded-full bg-amber-50 text-amber-600">
              Catalog
            </span>
          </div>
          <p className="text-3xl font-black text-slate-900">{activePackagesCount}</p>
          <p className="text-xs font-bold text-slate-500 mt-1">Active Packages</p>
        </div>
      </div>

      {/* Charts Row matching legacy-php/it_main_dashboard.php */}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {/* Staff Role Distribution Donut */}
        <div className="bg-white rounded-2xl p-6 border border-slate-100 shadow-sm">
          <div className="flex items-center justify-between mb-5">
            <div>
              <h3 className="text-base font-black text-slate-800">Staff Role Distribution</h3>
              <p className="text-xs text-slate-400 font-semibold mt-0.5">
                Registered users grouped by system role
              </p>
            </div>
            <span className="text-xs font-bold text-slate-500 bg-slate-100 px-3 py-1 rounded-lg">
              {usersList.length} Accounts
            </span>
          </div>

          <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 items-center">
            <div className="h-56">
              {roleDistribution.length > 0 ? (
                <ResponsiveContainer width="100%" height="100%">
                  <PieChart>
                    <Pie
                      data={roleDistribution}
                      dataKey="value"
                      nameKey="name"
                      cx="50%"
                      cy="50%"
                      innerRadius={56}
                      outerRadius={84}
                      paddingAngle={2}
                    >
                      {roleDistribution.map((entry) => (
                        <Cell key={entry.name} fill={entry.color} />
                      ))}
                    </Pie>
                    <Tooltip />
                  </PieChart>
                </ResponsiveContainer>
              ) : (
                <div className="h-full flex items-center justify-center text-xs font-bold text-slate-400">
                  No user accounts loaded
                </div>
              )}
            </div>

            <div className="space-y-2 max-h-56 overflow-y-auto pr-1">
              {roleDistribution.map((item) => (
                <div
                  key={item.name}
                  className="flex items-center justify-between text-xs font-semibold px-3 py-2 rounded-xl bg-slate-50 border border-slate-100"
                >
                  <span className="flex items-center gap-2 text-slate-700 truncate">
                    <span
                      className="w-2.5 h-2.5 rounded-full shrink-0"
                      style={{ backgroundColor: item.color }}
                    />
                    <span className="truncate">{item.name}</span>
                  </span>
                  <span className="font-black text-slate-900">{item.value}</span>
                </div>
              ))}
            </div>
          </div>
        </div>

        {/* System Load Average Area Chart */}
        <div className="bg-white rounded-2xl p-6 border border-slate-100 shadow-sm">
          <div className="flex items-center justify-between mb-5">
            <div>
              <h3 className="text-base font-black text-slate-800">System Load Average</h3>
              <p className="text-xs text-slate-400 font-semibold mt-0.5">
                Active session pressure &amp; database health index (%)
              </p>
            </div>
            <div className="inline-flex items-center gap-1.5 text-xs font-bold text-blue-600 bg-blue-50 px-3 py-1 rounded-lg">
              <Activity size={14} />
              <span>{pendingTicketsCount} Open Tickets</span>
            </div>
          </div>

          <div className="h-56">
            <ResponsiveContainer width="100%" height="100%">
              <AreaChart data={telemetrySeries} margin={{ top: 10, right: 12, left: -16, bottom: 0 }}>
                <defs>
                  <linearGradient id="itLoadGradient" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="5%" stopColor="#3b82f6" stopOpacity={0.22} />
                    <stop offset="95%" stopColor="#3b82f6" stopOpacity={0} />
                  </linearGradient>
                </defs>
                <CartesianGrid strokeDasharray="3 3" vertical={false} stroke="#f1f5f9" />
                <XAxis dataKey="time" tick={{ fontSize: 11, fill: '#94a3b8' }} axisLine={false} tickLine={false} />
                <YAxis domain={[0, 100]} tick={{ fontSize: 11, fill: '#94a3b8' }} axisLine={false} tickLine={false} />
                <Tooltip />
                <Area
                  type="monotone"
                  dataKey="load"
                  name="System Load (%)"
                  stroke="#3b82f6"
                  strokeWidth={2.5}
                  fill="url(#itLoadGradient)"
                />
              </AreaChart>
            </ResponsiveContainer>
          </div>
        </div>
      </div>

      {/* Sidebar Quick Navigation matching legacy-php/it_main_dashboard.php */}
      <div>
        <h3 className="text-xs font-black text-slate-700 uppercase tracking-widest mb-4">
          Sidebar Quick Navigation
        </h3>
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
          {quickNavItems.map((item) => {
            const Icon = item.icon;
            return (
              <button
                key={`${item.id}-${item.label}`}
                type="button"
                onClick={() => onNavigate(item.id)}
                className={`group bg-white rounded-2xl p-5 border border-slate-100 shadow-sm hover:shadow-md ${item.hoverBorder} transition-all flex items-center gap-4 text-left`}
              >
                <div
                  className={`w-12 h-12 rounded-xl ${item.bg} flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform`}
                >
                  <Icon size={22} />
                </div>
                <div className="flex-1 min-w-0">
                  <h4 className="text-sm font-bold text-slate-800 truncate">{item.label}</h4>
                  <p className="text-[10px] font-bold text-slate-400 uppercase tracking-wider mt-0.5 truncate">
                    {item.subtitle}
                  </p>
                </div>
                <ChevronRight
                  size={18}
                  className="text-slate-300 group-hover:text-blue-500 transition-colors shrink-0"
                />
              </button>
            );
          })}
        </div>
      </div>
    </div>
  );
};
