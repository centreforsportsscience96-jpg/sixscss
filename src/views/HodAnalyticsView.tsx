import React, { useEffect, useMemo, useState } from 'react';
import {
  BarChart3,
  Calendar,
  CheckCircle2,
  DollarSign,
  Filter,
  TrendingUp,
  UserCheck,
  Users
} from 'lucide-react';
import {
  Bar,
  BarChart,
  CartesianGrid,
  Cell,
  Legend,
  Line,
  LineChart,
  Pie,
  PieChart,
  ResponsiveContainer,
  Tooltip,
  XAxis,
  YAxis
} from 'recharts';
import { Department, ExtendedRegistration, SessionAllocation, SpecialistStaff } from '../types';
import {
  DEMO_DEPARTMENTS,
  DEMO_STAFF,
  isSupabaseConfigured,
  supabase
} from '../lib/supabase';

type DatePreset = '7d' | '30d' | 'this_month' | 'custom';

interface AnalyticsSessionRow extends SessionAllocation {
  dyes_flag?: boolean;
  fees_amount?: number;
}

interface InvoiceRow {
  id: number;
  registration_id?: number | null;
  department_id?: number | null;
  staff_id?: number | null;
  total_amount: number;
  paid_amount?: number;
  final_amount?: number;
  payment_status?: string;
  invoice_date?: string;
  created_at?: string;
}

const PIE_COLORS = ['#005af5', '#10b981', '#f59e0b', '#6366f1', '#ec4899', '#14b8a6'];

const DEMO_HOD_SESSIONS: AnalyticsSessionRow[] = [
  {
    id: 901,
    registration_id: 1,
    athlete_name: 'Arjun Nair',
    athlete_uid: 'CSS-ATH-2041',
    sport_type: 'Athletics (400m)',
    staff_id: 2,
    specialist_name: 'Dr. Kavita Iyer',
    department_id: 1,
    department_name: 'Physiotherapy',
    scheduled_date: '2026-11-10',
    scheduled_time: '09:30 AM',
    session_type: 'Manual Therapy',
    appointment_type: 'In-Person',
    status: 'completed',
    dyes_flag: true,
    fees_amount: 1500
  },
  {
    id: 902,
    registration_id: 2,
    athlete_name: 'Meera Krishnan',
    athlete_uid: 'CSS-ATH-2042',
    sport_type: 'Badminton',
    staff_id: 3,
    specialist_name: 'Coach Vikram Rao',
    department_id: 2,
    department_name: 'Strength & Conditioning',
    scheduled_date: '2026-11-11',
    scheduled_time: '10:00 AM',
    session_type: 'VBT Power Block',
    appointment_type: 'In-Person',
    status: 'completed',
    dyes_flag: false,
    fees_amount: 2200
  },
  {
    id: 903,
    registration_id: 3,
    athlete_name: 'Rohan Sharma',
    athlete_uid: 'CSS-ATH-2043',
    sport_type: 'Swimming',
    staff_id: 2,
    specialist_name: 'Dr. Kavita Iyer',
    department_id: 1,
    department_name: 'Physiotherapy',
    scheduled_date: '2026-11-12',
    scheduled_time: '11:00 AM',
    session_type: 'Shoulder Screening',
    appointment_type: 'In-Person',
    status: 'scheduled',
    dyes_flag: false,
    fees_amount: 1800
  },
  {
    id: 904,
    registration_id: 4,
    athlete_name: 'Diya Patel',
    athlete_uid: 'CSS-ATH-2044',
    sport_type: 'Tennis',
    staff_id: 4,
    specialist_name: 'Dr. Sneha Kulkarni',
    department_id: 3,
    department_name: 'Biomechanics',
    scheduled_date: '2026-11-09',
    scheduled_time: '02:00 PM',
    session_type: '3D Running Gait',
    appointment_type: 'In-Person',
    status: 'completed',
    dyes_flag: true,
    fees_amount: 3500
  },
  {
    id: 905,
    registration_id: 5,
    athlete_name: 'Kabir Verma',
    athlete_uid: 'CSS-ATH-2045',
    sport_type: 'Football',
    staff_id: 5,
    specialist_name: 'Ananya Deshmukh',
    department_id: 4,
    department_name: 'Psychology',
    scheduled_date: '2026-11-11',
    scheduled_time: '03:00 PM',
    session_type: 'Competition Anxiety',
    appointment_type: 'Online',
    status: 'completed',
    dyes_flag: false,
    fees_amount: 1600
  },
  {
    id: 906,
    registration_id: 6,
    athlete_name: 'Sanya Mirza-Rao',
    athlete_uid: 'CSS-ATH-2046',
    sport_type: 'Track & Field',
    staff_id: 6,
    specialist_name: 'Neha Bhatia',
    department_id: 5,
    department_name: 'Nutrition',
    scheduled_date: '2026-11-12',
    scheduled_time: '04:00 PM',
    session_type: '24h Recall & RED-S Screen',
    appointment_type: 'In-Person',
    status: 'completed',
    dyes_flag: false,
    fees_amount: 1400
  }
];

