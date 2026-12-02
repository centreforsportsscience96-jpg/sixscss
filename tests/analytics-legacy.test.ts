import assert from 'node:assert/strict';
import test from 'node:test';
import {
  buildPatientAnalyticsCsv,
  computeExecutiveAnalytics,
  computePatientAnalytics,
  resolveAnalyticsRange,
} from '../src/lib/analyticsService';

test('resolveAnalyticsRange handles last7, last30, today, and validates custom ranges', () => {
  assert.deepEqual(resolveAnalyticsRange('today', undefined, undefined, '2026-12-02'), {
    from: '2026-12-02',
    to: '2026-12-02',
  });
  assert.deepEqual(resolveAnalyticsRange('last7', undefined, undefined, '2026-12-02'), {
    from: '2026-11-26',
    to: '2026-12-02',
  });
  assert.deepEqual(resolveAnalyticsRange('last30', undefined, undefined, '2026-12-02'), {
    from: '2026-11-03',
    to: '2026-12-02',
  });
  assert.equal(resolveAnalyticsRange('custom', '2026-12-10', '2026-12-01'), null);
  assert.deepEqual(resolveAnalyticsRange('custom', '2026-11-01', '2026-11-30'), {
    from: '2026-11-01',
    to: '2026-11-30',
  });
});

test('computePatientAnalytics aggregates 8 summary KPIs and CSV export accurately', () => {
  const registrations = [
    {
      id: 1,
      full_name: 'Arjun Nair',
      reg_date: '2026-11-28',
      billing_category: 'DYES',
      referred_to_department: 'Physiotherapy',
    },
    {
      id: 2,
      full_name: 'Meera Rao',
      reg_date: '2026-11-29',
      vip_flag: true,
      sport_type: 'Badminton',
    },
    {
      id: 3,
      full_name: 'Rohan Das',
      reg_date: '2026-12-01',
      billing_category: 'Paid',
      sport_type: 'Swimming',
    },
    {
      id: 4,
      full_name: 'Migrated Legacy',
      reg_date: '2026-11-28',
      project_id: 99,
    },
  ];

  const invoices = [
    {
      id: 101,
      registration_id: 1,
      total_amount: 0,
      paid_amount: 0,
      payment_status: 'Paid',
      service_name: 'Sports Physiotherapy',
      invoice_date: '2026-11-28',
    },
    {
      id: 102,
      registration_id: 3,
      total_amount: 4500,
      paid_amount: 4500,
      payment_status: 'Paid',
      service_name: 'Strength Evaluation',
      invoice_date: '2026-12-01',
    },
  ];

  const patientPackages = [
    {
      id: 11,
      registration_id: 3,
      package_name: '10-Session Rehab Pack',
      package_amount: 12000,
      total_sessions: 10,
      completed_sessions: 3,
      remaining_sessions: 7,
    },
  ];

  const { patients, summary } = computePatientAnalytics({
    registrations,
    invoices,
    patientPackages,
    from: '2026-11-26',
    to: '2026-12-02',
  });

  assert.equal(patients.length, 3);
  assert.equal(summary.total_patients, 3);
  assert.equal(summary.dyes_count, 1);
  assert.equal(summary.vip_count, 1);
  assert.equal(summary.paid_count, 1);
  assert.equal(summary.total_revenue, 4500);
  assert.equal(summary.package_enrollments, 1);
  assert.equal(summary.revenue_from_packages, 12000);
  assert.equal(summary.average_payment_per_patient, 1500);

  const csv = buildPatientAnalyticsCsv(patients);
  assert.match(csv, /Reg Date,Patient,Client Type/);
  assert.match(csv, /Rohan Das/);
  assert.match(csv, /4500\.00/);
});

test('computeExecutiveAnalytics filters throughput, medical load, and revenue by range', () => {
  const result = computeExecutiveAnalytics({
    registrations: [
      {
        id: 1,
        reg_date: '2026-12-01',
        sport_type: 'Athletics',
        allotted_department_id: 1,
        allotted_staff_id: 2,
        appointment_status: 'Pending',
        referred_by: 'Coach',
      },
      {
        id: 2,
        reg_date: '2026-10-01',
        sport_type: 'Swimming',
        allotted_department_id: 2,
      },
    ],
    sessions: [
      {
        id: 10,
        scheduled_date: '2026-12-01',
        department_id: 1,
        status: 'Completed',
      },
    ],
    invoices: [
      {
        id: 201,
        department_id: 1,
        staff_id: 2,
        paid_amount: 3000,
        payment_status: 'Paid',
        invoice_date: '2026-12-01',
      },
    ],
    departments: [{ id: 1, name: 'Physiotherapy' }, { id: 2, name: 'S&C' }],
    staff: [{ id: 2, full_name: 'Dr. Kavita Iyer' }],
    inventoryItems: [{ remaining_quantity: 0 }, { remaining_quantity: 5 }],
    from: '2026-11-26',
    to: '2026-12-02',
    deptId: 0,
    sportFilter: 'All',
  });

  assert.equal(result.throughput, 1);
  assert.equal(result.activeMedicalLoad, 1);
  assert.equal(result.stockOutAlerts, 1);
  assert.equal(result.specRevenue[0].revenue, 3000);
  assert.equal(result.deptRevenue[0].department, 'Physiotherapy');
});
