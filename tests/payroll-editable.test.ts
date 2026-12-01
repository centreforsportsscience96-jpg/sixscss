import { describe, it, beforeEach } from 'node:test';
import assert from 'node:assert';
import {
  canUserEditPayslip,
  saveEmployeePayrollInfo,
  saveMonthlySalaryData,
  saveAttendanceAdjustment,
  clearAttendanceAdjustment,
  resolveStaffPayslip,
  isPayrollMonthPublished,
  setPayrollMonthPublished,
} from '../src/lib/payrollService';

// Polyfill minimal localStorage for Node test environment
const store: Record<string, string> = {};
(globalThis as any).localStorage = {
  getItem: (k: string) => (k in store ? store[k] : null),
  setItem: (k: string, v: string) => { store[k] = String(v); },
  removeItem: (k: string) => { delete store[k]; },
  clear: () => { Object.keys(store).forEach(k => delete store[k]); },
};

describe('Payroll Editable Controls (Legacy PHP Parity)', () => {
  beforeEach(() => {
    (globalThis as any).localStorage.clear();
  });

  it('grants edit access to IT Support, Super Admin, and authorized payroll managers', () => {
    assert.strictEqual(canUserEditPayslip('IT Support', 'itsupport@css.com'), true);
    assert.strictEqual(canUserEditPayslip('Super Admin', 'super@css.com'), true);
    assert.strictEqual(canUserEditPayslip('Admin', 'rahul@css.com'), true);
    assert.strictEqual(canUserEditPayslip('Admin', 'admin@css.com'), false);
    assert.strictEqual(canUserEditPayslip('Specialist', 'sp@gmail.com'), false);
  });

  it('keeps Employee Info & Bank Details sticky across months while Monthly Salary & PT stay scoped per month', () => {
    const staff = {
      id: 3,
      staff_id: 'CSS-STF-5664',
      name: 'Rahul A S',
      email: 'rahulas0431@gmail.com',
      role: 'Specialist',
      department: 'Physiotherapy & Rehabilitation',
    };

    saveEmployeePayrollInfo('rahulas0431@gmail.com', {
      employee_number: 'CSS-EMP-999',
      function_dept: 'Sports Biomechanics',
      designation: 'Senior Specialist',
      location: 'BLR-MAIN',
      tax_regime: 'New Tax Regime',
      tds_amount: 1500,
      bank_name: 'ICICI Bank',
      account_number: '123456789012',
      ifsc_code: 'ICIC0000123',
    });

    saveMonthlySalaryData('rahulas0431@gmail.com', '2026-11', {
      monthly_salary: 80000,
      allowances: 5000,
      deduct_pt: true,
    });

    saveMonthlySalaryData('rahulas0431@gmail.com', '2026-12', {
      monthly_salary: 90000,
      allowances: 0,
      deduct_pt: false,
    });

    const nov = resolveStaffPayslip(staff, '2026-11');
    assert.strictEqual(nov.employee_number, 'CSS-EMP-999');
    assert.strictEqual(nov.bank_name, 'ICICI Bank');
    assert.strictEqual(nov.basicPay, 80000);
    assert.strictEqual(nov.professionalTax, 200);
    assert.strictEqual(nov.tds, 1500);
    assert.strictEqual(nov.totalDeductions, 1700);
    assert.strictEqual(nov.netPay, 83300);

    const dec = resolveStaffPayslip(staff, '2026-12');
    assert.strictEqual(dec.employee_number, 'CSS-EMP-999');
    assert.strictEqual(dec.bank_name, 'ICICI Bank');
    assert.strictEqual(dec.basicPay, 90000);
    assert.strictEqual(dec.professionalTax, 0);
    assert.strictEqual(dec.tds, 1500);
    assert.strictEqual(dec.netPay, 88500);
  });

  it('recalculates leave deduction when Attendance is overridden and restores on Clear Override', () => {
    const staff = {
      id: 3,
      staff_id: 'CSS-STF-5664',
      name: 'Rahul A S',
      email: 'rahulas0431@gmail.com',
      role: 'Specialist',
      department: 'Physiotherapy',
    };

    saveMonthlySalaryData('rahulas0431@gmail.com', '2026-11', {
      monthly_salary: 60000,
      allowances: 0,
      deduct_pt: true,
    });

    saveAttendanceAdjustment('rahulas0431@gmail.com', '2026-11', {
      present_days: 27,
      absent_days: 3,
      paid_leave_days: 0,
      note: 'Unpaid leave adjustment',
    });

    // November has 30 days -> 60000 / 30 = 2000/day * 3 absent days = 6000 deduction
    const adjusted = resolveStaffPayslip(staff, '2026-11');
    assert.strictEqual(adjusted.isAdjusted, true);
    assert.strictEqual(adjusted.present_days, 27);
    assert.strictEqual(adjusted.deduction_days, 3);
    assert.strictEqual(adjusted.leaveDeduction, 6000);
    assert.strictEqual(adjusted.totalDeductions, 6200);
    assert.strictEqual(adjusted.netPay, 53800);

    clearAttendanceAdjustment('rahulas0431@gmail.com', '2026-11');
    const cleared = resolveStaffPayslip(staff, '2026-11');
    assert.strictEqual(cleared.isAdjusted, false);
    assert.strictEqual(cleared.leaveDeduction, 0);
    assert.strictEqual(cleared.netPay, 59800);
  });

  it('persists payroll publish status per month', () => {
    assert.strictEqual(isPayrollMonthPublished('2026-11'), true);
    setPayrollMonthPublished('2026-11', false);
    assert.strictEqual(isPayrollMonthPublished('2026-11'), false);
    setPayrollMonthPublished('2026-11', true);
    assert.strictEqual(isPayrollMonthPublished('2026-11'), true);
  });
});