function computePresetDates(preset: DatePreset): { from: string; to: string } {
  const ref = new Date('2026-11-12T00:00:00');
  const toStr = ref.toISOString().slice(0, 10);
  if (preset === '7d') {
    const start = new Date(ref);
    start.setDate(start.getDate() - 6);
    return { from: start.toISOString().slice(0, 10), to: toStr };
  }
  if (preset === '30d') {
    const start = new Date(ref);
    start.setDate(start.getDate() - 29);
    return { from: start.toISOString().slice(0, 10), to: toStr };
  }
  if (preset === 'this_month') {
    return { from: `${toStr.slice(0, 7)}-01`, to: toStr };
  }
  return { from: '2026-10-15', to: toStr };
}

function isDyesRegistration(r: ExtendedRegistration): boolean {
  return r.billing_category === 'DYES' || r.category === 'DYES';
}

export const HodAnalyticsView: React.FC = () => {
  const [departments, setDepartments] = useState<Department[]>(DEMO_DEPARTMENTS);
  const [staffList, setStaffList] = useState<SpecialistStaff[]>(DEMO_STAFF);
  const [sessions, setSessions] = useState<AnalyticsSessionRow[]>([]);
  const [registrations, setRegistrations] = useState<ExtendedRegistration[]>([]);
  const [invoices, setInvoices] = useState<InvoiceRow[]>([]);
  const [loading, setLoading] = useState(true);

  const [selectedDeptId, setSelectedDeptId] = useState<string>('all');
  const [selectedSpecialistId, setSelectedSpecialistId] = useState<string>('all');
  const [datePreset, setDatePreset] = useState<DatePreset>('30d');
  const initialDates = computePresetDates('30d');
  const [fromDate, setFromDate] = useState(initialDates.from);
  const [toDate, setToDate] = useState(initialDates.to);

  useEffect(() => {
    const loadAnalyticsData = async () => {
      setLoading(true);
      try {
        if (isSupabaseConfigured) {
          const [deptRes, staffRes, sessRes, regRes, invRes] = await Promise.all([
            supabase.from('departments').select('*'),
            supabase.from('staff').select('*'),
            supabase.from('session_allocations').select('*'),
            supabase.from('registrations').select('*'),
            supabase.from('invoices').select('*')
          ]);

          if (deptRes.data && deptRes.data.length > 0) setDepartments(deptRes.data as Department[]);
          if (staffRes.data && staffRes.data.length > 0) setStaffList(staffRes.data as SpecialistStaff[]);
          setSessions(
            sessRes.data && sessRes.data.length > 0
              ? (sessRes.data as AnalyticsSessionRow[])
              : DEMO_HOD_SESSIONS
          );
          if (regRes.data && regRes.data.length > 0) {
            setRegistrations(regRes.data as ExtendedRegistration[]);
          }
          if (invRes.data && invRes.data.length > 0) {
            setInvoices(invRes.data as InvoiceRow[]);
          }
        } else {
          setSessions(DEMO_HOD_SESSIONS);
        }
      } catch (err) {
        console.warn('HOD Analytics load fallback:', err);
        setSessions(DEMO_HOD_SESSIONS);
      } finally {
        setLoading(false);
      }
    };

    loadAnalyticsData();
  }, []);

  const handlePresetChange = (preset: DatePreset) => {
    setDatePreset(preset);
    if (preset !== 'custom') {
      const range = computePresetDates(preset);
      setFromDate(range.from);
      setToDate(range.to);
    }
  };

  const filteredSessions = useMemo(() => {
    return sessions.filter((s) => {
      const dateStr = (s.scheduled_date || '').slice(0, 10);
      if (fromDate && dateStr && dateStr < fromDate) return false;
      if (toDate && dateStr && dateStr > toDate) return false;
      if (selectedDeptId !== 'all' && String(s.department_id) !== selectedDeptId) return false;
      if (selectedSpecialistId !== 'all' && String(s.staff_id) !== selectedSpecialistId) return false;
      return true;
    });
  }, [sessions, fromDate, toDate, selectedDeptId, selectedSpecialistId]);

  const filteredRegistrations = useMemo(() => {
    return registrations.filter((r) => {
      const dateStr = (r.appointment_date || r.created_at || '').slice(0, 10);
      if (fromDate && dateStr && dateStr < fromDate) return false;
      if (toDate && dateStr && dateStr > toDate) return false;
      if (selectedDeptId !== 'all' && String(r.allotted_department_id || '') !== selectedDeptId) {
        return false;
      }
      if (selectedSpecialistId !== 'all' && String(r.allotted_staff_id || '') !== selectedSpecialistId) {
        return false;
      }
      return true;
    });
  }, [registrations, fromDate, toDate, selectedDeptId, selectedSpecialistId]);

  const filteredInvoices = useMemo(() => {
    return invoices.filter((inv) => {
      const dateStr = (inv.invoice_date || inv.created_at || '').slice(0, 10);
      if (fromDate && dateStr && dateStr < fromDate) return false;
      if (toDate && dateStr && dateStr > toDate) return false;
      if (selectedDeptId !== 'all' && String(inv.department_id || '') !== selectedDeptId) return false;
      if (selectedSpecialistId !== 'all' && String(inv.staff_id || '') !== selectedSpecialistId) return false;
      return true;
    });
  }, [invoices, fromDate, toDate, selectedDeptId, selectedSpecialistId]);

  // 5 KPI Cards matching legacy hod_analytics.php
  const kpis = useMemo(() => {
    const totalAppointments = filteredSessions.length + filteredRegistrations.length;
    const completed =
      filteredSessions.filter((s) => s.status === 'completed').length +
      filteredRegistrations.filter((r) => (r.appointment_status || '').toLowerCase() === 'completed').length;

    const dyesPatients =
      filteredSessions.filter((s) => Boolean(s.dyes_flag)).length +
      filteredRegistrations.filter((r) => isDyesRegistration(r)).length;

    const paidFromSessions = filteredSessions.filter((s) => !s.dyes_flag && (s.fees_amount || 0) > 0).length;
    const paidFromRegs = filteredRegistrations.filter(
      (r) => !isDyesRegistration(r) && Number(r.amount_paid || 0) > 0
    ).length;
    const paidPatients = Math.max(paidFromSessions + paidFromRegs, filteredInvoices.length);

    const invoiceRevenue = filteredInvoices.reduce(
      (sum, inv) => sum + Number(inv.paid_amount ?? inv.final_amount ?? inv.total_amount ?? 0),
      0
    );
    const sessionRevenue = filteredSessions.reduce(
      (sum, s) => sum + (!s.dyes_flag ? Number(s.fees_amount || 0) : 0),
      0
    );
    const regRevenue = filteredRegistrations.reduce(
      (sum, r) => sum + (!isDyesRegistration(r) ? Number(r.amount_paid || 0) : 0),
      0
    );
    const totalRevenue = invoiceRevenue > 0 ? invoiceRevenue : sessionRevenue + regRevenue;

    const completionRate = totalAppointments > 0 ? Math.round((completed / totalAppointments) * 100) : 0;

    return {
      totalRevenue,
      totalAppointments,
      completed,
      dyesPatients,
      paidPatients,
      completionRate
    };
  }, [filteredSessions, filteredRegistrations, filteredInvoices]);

  // Trend chart data (grouped by date)
  const trendData = useMemo(() => {
    const byDate = new Map<string, { date: string; appointments: number; revenue: number }>();
    filteredSessions.forEach((s) => {
      const date = (s.scheduled_date || '2026-11-12').slice(0, 10);
      const entry = byDate.get(date) || { date, appointments: 0, revenue: 0 };
      entry.appointments += 1;
      entry.revenue += !s.dyes_flag ? Number(s.fees_amount || 0) : 0;
      byDate.set(date, entry);
    });
    filteredRegistrations.forEach((r) => {
      const date = (r.appointment_date || r.created_at || '2026-11-12').slice(0, 10);
      const entry = byDate.get(date) || { date, appointments: 0, revenue: 0 };
      entry.appointments += 1;
      entry.revenue += !isDyesRegistration(r) ? Number(r.amount_paid || 0) : 0;
      byDate.set(date, entry);
    });
    return Array.from(byDate.values()).sort((a, b) => a.date.localeCompare(b.date));
  }, [filteredSessions, filteredRegistrations]);

  // Specialist Leaderboard & Revenue / Contribution charts
  const specialistMetrics = useMemo(() => {
    const map = new Map<
      string,
      {
        name: string;
        department: string;
        appointments: number;
        completed: number;
        dyes: number;
        paid: number;
        revenue: number;
      }
    >();

    filteredSessions.forEach((s) => {
      const name = s.specialist_name || `Specialist #${s.staff_id}`;
      const existing = map.get(name) || {
        name,
        department: s.department_name || 'Department',
        appointments: 0,
        completed: 0,
        dyes: 0,
        paid: 0,
        revenue: 0
      };
      existing.appointments += 1;
      if (s.status === 'completed') existing.completed += 1;
      if (s.dyes_flag) existing.dyes += 1;
      else {
        existing.paid += 1;
        existing.revenue += Number(s.fees_amount || 0);
      }
      map.set(name, existing);
    });

    filteredRegistrations.forEach((r) => {
      const staffObj = staffList.find((st) => st.id === r.allotted_staff_id);
      const name = staffObj?.full_name || r.assigned_specialist || 'Unassigned Specialist';
      const existing = map.get(name) || {
        name,
        department: r.allotted_department_name || 'Department',
        appointments: 0,
        completed: 0,
        dyes: 0,
        paid: 0,
        revenue: 0
      };
      existing.appointments += 1;
      if ((r.appointment_status || '').toLowerCase() === 'completed') existing.completed += 1;
      if (isDyesRegistration(r)) existing.dyes += 1;
      else {
        existing.paid += 1;
        existing.revenue += Number(r.amount_paid || 0);
      }
      map.set(name, existing);
    });

    return Array.from(map.values())
      .map((item) => ({
        ...item,
        completionRate: item.appointments > 0 ? Math.round((item.completed / item.appointments) * 100) : 0
      }))
      .sort((a, b) => b.revenue - a.revenue || b.appointments - a.appointments);
  }, [filteredSessions, filteredRegistrations, staffList]);

  const formatINR = (amt: number) =>
    new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 0 }).format(amt);

  return (
    <div className="space-y-6">
      {/* Header & Filter Bar */}
      <div className="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm space-y-4">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <div className="flex items-center gap-2">
              <span className="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">
                HOD Analytics
              </span>
              <span className="text-xs text-slate-500 font-medium">
                Department Revenue, Case Load & Specialist Performance
              </span>
            </div>
            <h1 className="text-xl font-black text-slate-900 mt-1">
              Department & Specialist Analytics
            </h1>
          </div>

          <div className="flex flex-wrap items-center gap-2">
            {(['7d', '30d', 'this_month', 'custom'] as DatePreset[]).map((preset) => (
              <button
                key={preset}
                type="button"
                onClick={() => handlePresetChange(preset)}
                className={`px-3 py-1.5 rounded-xl text-xs font-bold border transition ${
                  datePreset === preset
                    ? 'bg-slate-900 text-white border-slate-900'
                    : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-slate-100'
                }`}
              >
                {preset === '7d'
                  ? 'Last 7 Days'
                  : preset === '30d'
                  ? 'Last 30 Days'
                  : preset === 'this_month'
                  ? 'This Month'
                  : 'Custom'}
              </button>
            ))}
          </div>
        </div>

        <div className="grid grid-cols-1 md:grid-cols-4 gap-3 pt-2 border-t border-slate-100">
          <div>
            <label className="flex items-center gap-1 text-[11px] font-bold text-slate-500 mb-1">
              <Filter className="w-3 h-3" /> Department
            </label>
            <select
              value={selectedDeptId}
              onChange={(e) => setSelectedDeptId(e.target.value)}
              className="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 text-xs font-bold text-slate-800 outline-none"
            >
              <option value="all">All Departments</option>
              {departments.map((d) => (
                <option key={d.id} value={String(d.id)}>
                  {d.name}
                </option>
              ))}
            </select>
          </div>

          <div>
            <label className="flex items-center gap-1 text-[11px] font-bold text-slate-500 mb-1">
              <Users className="w-3 h-3" /> Specialist
            </label>
            <select
              value={selectedSpecialistId}
              onChange={(e) => setSelectedSpecialistId(e.target.value)}
              className="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 text-xs font-bold text-slate-800 outline-none"
            >
              <option value="all">All Specialists</option>
              {staffList.map((s) => (
                <option key={s.id} value={String(s.id)}>
                  {s.full_name}
                </option>
              ))}
            </select>
          </div>

          <div>
            <label className="flex items-center gap-1 text-[11px] font-bold text-slate-500 mb-1">
              <Calendar className="w-3 h-3" /> From Date
            </label>
            <input
              type="date"
              value={fromDate}
              onChange={(e) => {
                setDatePreset('custom');
                setFromDate(e.target.value);
              }}
              className="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 text-xs font-bold text-slate-800 outline-none"
            />
          </div>

          <div>
            <label className="flex items-center gap-1 text-[11px] font-bold text-slate-500 mb-1">
              <Calendar className="w-3 h-3" /> To Date
            </label>
            <input
              type="date"
              value={toDate}
              onChange={(e) => {
                setDatePreset('custom');
                setToDate(e.target.value);
              }}
              className="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 text-xs font-bold text-slate-800 outline-none"
            />
          </div>
        </div>
      </div>

      {/* 5 KPI Cards */}
      <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
        <div className="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
          <div className="flex items-center justify-between text-xs font-bold text-slate-500">
            <span>Total Revenue</span>
            <DollarSign className="w-4 h-4 text-emerald-600" />
          </div>
          <p className="text-2xl font-black text-slate-900 mt-2">{formatINR(kpis.totalRevenue)}</p>
          <p className="text-[11px] text-emerald-700 font-semibold mt-1">
            Paid consultations & packages
          </p>
        </div>

        <div className="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
          <div className="flex items-center justify-between text-xs font-bold text-slate-500">
            <span>Total Appointments</span>
            <Calendar className="w-4 h-4 text-blue-600" />
          </div>
          <p className="text-2xl font-black text-slate-900 mt-2">{kpis.totalAppointments}</p>
          <p className="text-[11px] text-slate-500 font-semibold mt-1">
            Filtered period workload
          </p>
        </div>

        <div className="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
          <div className="flex items-center justify-between text-xs font-bold text-slate-500">
            <span>Completed</span>
            <CheckCircle2 className="w-4 h-4 text-indigo-600" />
          </div>
          <p className="text-2xl font-black text-slate-900 mt-2">{kpis.completed}</p>
          <p className="text-[11px] text-indigo-700 font-semibold mt-1">
            {kpis.completionRate}% completion rate
          </p>
        </div>

        <div className="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
          <div className="flex items-center justify-between text-xs font-bold text-slate-500">
            <span>DYES Patients</span>
            <UserCheck className="w-4 h-4 text-amber-600" />
          </div>
          <p className="text-2xl font-black text-slate-900 mt-2">{kpis.dyesPatients}</p>
          <p className="text-[11px] text-amber-700 font-semibold mt-1">
            Govt / scheme sponsored
          </p>
        </div>

        <div className="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
          <div className="flex items-center justify-between text-xs font-bold text-slate-500">
            <span>Paid Patients</span>
            <TrendingUp className="w-4 h-4 text-sky-600" />
          </div>
          <p className="text-2xl font-black text-slate-900 mt-2">{kpis.paidPatients}</p>
          <p className="text-[11px] text-sky-700 font-semibold mt-1">
            Private / academy billing
          </p>
        </div>
      </div>

      {/* Charts Grid */}
      {loading ? (
        <div className="bg-white rounded-2xl border border-slate-200 p-10 text-center text-sm font-semibold text-slate-500">
          Loading HOD department analytics...
        </div>
      ) : (
        <div className="grid grid-cols-1 lg:grid-cols-3 gap-5">
          {/* Dual-axis Revenue vs Appointments Trend */}
          <div className="lg:col-span-2 bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
            <div className="flex items-center justify-between mb-4">
              <div>
                <h2 className="text-sm font-black text-slate-900 flex items-center gap-2">
                  <TrendingUp className="w-4 h-4 text-blue-600" />
                  Revenue vs Appointments Trend
                </h2>
                <p className="text-xs text-slate-500">Daily volume alongside earned revenue</p>
              </div>
            </div>
            <div className="h-72 w-full">
              {trendData.length === 0 ? (
                <div className="h-full flex items-center justify-center text-xs text-slate-400">
                  No appointments recorded in this date window.
                </div>
              ) : (
                <ResponsiveContainer width="100%" height="100%">
                  <LineChart data={trendData} margin={{ top: 10, right: 20, left: 0, bottom: 5 }}>
                    <CartesianGrid strokeDasharray="3 3" stroke="#e2e8f0" />
                    <XAxis dataKey="date" tick={{ fontSize: 11 }} />
                    <YAxis yAxisId="left" tick={{ fontSize: 11 }} />
                    <YAxis yAxisId="right" orientation="right" tick={{ fontSize: 11 }} />
                    <Tooltip />
                    <Legend wrapperStyle={{ fontSize: '12px' }} />
                    <Line
                      yAxisId="left"
                      type="monotone"
                      dataKey="revenue"
                      name="Revenue (INR)"
                      stroke="#005af5"
                      strokeWidth={2.5}
                      dot={{ r: 3 }}
                    />
                    <Line
                      yAxisId="right"
                      type="monotone"
                      dataKey="appointments"
                      name="Appointments"
                      stroke="#10b981"
                      strokeWidth={2.5}
                      dot={{ r: 3 }}
                    />
                  </LineChart>
                </ResponsiveContainer>
              )}
            </div>
          </div>

          {/* Appointment Contribution PieChart */}
          <div className="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
            <div className="mb-4">
              <h2 className="text-sm font-black text-slate-900">Appointment Contribution</h2>
              <p className="text-xs text-slate-500">Share of sessions by specialist</p>
            </div>
            <div className="h-72 w-full">
              {specialistMetrics.length === 0 ? (
                <div className="h-full flex items-center justify-center text-xs text-slate-400">
                  No specialist share data.
                </div>
              ) : (
                <ResponsiveContainer width="100%" height="100%">
                  <PieChart>
                    <Pie
                      data={specialistMetrics}
                      dataKey="appointments"
                      nameKey="name"
                      cx="50%"
                      cy="45%"
                      innerRadius={45}
                      outerRadius={78}
                      paddingAngle={3}
                    >
                      {specialistMetrics.map((entry, idx) => (
                        <Cell key={entry.name} fill={PIE_COLORS[idx % PIE_COLORS.length]} />
                      ))}
                    </Pie>
                    <Tooltip />
                    <Legend wrapperStyle={{ fontSize: '11px' }} />
                  </PieChart>
                </ResponsiveContainer>
              )}
            </div>
          </div>

          {/* Specialist Revenue BarChart */}
          <div className="lg:col-span-3 bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
            <div className="mb-4">
              <h2 className="text-sm font-black text-slate-900 flex items-center gap-2">
                <BarChart3 className="w-4 h-4 text-emerald-600" />
                Specialist Revenue Comparison
              </h2>
              <p className="text-xs text-slate-500">Earned fee revenue across active specialists</p>
            </div>
            <div className="h-64 w-full">
              {specialistMetrics.length === 0 ? (
                <div className="h-full flex items-center justify-center text-xs text-slate-400">
                  No revenue data for current filters.
                </div>
              ) : (
                <ResponsiveContainer width="100%" height="100%">
                  <BarChart data={specialistMetrics} margin={{ top: 10, right: 20, left: 10, bottom: 5 }}>
                    <CartesianGrid strokeDasharray="3 3" stroke="#e2e8f0" />
                    <XAxis dataKey="name" tick={{ fontSize: 11 }} />
                    <YAxis tick={{ fontSize: 11 }} />
                    <Tooltip />
                    <Legend wrapperStyle={{ fontSize: '12px' }} />
                    <Bar dataKey="revenue" name="Revenue (INR)" fill="#005af5" radius={[8, 8, 0, 0]} />
                    <Bar dataKey="appointments" name="Appointments" fill="#10b981" radius={[8, 8, 0, 0]} />
                  </BarChart>
                </ResponsiveContainer>
              )}
            </div>
          </div>
        </div>
      )}

      {/* Top Performing Specialists Leaderboard */}
      <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div className="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
          <div>
            <h2 className="text-sm font-black text-slate-900">Top Performing Specialists</h2>
            <p className="text-xs text-slate-500">
              Ranked by revenue and completed clinical volume
            </p>
          </div>
          <span className="text-xs font-bold text-slate-500">
            {specialistMetrics.length} specialist{specialistMetrics.length === 1 ? '' : 's'}
          </span>
        </div>
        <div className="overflow-x-auto">
          <table className="w-full text-left border-collapse">
            <thead>
              <tr className="bg-slate-50 text-[11px] font-bold text-slate-500 uppercase tracking-wider border-b border-slate-200">
                <th className="px-5 py-3">Specialist</th>
                <th className="px-4 py-3">Department</th>
                <th className="px-4 py-3 text-right">Total Appts</th>
                <th className="px-4 py-3 text-right">Completed</th>
                <th className="px-4 py-3 text-right">DYES</th>
                <th className="px-4 py-3 text-right">Paid</th>
                <th className="px-4 py-3 text-right">Completion</th>
                <th className="px-5 py-3 text-right">Revenue</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100 text-xs">
              {specialistMetrics.length === 0 ? (
                <tr>
                  <td colSpan={8} className="px-5 py-8 text-center text-slate-400 font-semibold">
                    No records match the active department/date filters.
                  </td>
                </tr>
              ) : (
                specialistMetrics.map((row) => (
                  <tr key={row.name} className="hover:bg-slate-50/80 transition">
                    <td className="px-5 py-3.5 font-bold text-slate-900">{row.name}</td>
                    <td className="px-4 py-3.5 text-slate-600">{row.department}</td>
                    <td className="px-4 py-3.5 text-right font-bold text-slate-800">{row.appointments}</td>
                    <td className="px-4 py-3.5 text-right font-semibold text-emerald-700">{row.completed}</td>
                    <td className="px-4 py-3.5 text-right font-semibold text-amber-700">{row.dyes}</td>
                    <td className="px-4 py-3.5 text-right font-semibold text-blue-700">{row.paid}</td>
                    <td className="px-4 py-3.5 text-right">
                      <span className="px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700 font-bold">
                        {row.completionRate}%
                      </span>
                    </td>
                    <td className="px-5 py-3.5 text-right font-black text-slate-900">
                      {formatINR(row.revenue)}
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      </div>
    </div>
  );
};
