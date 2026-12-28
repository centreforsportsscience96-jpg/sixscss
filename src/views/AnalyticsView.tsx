import React, { useEffect, useMemo, useState } from 'react';
import {
  BarChart3,
  Brain,
  Building2,
  Calendar,
  Clock,
  Download,
  FileSpreadsheet,
  Filter,
  HeartPulse,
  Package,
  Table,
  Users,
  X,
} from 'lucide-react';
import {
  Bar,
  BarChart,
  CartesianGrid,
  Cell,
  Legend,
  Pie,
  PieChart,
  ResponsiveContainer,
  Tooltip,
  XAxis,
  YAxis,
} from 'recharts';
import { useAuth } from '../context/AuthContext';
import {
  DEMO_ATHLETES,
  DEMO_DEPARTMENTS,
  DEMO_INVOICES,
  DEMO_PATIENT_PACKAGES,
  DEMO_SESSIONS,
  filterStaffByExistingUsers,
  usersToStaffList,
} from '../lib/supabase';
import { hydrateSessionAllocations } from '../lib/sessionHydration';
import { apiGetTableResult } from '../lib/db';
import { mergeRegistrationsWithOverrides } from '../lib/walkinWorkflowService';
import {
  buildPatientAnalyticsCsv,
  computeExecutiveAnalytics,
  computePatientAnalytics,
  ExecutiveDateFilter,
  formatMoneyInr,
  formatShortDate,
  PatientAnalyticsRow,
  PatientClientType,
  PatientDateFilter,
  resolveAnalyticsRange,
} from '../lib/analyticsService';

const CHART_COLORS = ['#6366f1', '#0ea5e9', '#10b981', '#f59e0b', '#ec4899', '#8b5cf6'];

function clientTypeBadge(type: PatientClientType) {
  if (type === 'DYES') {
    return (
      <span className="inline-block px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-indigo-50 text-indigo-600">
        DYES
      </span>
    );
  }
  if (type === 'VIP') {
    return (
      <span className="inline-block px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-amber-50 text-amber-600">
        VIP
      </span>
    );
  }
  return (
    <span className="inline-block px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-emerald-50 text-emerald-600">
      Paid
    </span>
  );
}

function paymentStatusBadge(status: string) {
  const s = (status || '').toLowerCase();
  if (s === 'paid' || s === 'completed') {
    return (
      <span className="inline-block px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-emerald-50 text-emerald-600">
        {status}
      </span>
    );
  }
  if (s === 'partial') {
    return (
      <span className="inline-block px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-amber-50 text-amber-600">
        {status}
      </span>
    );
  }
  return (
    <span className="inline-block px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-rose-50 text-rose-500">
      {status || 'Unpaid'}
    </span>
  );
}

