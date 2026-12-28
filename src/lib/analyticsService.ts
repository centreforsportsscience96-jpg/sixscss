import { deptSessionDefaultDurationMinutes } from './departmentHelpers';
import { parseTimeToMinutes, sessionStatus } from './schedulingRules';

export type PatientDateFilter = 'last7' | 'last30' | 'custom';
export type ExecutiveDateFilter = 'today' | '7days' | '30days' | 'custom';
export type PatientClientType = 'DYES' | 'VIP' | 'Paid';

export interface PatientAnalyticsRow {
  registration_id: number | string;
  reg_date: string;
  name: string;
  sport_type?: string;
  service_name: string;
  client_type: PatientClientType;
  package_name: string | null;
  package_amount: number;
  payment_total: number;
  payment_date: string | null;
  payment_status: 'Paid' | 'Partial' | 'Unpaid';
  invoices: PatientPaymentItem[];
  package_details: {
    package_name: string;
    package_amount: number;
    total_sessions: number;
    completed_sessions: number;
    remaining_sessions: number;
    start_date?: string | null;
    end_date?: string | null;
  } | null;
}

export interface PatientPaymentItem {
  id: number | string;
  invoice_id: string;
  payment_date: string;
  amount: number;
  mode: string;
  status: string;
  service: string;
}

export interface PatientAnalyticsSummary {
  total_patients: number;
  dyes_count: number;
  paid_count: number;
  vip_count: number;
  total_revenue: number;
  revenue_by_service: Array<{ service: string; amount: number }>;
  revenue_from_packages: number;
  package_enrollments: number;
  average_payment_per_patient: number;
}

function toIsoDate(raw?: string | null): string {
  if (!raw) return '';
  const trimmed = String(raw).trim();
  if (/^\d{4}-\d{2}-\d{2}/.test(trimmed)) {
    return trimmed.slice(0, 10);
  }
  const parsed = new Date(trimmed);
  if (Number.isNaN(parsed.getTime())) return '';
  return parsed.toISOString().slice(0, 10);
}

function shiftDays(isoDate: string, deltaDays: number): string {
  const [y, m, d] = isoDate.split('-').map(Number);
  const dt = new Date(Date.UTC(y, m - 1, d));
  dt.setUTCDate(dt.getUTCDate() + deltaDays);
  return dt.toISOString().slice(0, 10);
}

export function resolveAnalyticsRange(
  filter: PatientDateFilter | ExecutiveDateFilter,
  customFrom?: string,
  customTo?: string,
  todayIso: string = new Date().toISOString().slice(0, 10)
): { from: string; to: string } | null {
  if (filter === 'today') {
    return { from: todayIso, to: todayIso };
  }
  if (filter === 'last7' || filter === '7days') {
    return { from: shiftDays(todayIso, -6), to: todayIso };
  }
  if (filter === 'last30' || filter === '30days') {
    return { from: shiftDays(todayIso, -29), to: todayIso };
  }
  if (filter === 'custom') {
    const from = toIsoDate(customFrom);
    const to = toIsoDate(customTo);
    if (!from || !to || from > to) return null;
    return { from, to };
  }
  return null;
}

export function detectPatientClientType(reg: any): PatientClientType {
  if (reg?.vip_flag) return 'VIP';
  if (reg?.dyes_flag) return 'DYES';
  const cat = String(reg?.billing_category || reg?.athlete_type || reg?.category || '').toUpperCase();
  if (cat.includes('VIP')) return 'VIP';
  if (cat.includes('DYES')) return 'DYES';
  return 'Paid';
}