export const AnalyticsView: React.FC = () => {
  const { role, usersList, departmentsList } = useAuth();
  const isDirectorRole = role === 'Director' || role === 'Super Admin';
  const [analyticsMode, setAnalyticsMode] = useState<'patient' | 'executive'>(
    isDirectorRole ? 'executive' : 'patient'
  );

  useEffect(() => {
    setAnalyticsMode(isDirectorRole ? 'executive' : 'patient');
  }, [isDirectorRole]);

  // Shared live dataset state
  const [registrations, setRegistrations] = useState<any[]>(() =>
    mergeRegistrationsWithOverrides(DEMO_ATHLETES)
  );
  const [invoices, setInvoices] = useState<any[]>(DEMO_INVOICES);
  const [patientPackages, setPatientPackages] = useState<any[]>(DEMO_PATIENT_PACKAGES);
  const [rawSessions, setSessions] = useState<any[]>(DEMO_SESSIONS);
  const [staffDirectory, setStaffDirectory] = useState<any[]>([]);
  const [inventoryItems, setInventoryItems] = useState<any[]>([]);
  const [staffList, setStaffList] = useState<any[]>(() => usersToStaffList(usersList));
  const [loading, setLoading] = useState(false);

  // Patient Analytics state (matching legacy-php/it_patient_analytics.php)
  const [activeFilter, setActiveFilter] = useState<PatientDateFilter | null>(null);
  const [showCustomRow, setShowCustomRow] = useState(false);
  const [customFrom, setCustomFrom] = useState('');
  const [customTo, setCustomTo] = useState('');
  const [appliedRange, setAppliedRange] = useState<{ from: string; to: string } | null>(null);
  const [customError, setCustomError] = useState<string | null>(null);
  const [selectedPatient, setSelectedPatient] = useState<PatientAnalyticsRow | null>(null);

  // Director Executive Analytics state (matching legacy-php/director_analytics.php)
  const [execRange, setExecRange] = useState<ExecutiveDateFilter>('7days');
  const [execDeptId, setExecDeptId] = useState<number>(0);
  const [execSport, setExecSport] = useState<string>('All');
  const [showSpecTable, setShowSpecTable] = useState(false);
  const [showDeptTable, setShowDeptTable] = useState(false);
  const [showEffTable, setShowEffTable] = useState(false);

  useEffect(() => {
    let active = true;
    const loadAllData = async () => {
      setLoading(true);
      try {
        const [regRes, invRes, pkgRes, sessRes, invItemsRes, fdInvRes, staffRes] = await Promise.all([
          apiGetTableResult<any>('registrations', { orderBy: 'created_at', ascending: false }),
          apiGetTableResult<any>('invoices', { orderBy: 'created_at', ascending: false }),
          apiGetTableResult<any>('patient_packages', { orderBy: 'id', ascending: false }),
          apiGetTableResult<any>('session_allocations', { orderBy: 'scheduled_date', ascending: false }),
          apiGetTableResult<any>('inventory_items'),
          apiGetTableResult<any>('frontdesk_inventory_items'),
          apiGetTableResult<any>('staff'),
        ]);
        if (!active) return;
        setRegistrations(
          regRes.success ? mergeRegistrationsWithOverrides(regRes.data) : mergeRegistrationsWithOverrides(DEMO_ATHLETES)
        );
        if (invRes.success) setInvoices(invRes.data);
        if (pkgRes.success) setPatientPackages(pkgRes.data);
        if (sessRes.success) setSessions(sessRes.data);
        if (fdInvRes.success || invItemsRes.success) {
          const combinedInv = [
            ...(invItemsRes.success ? invItemsRes.data : []),
            ...(fdInvRes.success ? fdInvRes.data : []),
          ];
          setInventoryItems(combinedInv);
        }
        if (staffRes.success && staffRes.data.length > 0) {
          setStaffDirectory(staffRes.data);
          const validStaff = filterStaffByExistingUsers(staffRes.data, usersList);
          setStaffList(validStaff.length > 0 ? validStaff : usersToStaffList(usersList));
        }
      } catch (err) {
        console.warn('Analytics data fetch fallback:', err);
        if (active) {
          setRegistrations(mergeRegistrationsWithOverrides(DEMO_ATHLETES));
        }
      } finally {
        if (active) setLoading(false);
      }
    };
    void loadAllData();
    return () => {
      active = false;
    };
  }, []);

  const departments = departmentsList.length > 0 ? departmentsList : DEMO_DEPARTMENTS;
  const sessions = useMemo(
    () => hydrateSessionAllocations(rawSessions, { registrations, staff: staffDirectory, departments }),
    [rawSessions, registrations, staffDirectory, departments]
  );

  const combinedStaff = useMemo(() => {
    const merged = new Map<string, any>();
    staffList.forEach((s) => merged.set(String(s.id ?? s.full_name), s));
    usersList
      .filter((u) => {
        const r = (u.role || '').toLowerCase();
        return r.includes('specialist') || r.includes('hod') || r.includes('coach');
      })
      .forEach((u) => {
        if (!merged.has(String(u.id))) {
          merged.set(String(u.id), { id: u.id, full_name: u.full_name });
        }
      });
    return Array.from(merged.values());
  }, [staffList, usersList]);

  // Computed Patient Analytics
  const patientAnalytics = useMemo(() => {
    if (!appliedRange) return null;
    return computePatientAnalytics({
      registrations,
      invoices,
      patientPackages,
      from: appliedRange.from,
      to: appliedRange.to,
    });
  }, [appliedRange, registrations, invoices, patientPackages]);

  // Computed Director Executive Analytics
  const execDates = useMemo(
    () => resolveAnalyticsRange(execRange) || { from: '2026-01-01', to: '2099-12-31' },
    [execRange]
  );

  const executiveData = useMemo(
    () =>
      computeExecutiveAnalytics({
        registrations,
        sessions,
        invoices,
        departments,
        staff: combinedStaff,
        inventoryItems,
        from: execDates.from,
        to: execDates.to,
        deptId: execDeptId,
        sportFilter: execSport,
      }),
    [registrations, sessions, invoices, departments, combinedStaff, inventoryItems, execDates, execDeptId, execSport]
  );

  const handleSelectPatientPreset = (preset: 'last7' | 'last30') => {
    setCustomError(null);
    setShowCustomRow(false);
    setActiveFilter(preset);
    const range = resolveAnalyticsRange(preset);
    setAppliedRange(range);
  };

  const handleApplyCustom = () => {
    if (!customFrom || !customTo) {
      setCustomError('Please select both a From and To date.');
      return;
    }
    if (customFrom > customTo) {
      setCustomError('The From date must be before the To date.');
      return;
    }
    setCustomError(null);
    setActiveFilter('custom');
    setAppliedRange(resolveAnalyticsRange('custom', customFrom, customTo));
  };

  const handleExportPatientCsv = () => {
    if (!patientAnalytics || !appliedRange) return;
    const csv = buildPatientAnalyticsCsv(patientAnalytics.patients);
    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = `patient_analytics_${appliedRange.from}_to_${appliedRange.to}.csv`;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    URL.revokeObjectURL(url);
  };

  return (
    <div className="space-y-6 animate-in fade-in duration-300">
      {/* Mode Switcher shown for Director / Super Admin who have both Executive Intelligence and Patient Analytics */}
      {isDirectorRole && (
        <div className="flex flex-wrap items-center justify-between gap-3 bg-white border border-slate-200/80 rounded-2xl p-2 shadow-sm">
          <div className="flex items-center gap-2">
            <button
              type="button"
              onClick={() => setAnalyticsMode('executive')}
              className={`inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-black uppercase tracking-wider transition-all ${
                analyticsMode === 'executive'
                  ? 'bg-[#005af5] text-white shadow-md shadow-blue-500/20'
                  : 'text-slate-500 hover:bg-slate-50'
              }`}
            >
              <Brain size={15} />
              Director Intelligence Hub
            </button>
            <button
              type="button"
              onClick={() => setAnalyticsMode('patient')}
              className={`inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-black uppercase tracking-wider transition-all ${
                analyticsMode === 'patient'
                  ? 'bg-[#005af5] text-white shadow-md shadow-blue-500/20'
                  : 'text-slate-500 hover:bg-slate-50'
              }`}
            >
              <BarChart3 size={15} />
              Patient &amp; Payment Analytics
            </button>
          </div>
          {loading && (
            <span className="text-[11px] font-bold text-slate-400 px-3">Syncing live records…</span>
          )}
        </div>
      )}

      {/* =====================================================================
          MODE 1: IT PATIENT ANALYTICS (legacy-php/it_patient_analytics.php)
         ===================================================================== */}
      {analyticsMode === 'patient' && (
        <div className="space-y-6">
          {/* Header & Filter Bar matching legacy-php/it_patient_analytics.php */}
          <div className="flex flex-col md:flex-row md:items-end justify-between gap-4">
            <div>
              <h2 className="text-2xl font-black text-[#0a192f] tracking-tight">
                Patient Analytics
              </h2>
              <p className="text-xs font-bold text-slate-400 mt-1">
                Registration and payment insights, filtered by date range
              </p>
            </div>

            <div className="flex flex-wrap items-center gap-2">
              <div className="inline-flex items-center bg-white border border-slate-200 rounded-2xl p-1 shadow-sm">
                <button
                  type="button"
                  onClick={() => handleSelectPatientPreset('last7')}
                  className={`px-4 py-2 rounded-xl text-xs font-bold transition-all ${
                    activeFilter === 'last7'
                      ? 'bg-[#005af5] text-white shadow-sm'
                      : 'text-slate-600 hover:bg-slate-50'
                  }`}
                >
                  Last 7 Days
                </button>
                <button
                  type="button"
                  onClick={() => handleSelectPatientPreset('last30')}
                  className={`px-4 py-2 rounded-xl text-xs font-bold transition-all ${
                    activeFilter === 'last30'
                      ? 'bg-[#005af5] text-white shadow-sm'
                      : 'text-slate-600 hover:bg-slate-50'
                  }`}
                >
                  Last 30 Days
                </button>
                <button
                  type="button"
                  onClick={() => {
                    setActiveFilter('custom');
                    setShowCustomRow(true);
                  }}
                  className={`px-4 py-2 rounded-xl text-xs font-bold transition-all ${
                    activeFilter === 'custom' || showCustomRow
                      ? 'bg-[#005af5] text-white shadow-sm'
                      : 'text-slate-600 hover:bg-slate-50'
                  }`}
                >
                  Custom Range
                </button>
              </div>

              <button
                type="button"
                disabled={!patientAnalytics}
                onClick={handleExportPatientCsv}
                className="inline-flex items-center gap-2 px-4 py-2.5 bg-emerald-600 text-white rounded-2xl text-xs font-black uppercase tracking-widest hover:bg-emerald-700 transition-all shadow-sm disabled:opacity-40 disabled:cursor-not-allowed"
              >
                <FileSpreadsheet size={15} />
                Export to Excel
              </button>
            </div>
          </div>

          {/* Custom Date Range Row */}
          {showCustomRow && (
            <div className="bg-white border border-slate-200 rounded-2xl p-4 shadow-sm flex flex-wrap items-end gap-3">
              <div>
                <label className="block text-[10px] font-black uppercase tracking-widest text-slate-400 mb-1">
                  From
                </label>
                <input
                  type="date"
                  value={customFrom}
                  onChange={(e) => setCustomFrom(e.target.value)}
                  className="px-3 py-2 border border-slate-200 rounded-xl text-xs font-bold text-slate-700"
                />
              </div>
              <div>
                <label className="block text-[10px] font-black uppercase tracking-widest text-slate-400 mb-1">
                  To
                </label>
                <input
                  type="date"
                  value={customTo}
                  onChange={(e) => setCustomTo(e.target.value)}
                  className="px-3 py-2 border border-slate-200 rounded-xl text-xs font-bold text-slate-700"
                />
              </div>
              <button
                type="button"
                onClick={handleApplyCustom}
                className="px-5 py-2.5 bg-[#005af5] text-white rounded-xl text-xs font-black uppercase tracking-wider hover:bg-blue-700 transition-colors"
              >
                Apply
              </button>
              {customError && (
                <p className="text-xs font-bold text-rose-600 ml-2">{customError}</p>
              )}
            </div>
          )}

          {/* Initial Empty State matching legacy-php/it_patient_analytics.php */}
          {!patientAnalytics || !appliedRange ? (
            <div className="bg-white rounded-3xl border border-slate-200 p-14 text-center shadow-sm">
              <div className="w-16 h-16 mx-auto rounded-2xl bg-blue-50 text-[#005af5] flex items-center justify-center mb-4">
                <BarChart3 size={30} />
              </div>
              <p className="text-lg font-black text-[#0a192f] mb-1">
                Select a date filter to begin
              </p>
              <p className="text-xs font-bold text-slate-400 mb-6">
                Choose Last 7 Days, Last 30 Days, or a Custom Range above to inspect patient registrations and revenue.
              </p>
              <div className="flex flex-wrap justify-center gap-3">
                <button
                  type="button"
                  onClick={() => handleSelectPatientPreset('last7')}
                  className="px-5 py-2.5 bg-[#005af5] text-white rounded-xl text-xs font-black uppercase tracking-wider hover:bg-blue-700 transition-colors shadow-sm"
                >
                  Load Last 7 Days
                </button>
                <button
                  type="button"
                  onClick={() => handleSelectPatientPreset('last30')}
                  className="px-5 py-2.5 bg-slate-100 text-slate-700 rounded-xl text-xs font-black uppercase tracking-wider hover:bg-slate-200 transition-colors"
                >
                  Load Last 30 Days
                </button>
              </div>
            </div>
          ) : (
            <div className="space-y-6">
              {/* Active Range Label */}
              <div className="inline-flex items-center gap-2 px-3.5 py-1.5 bg-blue-50 text-[#005af5] rounded-full text-xs font-bold">
                <Calendar size={14} />
                <span>
                  Showing {formatShortDate(appliedRange.from)} — {formatShortDate(appliedRange.to)}
                </span>
              </div>

              {/* 8 Summary Cards matching legacy-php/it_patient_analytics.php */}
              <div className="grid grid-cols-2 md:grid-cols-4 gap-4">
                {[
                  {
                    label: 'Total Patients',
                    value: String(patientAnalytics.summary.total_patients),
                    color: 'text-[#0a192f]',
                  },
                  {
                    label: 'DYES',
                    value: String(patientAnalytics.summary.dyes_count),
                    color: 'text-indigo-600',
                  },
                  {
                    label: 'Paid',
                    value: String(patientAnalytics.summary.paid_count),
                    color: 'text-emerald-600',
                  },
                  {
                    label: 'VIP',
                    value: String(patientAnalytics.summary.vip_count),
                    color: 'text-amber-600',
                  },
                  {
                    label: 'Total Revenue',
                    value: formatMoneyInr(patientAnalytics.summary.total_revenue),
                    color: 'text-[#0a192f]',
                  },
                  {
                    label: 'Revenue From Packages',
                    value: formatMoneyInr(patientAnalytics.summary.revenue_from_packages),
                    color: 'text-blue-600',
                  },
                  {
                    label: 'Package Enrollments',
                    value: String(patientAnalytics.summary.package_enrollments),
                    color: 'text-[#0a192f]',
                  },
                  {
                    label: 'Avg Payment / Patient',
                    value: formatMoneyInr(patientAnalytics.summary.average_payment_per_patient),
                    color: 'text-[#0a192f]',
                  },
                ].map((card) => (
                  <div
                    key={card.label}
                    className="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm"
                  >
                    <p className="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-1.5">
                      {card.label}
                    </p>
                    <p className={`text-xl font-black ${card.color}`}>{card.value}</p>
                  </div>
                ))}
              </div>

              {/* Revenue By Service Pills matching legacy-php/it_patient_analytics.php */}
              <div className="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
                <p className="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-3">
                  Revenue By Service
                </p>
                {patientAnalytics.summary.revenue_by_service.length === 0 ? (
                  <span className="text-xs font-bold text-slate-300">
                    No revenue recorded for this range.
                  </span>
                ) : (
                  <div className="flex flex-wrap gap-2.5">
                    {patientAnalytics.summary.revenue_by_service.map((svc) => (
                      <div
                        key={svc.service}
                        className="px-4 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-600"
                      >
                        {svc.service}:{' '}
                        <span className="text-[#0a192f]">{formatMoneyInr(svc.amount)}</span>
                      </div>
                    ))}
                  </div>
                )}
              </div>

              {/* Patient Registrations Table matching legacy-php/it_patient_analytics.php */}
              <div className="bg-white rounded-3xl border border-slate-200 overflow-hidden shadow-sm">
                <div className="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                  <div>
                    <h3 className="text-base font-black text-[#0a192f]">Patient Registrations</h3>
                    <p className="text-[11px] font-semibold text-slate-400">
                      Click any patient row to inspect payment history &amp; active package usage
                    </p>
                  </div>
                  <span className="text-xs font-black text-slate-500">
                    {patientAnalytics.patients.length} patient
                    {patientAnalytics.patients.length === 1 ? '' : 's'}
                  </span>
                </div>

                <div className="overflow-x-auto">
                  <table className="w-full text-left border-collapse">
                    <thead>
                      <tr className="bg-slate-50/70 border-b border-slate-100 text-[10px] font-black text-slate-400 uppercase tracking-widest">
                        <th className="p-4">Reg. Date</th>
                        <th className="p-4">Patient</th>
                        <th className="p-4 text-center">Client Type</th>
                        <th className="p-4">Service</th>
                        <th className="p-4">Package</th>
                        <th className="p-4 text-right">Payment</th>
                        <th className="p-4 text-center">Status</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                      {patientAnalytics.patients.length === 0 ? (
                        <tr>
                          <td
                            colSpan={7}
                            className="p-10 text-center text-xs font-bold text-slate-400"
                          >
                            No patients registered in this date range.
                          </td>
                        </tr>
                      ) : (
                        patientAnalytics.patients.map((p) => (
                          <tr
                            key={String(p.registration_id)}
                            onClick={() => setSelectedPatient(p)}
                            className="hover:bg-blue-50/40 transition-colors cursor-pointer"
                          >
                            <td className="p-4 text-xs font-bold text-slate-500 whitespace-nowrap">
                              {formatShortDate(p.reg_date)}
                            </td>
                            <td className="p-4 text-sm font-bold text-[#0a192f]">{p.name}</td>
                            <td className="p-4 text-center">{clientTypeBadge(p.client_type)}</td>
                            <td className="p-4 text-xs font-semibold text-slate-600">
                              {p.service_name}
                            </td>
                            <td className="p-4 text-xs font-semibold text-slate-600">
                              {p.package_name || <span className="text-slate-300">—</span>}
                            </td>
                            <td className="p-4 text-right text-xs font-black text-[#0a192f] whitespace-nowrap">
                              {formatMoneyInr(p.payment_total)}
                            </td>
                            <td className="p-4 text-center">
                              {paymentStatusBadge(p.payment_status)}
                            </td>
                          </tr>
                        ))
                      )}
                    </tbody>
                  </table>
                </div>
              </div>
            </div>
          )}
        </div>
      )}

      {/* =====================================================================
          MODE 2: DIRECTOR INTELLIGENCE HUB (legacy-php/director_analytics.php)
         ===================================================================== */}
      {analyticsMode === 'executive' && (
        <div className="space-y-8">
          {/* Header & Filter Bar */}
          <div className="bg-white/90 border border-slate-200/70 rounded-3xl p-5 shadow-sm flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div>
              <h2 className="text-2xl font-black text-slate-800 tracking-tight flex items-center gap-2.5">
                <Brain className="text-blue-600" size={24} />
                Director Intelligence <span className="text-blue-600 font-semibold">Hub</span>
              </h2>
              <p className="text-[10px] font-black text-slate-400 uppercase tracking-[0.2em] mt-1">
                Real-time Decision Support System ({formatShortDate(execDates.from)} —{' '}
                {formatShortDate(execDates.to)})
              </p>
            </div>

            <div className="flex flex-wrap items-center gap-2.5">
              <div className="flex items-center gap-2 px-3 py-2 bg-slate-50 rounded-xl border border-slate-200/70">
                <Calendar size={14} className="text-slate-400" />
                <select
                  value={execRange}
                  onChange={(e) => setExecRange(e.target.value as ExecutiveDateFilter)}
                  className="text-xs font-bold text-slate-700 bg-transparent outline-none cursor-pointer"
                >
                  <option value="today">Today</option>
                  <option value="7days">Last 7 Days</option>
                  <option value="30days">Last 30 Days</option>
                </select>
              </div>

              <div className="flex items-center gap-2 px-3 py-2 bg-slate-50 rounded-xl border border-slate-200/70">
                <Building2 size={14} className="text-slate-400" />
                <select
                  value={execDeptId}
                  onChange={(e) => setExecDeptId(Number(e.target.value))}
                  className="text-xs font-bold text-slate-700 bg-transparent outline-none cursor-pointer"
                >
                  <option value={0}>All Departments</option>
                  {departments.map((d) => (
                    <option key={d.id} value={d.id}>
                      {d.name}
                    </option>
                  ))}
                </select>
              </div>

              <div className="flex items-center gap-2 px-3 py-2 bg-slate-50 rounded-xl border border-slate-200/70">
                <Filter size={14} className="text-slate-400" />
                <select
                  value={execSport}
                  onChange={(e) => setExecSport(e.target.value)}
                  className="text-xs font-bold text-slate-700 bg-transparent outline-none cursor-pointer"
                >
                  <option value="All">All Sports</option>
                  {executiveData.sportsList.map((s) => (
                    <option key={s} value={s}>
                      {s}
                    </option>
                  ))}
                </select>
              </div>
            </div>
          </div>

          {/* 4 Gradient Executive KPI Cards */}
          <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div className="p-6 rounded-3xl bg-gradient-to-br from-indigo-500 to-indigo-600 text-white shadow-lg shadow-indigo-100">
              <div className="flex justify-between items-start mb-4">
                <div className="w-11 h-11 rounded-2xl bg-white/20 flex items-center justify-center">
                  <Users size={20} />
                </div>
                <span className="text-[10px] font-black bg-white/20 px-2 py-1 rounded-lg uppercase">
                  Live
                </span>
              </div>
              <p className="text-3xl font-black mb-1">{executiveData.throughput}</p>
              <p className="text-xs font-bold text-indigo-100 uppercase tracking-widest">
                Athlete Throughput
              </p>
            </div>

            <div className="p-6 rounded-3xl bg-gradient-to-br from-sky-500 to-blue-600 text-white shadow-lg shadow-sky-100">
              <div className="flex justify-between items-start mb-4">
                <div className="w-11 h-11 rounded-2xl bg-white/20 flex items-center justify-center">
                  <Clock size={20} />
                </div>
                <span className="text-[10px] font-black bg-white/20 px-2 py-1 rounded-lg uppercase">
                  Efficiency
                </span>
              </div>
              <p className="text-3xl font-black mb-1">
                {executiveData.avgClinicalMinutes}{' '}
                <span className="text-sm font-medium">min</span>
              </p>
              <p className="text-xs font-bold text-sky-100 uppercase tracking-widest">
                Avg. Planned Session
              </p>
            </div>

            <div className="p-6 rounded-3xl bg-gradient-to-br from-amber-500 to-orange-600 text-white shadow-lg shadow-amber-100">
              <div className="flex justify-between items-start mb-4">
                <div className="w-11 h-11 rounded-2xl bg-white/20 flex items-center justify-center">
                  <HeartPulse size={20} />
                </div>
                <span className="text-[10px] font-black bg-white/20 px-2 py-1 rounded-lg uppercase">
                  Alert
                </span>
              </div>
              <p className="text-3xl font-black mb-1">{executiveData.activeMedicalLoad}</p>
              <p className="text-xs font-bold text-amber-100 uppercase tracking-widest">
                Active Medical Load
              </p>
            </div>

            <div className="p-6 rounded-3xl bg-gradient-to-br from-emerald-500 to-teal-600 text-white shadow-lg shadow-emerald-100">
              <div className="flex justify-between items-start mb-4">
                <div className="w-11 h-11 rounded-2xl bg-white/20 flex items-center justify-center">
                  <Package size={20} />
                </div>
                <span className="text-[10px] font-black bg-white/20 px-2 py-1 rounded-lg uppercase">
                  Inventory
                </span>
              </div>
              <p className="text-3xl font-black mb-1">{executiveData.stockOutAlerts}</p>
              <p className="text-xs font-bold text-emerald-100 uppercase tracking-widest">
                Stock-Out Alerts
              </p>
            </div>
          </div>

          {/* Financial & Operational Intelligence Charts */}
          <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
            {/* Revenue by Specialist */}
            <div className="bg-white p-6 rounded-3xl border border-slate-200/80 shadow-sm">
              <div className="flex justify-between items-center mb-6">
                <div>
                  <h3 className="text-base font-black text-slate-800">Revenue by Specialist</h3>
                  <p className="text-[10px] font-bold text-slate-400 uppercase tracking-widest mt-0.5">
                    Top performance by paid invoices
                  </p>
                </div>
                <button
                  type="button"
                  onClick={() => setShowSpecTable((prev) => !prev)}
                  className="w-8 h-8 rounded-full bg-slate-100 text-slate-500 hover:bg-blue-100 hover:text-blue-600 transition flex items-center justify-center"
                  title="Toggle Table"
                >
                  <Table size={14} />
                </button>
              </div>

              <div className="h-64">
                {executiveData.specRevenue.length > 0 ? (
                  <ResponsiveContainer width="100%" height="100%">
                    <BarChart data={executiveData.specRevenue}>
                      <CartesianGrid strokeDasharray="3 3" vertical={false} stroke="#f1f5f9" />
                      <XAxis dataKey="full_name" tick={{ fontSize: 11, fill: '#64748b' }} />
                      <YAxis tick={{ fontSize: 11, fill: '#64748b' }} />
                      <Tooltip formatter={(v: number) => formatMoneyInr(v)} />
                      <Bar dataKey="revenue" fill="#6366f1" radius={[8, 8, 0, 0]} />
                    </BarChart>
                  </ResponsiveContainer>
                ) : (
                  <div className="h-full flex items-center justify-center text-xs font-bold text-slate-400">
                    No specialist invoice revenue in selected range
                  </div>
                )}
              </div>

              {showSpecTable && (
                <div className="mt-5 overflow-x-auto border-t border-slate-100 pt-4">
                  <table className="w-full text-xs">
                    <thead className="bg-slate-50 text-slate-400 font-black uppercase tracking-widest">
                      <tr>
                        <th className="p-2.5 text-left">Specialist</th>
                        <th className="p-2.5 text-right">Revenue</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100 font-bold">
                      {executiveData.specRevenue.map((r) => (
                        <tr key={r.full_name}>
                          <td className="p-2.5 text-slate-700">{r.full_name}</td>
                          <td className="p-2.5 text-right text-blue-600">
                            {formatMoneyInr(r.revenue)}
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}
            </div>

            {/* Departmental Breakdown */}
            <div className="bg-white p-6 rounded-3xl border border-slate-200/80 shadow-sm">
              <div className="flex justify-between items-center mb-6">
                <div>
                  <h3 className="text-base font-black text-slate-800">Departmental Breakdown</h3>
                  <p className="text-[10px] font-bold text-slate-400 uppercase tracking-widest mt-0.5">
                    Revenue distribution by clinical unit
                  </p>
                </div>
                <button
                  type="button"
                  onClick={() => setShowDeptTable((prev) => !prev)}
                  className="w-8 h-8 rounded-full bg-slate-100 text-slate-500 hover:bg-blue-100 hover:text-blue-600 transition flex items-center justify-center"
                  title="Toggle Table"
                >
                  <Table size={14} />
                </button>
              </div>

              <div className="h-64">
                {executiveData.deptRevenue.length > 0 ? (
                  <ResponsiveContainer width="100%" height="100%">
                    <BarChart data={executiveData.deptRevenue}>
                      <CartesianGrid strokeDasharray="3 3" vertical={false} stroke="#f1f5f9" />
                      <XAxis dataKey="department" tick={{ fontSize: 11, fill: '#64748b' }} />
                      <YAxis tick={{ fontSize: 11, fill: '#64748b' }} />
                      <Tooltip formatter={(v: number) => formatMoneyInr(v)} />
                      <Bar dataKey="revenue" fill="#0ea5e9" radius={[8, 8, 0, 0]} />
                    </BarChart>
                  </ResponsiveContainer>
                ) : (
                  <div className="h-full flex items-center justify-center text-xs font-bold text-slate-400">
                    No departmental invoice revenue in selected range
                  </div>
                )}
              </div>

              {showDeptTable && (
                <div className="mt-5 overflow-x-auto border-t border-slate-100 pt-4">
                  <table className="w-full text-xs">
                    <thead className="bg-slate-50 text-slate-400 font-black uppercase tracking-widest">
                      <tr>
                        <th className="p-2.5 text-left">Department</th>
                        <th className="p-2.5 text-right">Revenue</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100 font-bold">
                      {executiveData.deptRevenue.map((r) => (
                        <tr key={r.department}>
                          <td className="p-2.5 text-slate-700">{r.department}</td>
                          <td className="p-2.5 text-right text-blue-600">
                            {formatMoneyInr(r.revenue)}
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}
            </div>

            {/* Staff Throughput & Efficiency */}
            <div className="bg-white p-6 rounded-3xl border border-slate-200/80 shadow-sm lg:col-span-2">
              <div className="flex flex-wrap justify-between items-center gap-3 mb-6">
                <div>
                  <h3 className="text-base font-black text-slate-800">
                    Staff Throughput &amp; Efficiency
                  </h3>
                  <p className="text-[10px] font-bold text-slate-400 uppercase tracking-widest mt-0.5">
                    Athlete volume vs Revenue generation
                  </p>
                </div>
                <div className="flex items-center gap-3">
                  <button
                    type="button"
                    onClick={() => setShowEffTable((prev) => !prev)}
                    className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-slate-100 text-slate-600 hover:bg-blue-100 hover:text-blue-600 text-xs font-bold transition"
                  >
                    <Table size={14} />
                    {showEffTable ? 'Hide Table' : 'View Table'}
                  </button>
                </div>
              </div>

              <div className="h-72">
                {executiveData.staffEfficiency.length > 0 ? (
                  <ResponsiveContainer width="100%" height="100%">
                    <BarChart data={executiveData.staffEfficiency}>
                      <CartesianGrid strokeDasharray="3 3" vertical={false} stroke="#f1f5f9" />
                      <XAxis dataKey="full_name" tick={{ fontSize: 11, fill: '#64748b' }} />
                      <YAxis yAxisId="left" tick={{ fontSize: 11, fill: '#64748b' }} />
                      <YAxis yAxisId="right" orientation="right" tick={{ fontSize: 11, fill: '#64748b' }} />
                      <Tooltip />
                      <Legend />
                      <Bar
                        yAxisId="left"
                        dataKey="throughput"
                        name="Athletes Seen"
                        fill="#6366f1"
                        radius={[6, 6, 0, 0]}
                      />
                      <Bar
                        yAxisId="right"
                        dataKey="revenue"
                        name="Revenue (INR)"
                        fill="#f59e0b"
                        radius={[6, 6, 0, 0]}
                      />
                    </BarChart>
                  </ResponsiveContainer>
                ) : (
                  <div className="h-full flex items-center justify-center text-xs font-bold text-slate-400">
                    No staff throughput records in selected date window
                  </div>
                )}
              </div>

              {showEffTable && executiveData.staffEfficiency.length > 0 && (
                <div className="mt-5 overflow-x-auto border-t border-slate-100 pt-4">
                  <table className="w-full text-xs">
                    <thead className="bg-slate-50 text-slate-400 font-black uppercase tracking-widest">
                      <tr>
                        <th className="p-2.5 text-left">Staff Member</th>
                        <th className="p-2.5 text-right">Athletes Seen</th>
                        <th className="p-2.5 text-right">Revenue Generated</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100 font-bold">
                      {executiveData.staffEfficiency.map((r) => (
                        <tr key={r.full_name}>
                          <td className="p-2.5 text-slate-700">{r.full_name}</td>
                          <td className="p-2.5 text-right text-slate-900">{r.throughput}</td>
                          <td className="p-2.5 text-right text-blue-600">
                            {formatMoneyInr(r.revenue)}
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}
            </div>

            {/* Referral Source Analytics */}
            <div className="bg-white p-6 rounded-3xl border border-slate-200/80 shadow-sm lg:col-span-2">
              <h3 className="text-base font-black text-slate-800 mb-4">
                Referral Source Distribution
              </h3>
              {executiveData.referralSources.length > 0 ? (
                <div className="grid grid-cols-1 md:grid-cols-2 gap-6 items-center">
                  <div className="h-56">
                    <ResponsiveContainer width="100%" height="100%">
                      <PieChart>
                        <Pie
                          data={executiveData.referralSources}
                          dataKey="count"
                          nameKey="source"
                          cx="50%"
                          cy="50%"
                          outerRadius={82}
                          innerRadius={45}
                        >
                          {executiveData.referralSources.map((_, i) => (
                            <Cell key={i} fill={CHART_COLORS[i % CHART_COLORS.length]} />
                          ))}
                        </Pie>
                        <Tooltip />
                      </PieChart>
                    </ResponsiveContainer>
                  </div>
                  <div className="space-y-2">
                    {executiveData.referralSources.map((src, i) => (
                      <div
                        key={src.source}
                        className="flex items-center justify-between px-4 py-2.5 bg-slate-50 rounded-xl border border-slate-100 text-xs font-bold"
                      >
                        <span className="flex items-center gap-2 text-slate-700">
                          <span
                            className="w-2.5 h-2.5 rounded-full"
                            style={{ backgroundColor: CHART_COLORS[i % CHART_COLORS.length] }}
                          />
                          {src.source}
                        </span>
                        <span className="text-slate-900">{src.count}</span>
                      </div>
                    ))}
                  </div>
                </div>
              ) : (
                <p className="text-xs font-bold text-slate-400">
                  No registrations recorded in the selected window.
                </p>
              )}
            </div>
          </div>
        </div>
      )}

      {/* =====================================================================
          PAYMENT HISTORY MODAL (matching legacy-php/it_patient_analytics.php)
         ===================================================================== */}
      {selectedPatient && (
        <div
          className="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-sm flex items-center justify-center p-4"
          onClick={() => setSelectedPatient(null)}
        >
          <div
            className="bg-white rounded-3xl border border-slate-200 max-w-lg w-full max-h-[85vh] flex flex-col shadow-2xl overflow-hidden"
            onClick={(e) => e.stopPropagation()}
          >
            <div className="p-6 border-b border-slate-100 flex items-center justify-between gap-4">
              <div>
                <p className="text-[10px] font-black text-slate-400 uppercase tracking-widest">
                  Payment History
                </p>
                <h3 className="text-lg font-black text-[#0a192f]">{selectedPatient.name}</h3>
              </div>
              <button
                type="button"
                onClick={() => setSelectedPatient(null)}
                className="w-9 h-9 rounded-xl bg-slate-100 text-slate-500 hover:text-slate-900 flex items-center justify-center font-bold"
              >
                <X size={18} />
              </button>
            </div>

            <div className="p-6 overflow-y-auto space-y-3">
              {selectedPatient.package_details && (
                <div className="p-4 bg-indigo-50/70 border border-indigo-100 rounded-2xl">
                  <p className="text-[9px] font-black text-indigo-500 uppercase tracking-widest mb-1">
                    Package
                  </p>
                  <p className="text-sm font-black text-[#0a192f]">
                    {selectedPatient.package_details.package_name} —{' '}
                    {formatMoneyInr(selectedPatient.package_details.package_amount)}
                  </p>
                  <p className="text-xs font-semibold text-slate-500 mt-1">
                    {selectedPatient.package_details.completed_sessions} /{' '}
                    {selectedPatient.package_details.total_sessions} sessions used ·{' '}
                    {selectedPatient.package_details.remaining_sessions} remaining
                    {selectedPatient.package_details.start_date
                      ? ` · ${formatShortDate(selectedPatient.package_details.start_date)} to ${formatShortDate(
                          selectedPatient.package_details.end_date
                        )}`
                      : ''}
                  </p>
                </div>
              )}

              {selectedPatient.invoices.length === 0 ? (
                <p className="text-xs font-bold text-slate-400 text-center py-6">
                  No payments recorded for this patient.
                </p>
              ) : (
                selectedPatient.invoices.map((item) => (
                  <div
                    key={String(item.id)}
                    className="p-4 bg-slate-50 border border-slate-200 rounded-2xl"
                  >
                    <div className="flex items-center justify-between gap-3 mb-1">
                      <span className="text-sm font-black text-[#0a192f]">
                        {formatMoneyInr(item.amount)}
                      </span>
                      {paymentStatusBadge(item.status)}
                    </div>
                    <p className="text-xs font-semibold text-slate-500">
                      {formatShortDate(item.payment_date)}
                      {item.mode ? ` · ${item.mode}` : ''}
                    </p>
                    {item.service && item.service !== '—' && (
                      <p className="text-xs font-semibold text-slate-500 mt-1">
                        Service: {item.service}
                      </p>
                    )}
                    <p className="text-[10px] font-bold text-slate-400 mt-1">
                      Invoice: {item.invoice_id}
                    </p>
                  </div>
                ))
              )}
            </div>
          </div>
        </div>
      )}
    </div>
  );
};