export function formatMoneyInr(value: number): string {
  const amount = Number.isFinite(value) ? value : 0;
  return `₹${amount.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}

export function formatShortDate(isoDate?: string | null): string {
  if (!isoDate) return '—';
  const clean = toIsoDate(isoDate);
  if (!clean) return String(isoDate);
  const [y, m, d] = clean.split('-').map(Number);
  const dt = new Date(Date.UTC(y, m - 1, d));
  return dt.toLocaleDateString('en-IN', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    timeZone: 'UTC',
  });
}

function extractServiceNames(inv: any, reg: any): string {
  if (Array.isArray(inv?.items) && inv.items.length > 0) {
    const labels = inv.items
      .map((item: any) => String(item?.description || item?.name || '').trim())
      .filter(Boolean);
    if (labels.length > 0) return labels.join(', ');
  }
  const candidate =
    inv?.service_name ||
    inv?.description ||
    reg?.referred_to_department ||
    reg?.department_name ||
    reg?.sport_type ||
    '';
  return String(candidate).trim() || '—';
}

export function computePatientAnalytics(params: {
  registrations: any[];
  invoices: any[];
  patientPackages: any[];
  from: string;
  to: string;
}): { patients: PatientAnalyticsRow[]; summary: PatientAnalyticsSummary } {
  const { registrations, invoices, patientPackages, from, to } = params;

  const filteredRegs = registrations
    .filter((r) => {
      if (r?.project_id) return false;
      const d = toIsoDate(r?.reg_date || r?.created_at || r?.preferred_date);
      return Boolean(d && d >= from && d <= to);
    })
    .sort((a, b) => {
      const da = toIsoDate(a?.reg_date || a?.created_at || a?.preferred_date);
      const db = toIsoDate(b?.reg_date || b?.created_at || b?.preferred_date);
      return da.localeCompare(db) || Number(a?.id || 0) - Number(b?.id || 0);
    });

  const patients: PatientAnalyticsRow[] = filteredRegs.map((reg) => {
    const regId = reg.id;
    const regName = String(reg.full_name || 'Patient').trim();

    const matchedPackages = patientPackages
      .filter(
        (p) =>
          String(p?.registration_id ?? p?.athlete_id ?? '') === String(regId) ||
          (p?.athlete_name && String(p.athlete_name).trim().toLowerCase() === regName.toLowerCase())
      )
      .sort((a, b) => Number(b?.id || 0) - Number(a?.id || 0));

    const latestPkg = matchedPackages[0] || null;
    const packageName = latestPkg
      ? String(latestPkg.custom_package_name || latestPkg.package_name || 'Package').trim()
      : null;
    const packageAmount = latestPkg
      ? Number(latestPkg.package_amount ?? latestPkg.total_fee ?? latestPkg.amount ?? 0)
      : 0;

    const matchedInvoices = invoices.filter(
      (inv) =>
        String(inv?.registration_id ?? inv?.athlete_id ?? '') === String(regId) ||
        (inv?.athlete_name &&
          String(inv.athlete_name).trim().toLowerCase() === regName.toLowerCase())
    );

    let paymentTotal = matchedInvoices.reduce((sum, inv) => {
      const paid = Number(inv?.paid_amount ?? inv?.amount_paid ?? 0);
      const finalAmt = Number(inv?.final_amount ?? inv?.total_amount ?? 0);
      const status = String(inv?.payment_status || inv?.status || '').toLowerCase();
      if (paid > 0) return sum + paid;
      if (status === 'paid' && finalAmt > 0) return sum + finalAmt;
      return sum;
    }, 0);

    if (paymentTotal === 0 && Number(reg?.amount_paid || 0) > 0) {
      paymentTotal = Number(reg.amount_paid);
    }

    const latestInv = matchedInvoices[0] || null;
    const paymentDate = latestInv
      ? toIsoDate(latestInv.payment_date || latestInv.invoice_date || latestInv.created_at)
      : null;

    const invoiceItems: PatientPaymentItem[] = matchedInvoices.map((inv, idx) => {
      const amt = Number(inv?.paid_amount ?? inv?.final_amount ?? inv?.total_amount ?? 0);
      const st = String(inv?.payment_status || inv?.status || (amt > 0 ? 'Paid' : 'Pending'));
      return {
        id: inv?.id ?? idx,
        invoice_id: String(inv?.invoice_number || inv?.invoice_id || `INV-${inv?.id ?? idx + 1}`),
        payment_date: toIsoDate(inv?.payment_date || inv?.invoice_date || inv?.created_at),
        amount: amt,
        mode: String(inv?.payment_mode || inv?.payment_method || ''),
        status: st,
        service: extractServiceNames(inv, reg),
      };
    });

    const totalSessions = Number(latestPkg?.total_sessions ?? 0);
    const remainingSessions = Number(
      latestPkg?.remaining_sessions ?? Math.max(0, totalSessions - Number(latestPkg?.completed_sessions ?? 0))
    );
    const completedSessions = Number(
      latestPkg?.completed_sessions ?? Math.max(0, totalSessions - remainingSessions)
    );

    const paymentStatus: 'Paid' | 'Partial' | 'Unpaid' =
      paymentTotal > 0 ? 'Paid' : matchedInvoices.some((i) => Number(i?.paid_amount || 0) > 0) ? 'Partial' : 'Unpaid';

    return {
      registration_id: regId,
      reg_date: toIsoDate(reg?.reg_date || reg?.created_at || reg?.preferred_date),
      name: regName,
      sport_type: reg?.sport_type,
      service_name: extractServiceNames(latestInv, reg),
      client_type: detectPatientClientType(reg),
      package_name: packageName,
      package_amount: packageAmount,
      payment_total: paymentTotal,
      payment_date: paymentDate,
      payment_status: paymentStatus,
      invoices: invoiceItems,
      package_details: latestPkg
        ? {
            package_name: packageName || 'Package',
            package_amount: packageAmount,
            total_sessions: totalSessions,
            completed_sessions: completedSessions,
            remaining_sessions: remainingSessions,
            start_date: latestPkg.package_start_date || latestPkg.start_date || null,
            end_date: latestPkg.package_end_date || latestPkg.end_date || null,
          }
        : null,
    };
  });

  let dyesCount = 0;
  let paidCount = 0;
  let vipCount = 0;
  let totalRevenue = 0;
  let revenueFromPackages = 0;
  let packageEnrollments = 0;
  const serviceTotals = new Map<string, number>();

  for (const p of patients) {
    if (p.client_type === 'DYES') dyesCount += 1;
    else if (p.client_type === 'VIP') vipCount += 1;
    else paidCount += 1;

    totalRevenue += p.payment_total;
    const svc = p.service_name || '—';
    serviceTotals.set(svc, (serviceTotals.get(svc) || 0) + p.payment_total);

    if (p.package_name) {
      packageEnrollments += 1;
      revenueFromPackages += p.package_amount;
    }
  }

  const revenueByService = Array.from(serviceTotals.entries())
    .map(([service, amount]) => ({ service, amount }))
    .sort((a, b) => b.amount - a.amount);

  return {
    patients,
    summary: {
      total_patients: patients.length,
      dyes_count: dyesCount,
      paid_count: paidCount,
      vip_count: vipCount,
      total_revenue: totalRevenue,
      revenue_by_service: revenueByService,
      revenue_from_packages: revenueFromPackages,
      package_enrollments: packageEnrollments,
      average_payment_per_patient: patients.length > 0 ? totalRevenue / patients.length : 0,
    },
  };
}

export function buildPatientAnalyticsCsv(patients: PatientAnalyticsRow[]): string {
  const headers = [
    'Reg Date',
    'Patient',
    'Client Type',
    'Service',
    'Package',
    'Payment Total (INR)',
    'Payment Status',
  ];
  const escape = (val: unknown) => {
    const str = String(val ?? '');
    if (str.includes(',') || str.includes('"') || str.includes('\n')) {
      return `"${str.replace(/"/g, '""')}"`;
    }
    return str;
  };
  const rows = patients.map((p) =>
    [
      p.reg_date,
      p.name,
      p.client_type,
      p.service_name,
      p.package_name || '',
      p.payment_total.toFixed(2),
      p.payment_status,
    ]
      .map(escape)
      .join(',')
  );
  return [headers.join(','), ...rows].join('\n');
}

export function computeExecutiveAnalytics(params: {
  registrations: any[];
  sessions: any[];
  invoices: any[];
  departments: Array<{ id: number; name: string }>;
  staff: Array<{ id?: number; staff_id?: number; full_name?: string; name?: string }>;
  inventoryItems: any[];
  from: string;
  to: string;
  deptId: number;
  sportFilter: string;
}) {
  const {
    registrations,
    sessions,
    invoices,
    departments,
    staff,
    inventoryItems,
    from,
    to,
    deptId,
    sportFilter,
  } = params;

  const filteredRegs = registrations.filter((r) => {
    const d = toIsoDate(r?.reg_date || r?.created_at || r?.preferred_date);
    if (!d || d < from || d > to) return false;
    if (sportFilter !== 'All' && String(r?.sport_type || '') !== sportFilter) return false;
    if (deptId > 0 && Number(r?.allotted_department_id || 0) !== deptId) return false;
    return true;
  });

  const filteredSessions = sessions.filter((s) => {
    const d = toIsoDate(s?.scheduled_date || s?.created_at);
    if (!d || d < from || d > to) return false;
    if (deptId > 0 && Number(s?.department_id || 0) !== deptId) return false;
    return true;
  });

  // Nobody marks sessions as completed, so this is the planned length of the sessions that are over
  const sessionsOver = filteredSessions
    .map((s) => ({ ...s, department_name: departments.find((d) => d.id === Number(s?.department_id || 0))?.name || s?.department_name }))
    .filter((s) => sessionStatus(s) === 'over');
  const avgClinicalMinutes =
    sessionsOver.length > 0
      ? Math.round(
          sessionsOver.reduce((sum, s) => {
            const planned = parseTimeToMinutes(String(s.end_time || '')) - parseTimeToMinutes(String(s.scheduled_time || ''));
            return sum + (s.end_time && planned > 0 ? planned : deptSessionDefaultDurationMinutes(s.department_name));
          }, 0) / sessionsOver.length
        )
      : 0;

  const activeMedicalLoad = registrations.filter((r) => {
    const deptName = String(r?.department_name || r?.referred_to_department || '').toLowerCase();
    const deptObj = departments.find((d) => d.id === Number(r?.allotted_department_id || 0));
    const resolvedName = (deptObj?.name || deptName).toLowerCase();
    const isPhysioOrRehab = resolvedName.includes('physio') || resolvedName.includes('rehab');
    const st = String(r?.appointment_status || '').toLowerCase();
    return isPhysioOrRehab && st !== 'completed' && st !== 'cancelled';
  }).length;

  const stockOutAlerts = inventoryItems.filter(
    (item) => Number(item?.remaining_quantity ?? item?.quantity ?? 1) <= 0
  ).length;

  // Departmental workload
  const workloadMap = new Map<string, number>();
  filteredSessions.forEach((s) => {
    const dName =
      departments.find((d) => d.id === Number(s?.department_id))?.name ||
      s?.department_name ||
      'General';
    workloadMap.set(dName, (workloadMap.get(dName) || 0) + 1);
  });
  const deptWorkload = Array.from(workloadMap.entries()).map(([name, count]) => ({
    name,
    count,
  }));

  // Revenue by department & specialist
  const paidInvoices = invoices.filter((inv) => {
    const d = toIsoDate(inv?.invoice_date || inv?.created_at);
    if (!d || d < from || d > to) return false;
    const st = String(inv?.payment_status || inv?.status || '').toLowerCase();
    return st === 'paid' || Number(inv?.paid_amount || 0) > 0;
  });

  const deptRevMap = new Map<string, number>();
  const specRevMap = new Map<string, number>();
  paidInvoices.forEach((inv) => {
    const amt = Number(inv?.paid_amount ?? inv?.final_amount ?? inv?.total_amount ?? 0);
    const dName =
      departments.find((d) => d.id === Number(inv?.department_id))?.name ||
      inv?.department_name ||
      'Clinical Services';
    deptRevMap.set(dName, (deptRevMap.get(dName) || 0) + amt);

    const sObj = staff.find(
      (s) => Number(s?.id ?? s?.staff_id ?? 0) === Number(inv?.staff_id || 0)
    );
    const sName = sObj?.full_name || sObj?.name || inv?.specialist_name || 'Unassigned';
    specRevMap.set(sName, (specRevMap.get(sName) || 0) + amt);
  });

  const deptRevenue = Array.from(deptRevMap.entries())
    .map(([department, revenue]) => ({ department, revenue }))
    .sort((a, b) => b.revenue - a.revenue);

  const specRevenue = Array.from(specRevMap.entries())
    .map(([full_name, revenue]) => ({ full_name, revenue }))
    .sort((a, b) => b.revenue - a.revenue);

  // Staff throughput vs revenue
  const staffMap = new Map<string, { full_name: string; throughput: number; revenue: number }>();
  filteredRegs.forEach((r) => {
    const sId = Number(r?.allotted_staff_id || r?.counsellor_staff_id || 0);
    const sObj = staff.find((s) => Number(s?.id ?? s?.staff_id ?? 0) === sId);
    const sName = sObj?.full_name || r?.specialist_name || '';
    if (!sName) return;
    const prev = staffMap.get(sName) || { full_name: sName, throughput: 0, revenue: 0 };
    prev.throughput += 1;
    staffMap.set(sName, prev);
  });
  specRevenue.forEach((sr) => {
    if (sr.full_name === 'Unassigned') return;
    const prev = staffMap.get(sr.full_name) || {
      full_name: sr.full_name,
      throughput: 0,
      revenue: 0,
    };
    prev.revenue += sr.revenue;
    staffMap.set(sr.full_name, prev);
  });
  const staffEfficiency = Array.from(staffMap.values()).sort(
    (a, b) => b.throughput - a.throughput
  );

  // Referral source breakdown
  const refMap = new Map<string, number>();
  filteredRegs.forEach((r) => {
    const src = String(r?.referred_by || '').trim() || 'Direct';
    refMap.set(src, (refMap.get(src) || 0) + 1);
  });
  const referralSources = Array.from(refMap.entries())
    .map(([source, count]) => ({ source, count }))
    .sort((a, b) => b.count - a.count);

  const sportsList = Array.from(
    new Set(
      registrations
        .map((r) => String(r?.sport_type || '').trim())
        .filter(Boolean)
    )
  ).sort();

  return {
    throughput: filteredRegs.length,
    avgClinicalMinutes,
    activeMedicalLoad,
    stockOutAlerts,
    deptWorkload,
    deptRevenue,
    specRevenue,
    staffEfficiency,
    referralSources,
    sportsList,
  };
}
