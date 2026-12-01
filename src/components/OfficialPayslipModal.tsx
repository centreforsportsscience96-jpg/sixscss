import React, { useState, useEffect } from 'react';
import { X, Printer, ArrowLeft } from 'lucide-react';
import { SIXS_LOGO_BASE64 } from '../assets/sixsLogo';
import {
  normalizeStaffKey,
  getCalendarDaysInMonth,
  saveEmployeePayrollInfo,
  saveMonthlySalaryData,
  saveAttendanceAdjustment,
  clearAttendanceAdjustment,
  getAttendanceAdjustment,
} from '../lib/payrollService';

export interface OfficialPayslipData {
  staffKey?: string;
  name: string;
  employee_number?: string;
  function_dept?: string;
  designation?: string;
  location?: string;
  bank_name?: string;
  account_number?: string;
  ifsc_code?: string;
  date_of_joining?: string;
  tax_regime?: string;
  aadhaar_no?: string;
  pan_no?: string;
  present_days?: number;
  paid_leave_days?: number;
  absent_days?: number;
  deduction_days?: number;
  isAdjusted?: boolean;
  adjustmentNote?: string;
  basicPay: number;
  allowances?: number;
  deductPT?: boolean;
  professionalTax: number;
  tds: number;
  leaveDeduction: number;
  totalDeductions: number;
  netPay: number;
  month: string;
}

interface OfficialPayslipModalProps {
  payslip: OfficialPayslipData;
  canEdit?: boolean;
  onPayslipUpdated?: (updated: OfficialPayslipData) => void;
  onClose: () => void;
}

export function numberToWords(num: number): string {
  const absNum = Math.abs(Math.round(num));
  if (absNum === 0) return 'Zero Only';
  const a = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
  const b = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

  function inWords(n: number): string {
    if (n < 20) return a[n];
    if (n < 100) return b[Math.floor(n / 10)] + (n % 10 !== 0 ? ' ' + a[n % 10] : '');
    if (n < 1000) return a[Math.floor(n / 100)] + ' Hundred' + (n % 100 !== 0 ? ' and ' + inWords(n % 100) : '');
    if (n < 100000) return inWords(Math.floor(n / 1000)) + ' Thousand' + (n % 1000 !== 0 ? ' ' + inWords(n % 1000) : '');
    if (n < 10000000) return inWords(Math.floor(n / 100000)) + ' Lakh' + (n % 100000 !== 0 ? ' ' + inWords(n % 100000) : '');
    return inWords(Math.floor(n / 10000000)) + ' Crore' + (n % 10000000 !== 0 ? ' ' + inWords(n % 10000000) : '');
  }

  return (num < 0 ? 'Minus ' : '') + inWords(absNum) + ' Only';
}

function recalculateTotals(data: OfficialPayslipData): OfficialPayslipData {
  const calendarDays = getCalendarDaysInMonth(data.month);
  const dailyRate = calendarDays > 0 ? data.basicPay / calendarDays : 0;
  const dedDays = data.deduction_days ?? data.absent_days ?? 0;
  const leaveDeduction = Number((dailyRate * dedDays).toFixed(2));
  const ptAmount = (data.deductPT ?? data.professionalTax > 0) ? 200 : 0;
  const tdsAmount = Number(data.tds || 0);
  const totalDeductions = Number((ptAmount + tdsAmount + leaveDeduction).toFixed(2));
  const netPay = Number(((data.basicPay || 0) + (data.allowances || 0) - totalDeductions).toFixed(2));
  return {
    ...data,
    professionalTax: ptAmount,
    leaveDeduction,
    totalDeductions,
    netPay,
  };
}

export const OfficialPayslipModal: React.FC<OfficialPayslipModalProps> = ({
  payslip,
  canEdit = false,
  onPayslipUpdated,
  onClose,
}) => {
  const [livePayslip, setLivePayslip] = useState<OfficialPayslipData>(payslip);
  const [tdsInput, setTdsInput] = useState<string>(Number(payslip.tds || 0).toFixed(2));
  const [toast, setToast] = useState<{ msg: string; ok: boolean } | null>(null);

  // Sub-modals state
  const [showEmpModal, setShowEmpModal] = useState(false);
  const [empForm, setEmpForm] = useState({
    employee_number: payslip.employee_number || '',
    function_dept: payslip.function_dept || '',
    designation: payslip.designation || '',
    location: payslip.location || '',
    tax_regime: payslip.tax_regime || 'Regular Tax Regime',
  });

  const [showBankModal, setShowBankModal] = useState(false);
  const [bankForm, setBankForm] = useState({
    bank_name: payslip.bank_name || '',
    account_number: payslip.account_number || '',
    ifsc_code: payslip.ifsc_code || '',
    monthly_salary: String(payslip.basicPay ?? 0),
    allowances: String(payslip.allowances ?? 0),
  });

  const [showAttModal, setShowAttModal] = useState(false);
  const [attForm, setAttForm] = useState({
    present_days: '',
    absent_days: '',
    paid_leave_days: '',
    note: '',
  });

  useEffect(() => {
    setLivePayslip(payslip);
    setTdsInput(Number(payslip.tds || 0).toFixed(2));
  }, [payslip]);

  const staffKey = normalizeStaffKey({
    staffKey: livePayslip.staffKey,
    staff_id: livePayslip.employee_number,
    name: livePayslip.name,
  });

  const showToast = (msg: string, ok = true) => {
    setToast({ msg, ok });
    setTimeout(() => {
      setToast((prev) => (prev?.msg === msg ? null : prev));
    }, 2600);
  };

  const applyAndNotify = (nextData: OfficialPayslipData) => {
    const recalculated = recalculateTotals(nextData);
    setLivePayslip(recalculated);
    onPayslipUpdated?.(recalculated);
  };

  // 1. Toggle PT (₹200) per month
  const handleTogglePT = (checked: boolean) => {
    saveMonthlySalaryData(staffKey, livePayslip.month, { deduct_pt: checked });
    applyAndNotify({
      ...livePayslip,
      deductPT: checked,
      professionalTax: checked ? 200 : 0,
    });
    showToast('PT setting saved', true);
  };

  // 2. Save TDS (sticky per employee)
  const handleSaveTds = () => {
    const parsed = Math.max(0, parseFloat(tdsInput) || 0);
    setTdsInput(parsed.toFixed(2));
    saveEmployeePayrollInfo(staffKey, { tds_amount: parsed });
    applyAndNotify({
      ...livePayslip,
      tds: parsed,
    });
    showToast('TDS saved', true);
  };

  // 3. Employee Info Modal handlers
  const openEmpModal = () => {
    setEmpForm({
      employee_number: livePayslip.employee_number || '',
      function_dept: livePayslip.function_dept || '',
      designation: livePayslip.designation || '',
      location: livePayslip.location || '',
      tax_regime: livePayslip.tax_regime || 'Regular Tax Regime',
    });
    setShowEmpModal(true);
  };

  const handleSaveEmpInfo = (e: React.FormEvent) => {
    e.preventDefault();
    const cleaned = {
      employee_number: empForm.employee_number.trim(),
      function_dept: empForm.function_dept.trim(),
      designation: empForm.designation.trim(),
      location: empForm.location.trim(),
      tax_regime: empForm.tax_regime,
    };
    saveEmployeePayrollInfo(staffKey, cleaned);
    applyAndNotify({
      ...livePayslip,
      ...cleaned,
    });
    setShowEmpModal(false);
    showToast('Employee info saved', true);
  };

  // 4. Bank & Basic Pay Modal handlers
  const openBankModal = () => {
    setBankForm({
      bank_name: livePayslip.bank_name || '',
      account_number: livePayslip.account_number || '',
      ifsc_code: livePayslip.ifsc_code || '',
      monthly_salary: String(livePayslip.basicPay ?? 0),
      allowances: String(livePayslip.allowances ?? 0),
    });
    setShowBankModal(true);
  };

  const handleSaveBankDetails = (e: React.FormEvent) => {
    e.preventDefault();
    const bank_name = bankForm.bank_name.trim();
    const account_number = bankForm.account_number.trim();
    const ifsc_code = bankForm.ifsc_code.trim().toUpperCase();
    const monthly_salary = Math.max(0, parseFloat(bankForm.monthly_salary) || 0);
    const allowances = Math.max(0, parseFloat(bankForm.allowances) || 0);

    if (!bank_name || !account_number) {
      showToast('Bank name and account number are required', false);
      return;
    }

    saveEmployeePayrollInfo(staffKey, { bank_name, account_number, ifsc_code });
    saveMonthlySalaryData(staffKey, livePayslip.month, { monthly_salary, allowances });

    applyAndNotify({
      ...livePayslip,
      bank_name,
      account_number,
      ifsc_code,
      basicPay: monthly_salary,
      allowances,
    });
    setShowBankModal(false);
    showToast('Bank and salary details saved', true);
  };

  // 5. Adjust Attendance Modal handlers
  const openAttModal = () => {
    const existing = getAttendanceAdjustment(staffKey, livePayslip.month);
    setAttForm({
      present_days: existing?.present_days !== null && existing?.present_days !== undefined ? String(existing.present_days) : '',
      absent_days: existing?.absent_days !== null && existing?.absent_days !== undefined ? String(existing.absent_days) : '',
      paid_leave_days: existing?.paid_leave_days !== null && existing?.paid_leave_days !== undefined ? String(existing.paid_leave_days) : '',
      note: existing?.note || '',
    });
    setShowAttModal(true);
  };

  const handleSaveAttendance = (e: React.FormEvent) => {
    e.preventDefault();
    const present = attForm.present_days !== '' ? parseFloat(attForm.present_days) : null;
    const absent = attForm.absent_days !== '' ? parseFloat(attForm.absent_days) : null;
    const paidLeave = attForm.paid_leave_days !== '' ? parseFloat(attForm.paid_leave_days) : null;
    const note = attForm.note.trim();

    saveAttendanceAdjustment(staffKey, livePayslip.month, {
      present_days: present,
      absent_days: absent,
      paid_leave_days: paidLeave,
      note,
    });

    const isAdjusted = present !== null || absent !== null || paidLeave !== null;
    const nextPresent = present !== null ? present : (payslip.present_days ?? 26);
    const nextAbsent = absent !== null ? absent : (payslip.absent_days ?? 0);
    const nextPaidLeave = paidLeave !== null ? paidLeave : (payslip.paid_leave_days ?? 2);

    applyAndNotify({
      ...livePayslip,
      present_days: nextPresent,
      absent_days: nextAbsent,
      deduction_days: nextAbsent,
      paid_leave_days: nextPaidLeave,
      isAdjusted,
      adjustmentNote: note,
    });
    setShowAttModal(false);
    showToast('Attendance override saved', true);
  };

  const handleClearAttendance = () => {
    clearAttendanceAdjustment(staffKey, livePayslip.month);
    applyAndNotify({
      ...livePayslip,
      present_days: 26,
      absent_days: 0,
      deduction_days: 0,
      paid_leave_days: 2,
      isAdjusted: false,
      adjustmentNote: '',
    });
    setShowAttModal(false);
    showToast('Override cleared', true);
  };

  const formattedMonth = livePayslip.month.includes('-')
    ? new Date(livePayslip.month + '-01').toLocaleDateString('en-US', { month: 'long', year: 'numeric' })
    : livePayslip.month;

  const amountInWords = numberToWords(livePayslip.netPay);
  const deductPT = livePayslip.deductPT ?? livePayslip.professionalTax > 0;

  const generatePrintHtml = (): string => {
    return `<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Payslip – ${livePayslip.name}</title>
  <style>
    @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap');
    
    @page { 
      size: A4 portrait; 
      margin: 8mm 12mm; 
    }
    
    * { 
      box-sizing: border-box; 
      margin: 0; 
      padding: 0; 
    }
    
    body { 
      font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; 
      color: #1f2937; 
      background: #ffffff;
      font-size: 11.5px;
      line-height: 1.35;
      -webkit-print-color-adjust: exact !important;
      print-color-adjust: exact !important;
    }
    
    .payslip-container {
      width: 100%;
      max-width: 190mm;
      margin: 0 auto;
      background: #ffffff;
    }
    
    .header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      border-bottom: 2px solid #1f2937;
      padding-bottom: 12px;
      margin-bottom: 12px;
    }
    
    .logo-section {
      display: flex;
      align-items: center;
      gap: 12px;
    }
    
    .logo-img {
      height: 54px;
      width: auto;
      object-fit: contain;
    }
    
    .company-title {
      font-size: 17px;
      font-weight: 800;
      letter-spacing: 0.05em;
      color: #111827;
      text-transform: uppercase;
      line-height: 1.1;
    }
    
    .company-sub {
      font-size: 9px;
      font-weight: 700;
      color: #6b7280;
      text-transform: uppercase;
      letter-spacing: 0.1em;
      margin-top: 2px;
    }
    
    .company-address {
      text-align: right;
      font-size: 10.5px;
      color: #4b5563;
      line-height: 1.3;
    }
    
    .company-address .bold {
      font-weight: 700;
      color: #1f2937;
    }
    
    .title-box {
      text-align: center;
      margin-bottom: 12px;
    }
    
    .title-box h2 {
      font-size: 19px;
      font-weight: 800;
      letter-spacing: 0.12em;
      text-transform: uppercase;
      color: #111827;
      display: inline-block;
      border-bottom: 1px solid #d1d5db;
      padding-bottom: 2px;
      margin-bottom: 2px;
    }
    
    .title-box p {
      font-size: 11px;
      color: #4b5563;
      font-weight: 500;
    }
    
    .staff-name-box {
      background-color: #f9fafb;
      border: 1px solid #e5e7eb;
      border-radius: 6px;
      padding: 7px 10px;
      margin-bottom: 14px;
      text-align: center;
    }
    
    .staff-name-box h3 {
      font-size: 15px;
      font-weight: 800;
      color: #1f2937;
      text-transform: uppercase;
      letter-spacing: 0.05em;
    }
    
    .emp-grid {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 5px 24px;
      font-size: 11px;
      margin-bottom: 14px;
    }
    
    .emp-row {
      display: grid;
      grid-template-columns: 115px 1fr;
      line-height: 1.3;
    }
    
    .emp-row .label {
      font-weight: 600;
      color: #4b5563;
    }
    
    .emp-row .val {
      font-weight: 500;
      color: #111827;
    }
    
    .attendance-row {
      margin-top: 4px;
      padding-top: 4px;
      border-top: 1px solid #e5e7eb;
    }
    
    .salary-table {
      border: 1px solid #1f2937;
      border-radius: 4px;
      overflow: hidden;
      margin-bottom: 12px;
    }
    
    .salary-columns {
      display: flex;
      width: 100%;
    }
    
    .salary-col {
      width: 50%;
      display: flex;
      flex-direction: column;
    }
    
    .salary-col:first-child {
      border-right: 1px solid #1f2937;
    }
    
    .col-header {
      background-color: #f3f4f6;
      border-bottom: 1px solid #1f2937;
      padding: 6px 12px;
      font-weight: 700;
      font-size: 11px;
      text-transform: uppercase;
      color: #1f2937;
      display: flex;
      justify-content: space-between;
    }
    
    .salary-body {
      flex-grow: 1;
      display: flex;
      flex-direction: column;
    }
    
    .salary-row {
      display: flex;
      justify-content: space-between;
      padding: 5.5px 12px;
      font-size: 11px;
      border-bottom: 1px solid #f3f4f6;
    }
    
    .salary-row:last-child {
      border-bottom: none;
    }
    
    .salary-row .label {
      color: #374151;
    }
    
    .salary-row .val {
      font-weight: 600;
      color: #111827;
    }
    
    .col-total {
      background-color: #f9fafb;
      border-top: 1px solid #1f2937;
      padding: 6px 12px;
      font-weight: 700;
      font-size: 11px;
      color: #111827;
      display: flex;
      justify-content: space-between;
    }
    
    .net-amount-row {
      background-color: #eff6ff;
      border-top: 1px solid #1f2937;
      padding: 8px 12px;
      display: flex;
      justify-content: space-between;
      align-items: center;
    }
    
    .net-amount-row .label {
      font-size: 12px;
      font-weight: 800;
      text-transform: uppercase;
      color: #1e3a8a;
    }
    
    .net-amount-row .val {
      font-size: 16px;
      font-weight: 900;
      color: #111827;
    }
    
    .words-box {
      border-left: 4px solid #2563eb;
      background-color: #f9fafb;
      padding: 6px 12px;
      margin-bottom: 20px;
      font-size: 11px;
    }
    
    .words-box .label {
      font-weight: 700;
      color: #4b5563;
      text-transform: uppercase;
      margin-right: 6px;
    }
    
    .words-box .val {
      color: #111827;
      font-style: italic;
      font-weight: 600;
    }
    
    .sign-section {
      display: flex;
      flex-direction: column;
      align-items: flex-end;
      margin-top: 24px;
    }
    
    .sign-box {
      width: 220px;
      text-align: center;
    }
    
    .sign-company {
      font-weight: 700;
      font-size: 10px;
      color: #1f2937;
      text-transform: uppercase;
      margin-bottom: 44px;
    }
    
    .sign-line {
      border-top: 1px solid #9ca3af;
      padding-top: 4px;
      font-size: 10px;
      font-weight: 600;
      color: #4b5563;
    }
    
    .disclaimer {
      width: 100%;
      text-align: center;
      font-size: 9.5px;
      color: #9ca3af;
      margin-top: 24px;
    }
  </style>
</head>
<body>
  <div class="payslip-container">
    <!-- Header -->
    <div class="header">
      <div class="logo-section">
        <img src="${SIXS_LOGO_BASE64}" alt="SIXS Sports & Business Solutions Inc" class="logo-img" />
        <div>
          <h1 class="company-title">SIXS SPORTS</h1>
          <p class="company-sub">Business Solutions Inc</p>
        </div>
      </div>
      <div class="company-address">
        <p class="bold">No. 503, 5th Floor Donata Marvel Apartment</p>
        <p>Gokula Extension, Sundarnagar Mattikere</p>
        <p>Bangalore</p>
        <p style="margin-top: 2px;"><span style="font-weight: 600; color: #374151;">Contact:</span> +91 9731128396 / 9916509206</p>
      </div>
    </div>

    <!-- Title -->
    <div class="title-box">
      <h2>Pay Slip</h2>
      <p>For the Month of <strong style="color: #111827; text-transform: uppercase;">${formattedMonth}</strong></p>
    </div>

    <!-- Staff Name Box -->
    <div class="staff-name-box">
      <h3>${livePayslip.name}</h3>
    </div>

    <!-- Employee Details Grid -->
    <div class="emp-grid">
      <div>
        <div class="emp-row">
          <span class="label">Employee Number:</span>
          <span class="val">${livePayslip.employee_number || '—'}</span>
        </div>
        <div class="emp-row">
          <span class="label">Function:</span>
          <span class="val" style="text-transform: uppercase;">${livePayslip.function_dept || 'Sports Science & Medicine'}</span>
        </div>
        <div class="emp-row">
          <span class="label">Designation:</span>
          <span class="val" style="text-transform: uppercase;">${livePayslip.designation || 'Specialist'}</span>
        </div>
        <div class="emp-row">
          <span class="label">Location:</span>
          <span class="val" style="text-transform: uppercase;">${livePayslip.location || 'BLR-CENTRAL - BENGALURU'}</span>
        </div>
        <div class="emp-row">
          <span class="label">Bank Details:</span>
          <span class="val">${livePayslip.bank_name ? `${livePayslip.bank_name}${livePayslip.account_number ? ' - ' + livePayslip.account_number : ''}` : 'Not set'}</span>
        </div>
        <div class="emp-row">
          <span class="label">Date of Joining:</span>
          <span class="val">${livePayslip.date_of_joining || '01-Nov-2026'}</span>
        </div>
      </div>

      <div>
        <div class="emp-row">
          <span class="label">Tax Regime:</span>
          <span class="val">${livePayslip.tax_regime || 'Regular Tax Regime'}</span>
        </div>
        <div class="emp-row">
          <span class="label">Aadhaar No:</span>
          <span class="val">${livePayslip.aadhaar_no || '—'}</span>
        </div>
        <div class="emp-row">
          <span class="label">PAN No:</span>
          <span class="val">${livePayslip.pan_no || '—'}</span>
        </div>
        <div class="emp-row attendance-row">
          <span class="label">Attendance:</span>
          <span class="val">
            Present ${livePayslip.present_days ?? 26} days
            ${(livePayslip.paid_leave_days ?? 0) > 0 ? ` · Paid Leave ${livePayslip.paid_leave_days} d` : ''}
            ${(livePayslip.deduction_days ?? 0) > 0 ? ` · Absent/UPL ${livePayslip.deduction_days} d` : ''}
          </span>
        </div>
      </div>
    </div>

    <!-- Salary Details Table -->
    <div class="salary-table">
      <div class="salary-columns">
        <!-- Earnings -->
        <div class="salary-col">
          <div class="col-header">
            <span>Earnings</span>
            <span>Amount (₹)</span>
          </div>
          <div class="salary-body">
            <div class="salary-row">
              <span class="label">Basic Pay</span>
              <span class="val">${livePayslip.basicPay.toFixed(2)}</span>
            </div>
            ${livePayslip.allowances ? `
            <div class="salary-row">
              <span class="label">Special Allowance</span>
              <span class="val">${livePayslip.allowances.toFixed(2)}</span>
            </div>` : ''}
          </div>
          <div class="col-total">
            <span>Total Earnings</span>
            <span>${(livePayslip.basicPay + (livePayslip.allowances || 0)).toFixed(2)}</span>
          </div>
        </div>

        <!-- Deductions -->
        <div class="salary-col">
          <div class="col-header">
            <span>Deductions</span>
            <span>Amount (₹)</span>
          </div>
          <div class="salary-body">
            <div class="salary-row">
              <span class="label">Professional Tax</span>
              <span class="val">${livePayslip.professionalTax.toFixed(2)}</span>
            </div>
            <div class="salary-row">
              <span class="label">TDS</span>
              <span class="val">${livePayslip.tds.toFixed(2)}</span>
            </div>
            <div class="salary-row">
              <span class="label">Leave / Attendance Deduction <span style="font-size: 8.5px; color: #9ca3af; text-transform: uppercase; font-weight: 700;">(auto)</span></span>
              <span class="val">${livePayslip.leaveDeduction.toFixed(2)}</span>
            </div>
          </div>
          <div class="col-total">
            <span>Total Deductions</span>
            <span>${livePayslip.totalDeductions.toFixed(2)}</span>
          </div>
        </div>
      </div>

      <!-- Net Amount Bar -->
      <div class="net-amount-row">
        <span class="label">Net Amount</span>
        <span class="val">₹ ${livePayslip.netPay.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</span>
      </div>
    </div>

    <!-- Amount In Words -->
    <div class="words-box">
      <span class="label">Amount (in words):</span>
      <span class="val">INR ${amountInWords}</span>
    </div>

    <!-- Signatures -->
    <div class="sign-section">
      <div class="sign-box">
        <p class="sign-company">for SIXS SPORTS AND BUSINESS SOLUTION INC</p>
        <div class="sign-line">
          <p>Authorised Signatory</p>
        </div>
      </div>
      <p class="disclaimer">This is a system generated payslip and does not require a physical signature.</p>
    </div>
  </div>
</body>
</html>`;
  };

  const handlePrint = () => {
    try {
      const printIframe = document.createElement('iframe');
      printIframe.style.position = 'fixed';
      printIframe.style.right = '0';
      printIframe.style.bottom = '0';
      printIframe.style.width = '0';
      printIframe.style.height = '0';
      printIframe.style.border = '0';
      printIframe.id = 'official-payslip-print-iframe';
      document.body.appendChild(printIframe);

      const iframeDoc = printIframe.contentWindow?.document;
      if (!iframeDoc) {
        window.print();
        return;
      }

      iframeDoc.open();
      iframeDoc.write(generatePrintHtml());
      iframeDoc.close();

      setTimeout(() => {
        try {
          printIframe.contentWindow?.focus();
          printIframe.contentWindow?.print();
        } catch {
          window.print();
        } finally {
          setTimeout(() => {
            const el = document.getElementById('official-payslip-print-iframe');
            if (el && el.parentNode) {
              el.parentNode.removeChild(el);
            }
          }, 1500);
        }
      }, 300);
    } catch {
      window.print();
    }
  };

  return (
    <div className="official-payslip-modal-backdrop fixed inset-0 z-50 overflow-y-auto bg-slate-900/70 backdrop-blur-sm p-4 md:p-8 flex items-center justify-center">
      {/* Container wrapper */}
      <div className="official-payslip-modal-card relative w-full max-w-4xl bg-slate-100 rounded-3xl shadow-2xl overflow-hidden border border-slate-300">
        
        {/* Modal Top Bar (Hidden on print) */}
        <div className="no-print bg-slate-800 text-white px-6 py-4 flex items-center justify-between border-b border-slate-700">
          <div className="flex items-center gap-3">
            <button
              onClick={onClose}
              className="px-3 py-1.5 rounded-xl bg-slate-700 hover:bg-slate-600 text-xs font-bold transition flex items-center gap-1.5"
            >
              <ArrowLeft className="w-4 h-4" /> Back
            </button>
            <div>
              <h3 className="font-bold text-sm">Official Employee Payslip</h3>
              <p className="text-[11px] text-slate-400 font-mono">Format: SIXS Sports &amp; Business Solutions Inc</p>
            </div>
          </div>

          <div className="flex items-center gap-2.5">
            <button
              onClick={handlePrint}
              className="px-4 py-2 bg-blue-600 hover:bg-blue-500 text-white rounded-xl text-xs font-bold transition flex items-center gap-2 shadow-sm"
            >
              <Printer className="w-4 h-4" /> Print Payslip
            </button>
            <button
              onClick={onClose}
              className="p-2 text-slate-400 hover:text-white rounded-xl hover:bg-slate-700 transition"
            >
              <X className="w-5 h-5" />
            </button>
          </div>
        </div>

        {/* Payslip Document Area (matches legacy-php/it_payslip.php .payslip-container) */}
        <div className="official-payslip-scroll-area p-4 sm:p-6 md:p-12 overflow-y-auto max-h-[85vh] bg-slate-200/50 flex justify-center">
          <div className="payslip-document w-full max-w-[210mm] min-h-[280mm] bg-white p-8 md:p-12 shadow-md border border-gray-200 text-slate-900 font-sans">
            
            {/* Header matching legacy it_payslip.php with SIXS SPORTS Logo */}
            <header className="flex flex-col md:flex-row justify-between items-start border-b-2 border-gray-800 pb-5 mb-6">
              <div className="mb-4 md:mb-0 flex items-center">
                <div className="flex items-center gap-3">
                  <img
                    src={SIXS_LOGO_BASE64}
                    alt="SIXS Sports & Business Solutions Inc"
                    className="h-16 w-auto object-contain"
                  />
                  <div>
                    <h1 className="font-bold text-lg leading-tight tracking-wide text-gray-900 uppercase">SIXS SPORTS</h1>
                    <p className="text-[10px] font-semibold text-gray-500 uppercase tracking-wider">Business Solutions Inc</p>
                  </div>
                </div>
              </div>
              <div className="text-right text-xs md:text-sm text-gray-600 leading-relaxed">
                <p className="font-bold text-gray-800">No. 503, 5th Floor Donata Marvel Apartment</p>
                <p>Gokula Extension, Sundarnagar Mattikere</p>
                <p>Bangalore</p>
                <p className="mt-1"><span className="font-semibold text-gray-700">Contact:</span> +91 9731128396 / 9916509206</p>
              </div>
            </header>

            {/* Title */}
            <div className="text-center mb-6">
              <h2 className="text-2xl font-bold text-gray-900 uppercase tracking-widest border-b border-gray-300 inline-block pb-1">
                Pay Slip
              </h2>
              <p className="text-gray-600 font-medium text-xs md:text-sm mt-1.5">
                For the Month of <span className="text-gray-900 font-bold uppercase">{formattedMonth}</span>
              </p>
            </div>

            {/* Staff Name Box */}
            <div className="bg-gray-50 rounded-lg p-3.5 mb-5 border border-gray-200">
              <h3 className="text-lg md:text-xl font-bold text-gray-800 text-center uppercase tracking-wide">
                {livePayslip.name}
              </h3>
            </div>

            {/* Employee Details Grid (2 columns matching legacy it_payslip.php) */}
            <div className="grid grid-cols-1 md:grid-cols-2 gap-x-8 gap-y-2 text-xs md:text-sm mb-5">
              <div className="space-y-1.5">
                <div className="grid grid-cols-3">
                  <span className="font-semibold text-gray-600 col-span-1">Employee Number:</span>
                  <span className="text-gray-900 col-span-2 font-medium">{livePayslip.employee_number || '—'}</span>
                </div>
                <div className="grid grid-cols-3">
                  <span className="font-semibold text-gray-600 col-span-1">Function:</span>
                  <span className="text-gray-900 col-span-2 uppercase font-medium">{livePayslip.function_dept || 'Sports Science & Medicine'}</span>
                </div>
                <div className="grid grid-cols-3">
                  <span className="font-semibold text-gray-600 col-span-1">Designation:</span>
                  <span className="text-gray-900 col-span-2 uppercase font-medium">{livePayslip.designation || 'Specialist'}</span>
                </div>
                <div className="grid grid-cols-3">
                  <span className="font-semibold text-gray-600 col-span-1">Location:</span>
                  <span className="text-gray-900 col-span-2 uppercase font-medium">{livePayslip.location || 'BLR-CENTRAL - BENGALURU'}</span>
                </div>
                <div className="grid grid-cols-3">
                  <span className="font-semibold text-gray-600 col-span-1">Bank Details:</span>
                  <span
                    onClick={canEdit ? openBankModal : undefined}
                    title={canEdit ? 'Click to edit Bank & Basic Pay' : undefined}
                    className={`text-gray-900 col-span-2 font-medium ${
                      canEdit ? 'cursor-pointer border-b border-dashed border-blue-300 hover:bg-blue-50 transition-colors rounded px-1 -mx-1 inline-block' : ''
                    }`}
                  >
                    {livePayslip.bank_name
                      ? `${livePayslip.bank_name}${livePayslip.account_number ? ' - ' + livePayslip.account_number : ''}`
                      : canEdit ? 'Not set — click to add' : '—'}
                  </span>
                </div>
                <div className="grid grid-cols-3">
                  <span className="font-semibold text-gray-600 col-span-1">Date of Joining:</span>
                  <span className="text-gray-900 col-span-2 font-medium">{livePayslip.date_of_joining || '01-Nov-2026'}</span>
                </div>
              </div>

              <div className="space-y-1.5">
                <div className="grid grid-cols-3">
                  <span className="font-semibold text-gray-600 col-span-1">Tax Regime:</span>
                  <span className="text-gray-900 col-span-2 font-medium">{livePayslip.tax_regime || 'Regular Tax Regime'}</span>
                </div>
                <div className="grid grid-cols-3">
                  <span className="font-semibold text-gray-600 col-span-1">Aadhaar No:</span>
                  <span className="text-gray-900 col-span-2 font-medium">{livePayslip.aadhaar_no || '—'}</span>
                </div>
                <div className="grid grid-cols-3">
                  <span className="font-semibold text-gray-600 col-span-1">PAN No:</span>
                  <span className="text-gray-900 col-span-2 font-medium">{livePayslip.pan_no || '—'}</span>
                </div>
                <div className="grid grid-cols-3 mt-3 pt-3 border-t border-gray-200">
                  <span className="font-semibold text-gray-600 col-span-1">Attendance:</span>
                  <span className="text-gray-900 col-span-2 font-medium">
                    Present {livePayslip.present_days ?? 26} days
                    {(livePayslip.paid_leave_days ?? 0) > 0 ? ` · Paid Leave ${livePayslip.paid_leave_days} d` : ''}
                    {(livePayslip.deduction_days ?? 0) > 0 ? ` · Absent/UPL ${livePayslip.deduction_days} d` : ''}
                    {livePayslip.isAdjusted && (
                      <span className="no-print text-amber-600 text-[10px] font-black uppercase ml-1">
                        (Manually Adjusted)
                      </span>
                    )}
                  </span>
                </div>
              </div>
            </div>

            {/* Editable Admin Toolbar matching legacy-php/it_payslip.php lines 510-534 */}
            {canEdit && (
              <div className="flex flex-wrap gap-2 mb-6 no-print">
                <button
                  type="button"
                  onClick={openEmpModal}
                  className="px-3 py-1.5 text-[10px] font-black uppercase tracking-widest border border-blue-200 bg-blue-50 text-blue-700 hover:bg-blue-100 rounded-lg transition"
                >
                  ✎ Edit Employee Info
                </button>
                <button
                  type="button"
                  onClick={openBankModal}
                  className="px-3 py-1.5 text-[10px] font-black uppercase tracking-widest border border-blue-200 bg-blue-50 text-blue-700 hover:bg-blue-100 rounded-lg transition"
                >
                  ✎ Bank &amp; Basic Pay
                </button>
                <button
                  type="button"
                  onClick={openAttModal}
                  className="px-3 py-1.5 text-[10px] font-black uppercase tracking-widest border border-amber-200 bg-amber-50 text-amber-700 hover:bg-amber-100 rounded-lg transition"
                >
                  ✎ Adjust Attendance
                </button>
                <label className="px-3 py-1.5 text-[10px] font-black uppercase tracking-widest border border-red-200 bg-red-50 text-red-700 rounded-lg transition flex items-center gap-2 cursor-pointer">
                  <input
                    type="checkbox"
                    checked={deductPT}
                    onChange={(e) => handleTogglePT(e.target.checked)}
                    className="h-3.5 w-3.5 accent-red-600"
                  />
                  Deduct PT (₹200)
                </label>
                <div className="px-3 py-1.5 text-[10px] font-black uppercase tracking-widest border border-red-200 bg-red-50 text-red-700 rounded-lg transition flex items-center gap-2">
                  TDS ₹
                  <input
                    type="number"
                    min="0"
                    step="0.01"
                    value={tdsInput}
                    onChange={(e) => setTdsInput(e.target.value)}
                    className="w-20 bg-white border border-red-200 rounded px-1.5 py-0.5 text-red-700 font-bold outline-none focus:border-red-400"
                  />
                  <button type="button" onClick={handleSaveTds} className="underline hover:text-red-900">
                    Save
                  </button>
                </div>
              </div>
            )}

            {/* Salary Details Box (Exact boxed table matching legacy it_payslip.php) */}
            <div className="border border-gray-800 rounded overflow-hidden mb-6">
              <div className="flex flex-col md:flex-row w-full">
                
                {/* Earnings */}
                <div className="w-full md:w-1/2 flex flex-col md:border-r border-gray-800">
                  <div className="bg-gray-100 flex justify-between px-4 py-2 border-b border-gray-800 font-bold text-gray-800 uppercase text-xs md:text-sm">
                    <span>Earnings</span>
                    <span>Amount (₹)</span>
                  </div>
                  <div className="flex-grow divide-y divide-gray-100">
                    <div className="flex justify-between px-4 py-2.5 text-xs md:text-sm">
                      <span className="text-gray-700">Basic Pay</span>
                      <span className="text-gray-900 font-semibold">{livePayslip.basicPay.toFixed(2)}</span>
                    </div>
                    {livePayslip.allowances ? (
                      <div className="flex justify-between px-4 py-2.5 text-xs md:text-sm">
                        <span className="text-gray-700">Special Allowance</span>
                        <span className="text-gray-900 font-semibold">{livePayslip.allowances.toFixed(2)}</span>
                      </div>
                    ) : null}
                    <div className="min-h-[36px] flex justify-between px-4 py-2 text-xs text-transparent select-none">
                      <span>-</span><span>-</span>
                    </div>
                  </div>
                  <div className="bg-gray-50 flex justify-between px-4 py-2.5 border-t border-gray-800 font-bold text-gray-900 text-xs md:text-sm">
                    <span>Total Earnings</span>
                    <span>{(livePayslip.basicPay + (livePayslip.allowances || 0)).toFixed(2)}</span>
                  </div>
                </div>

                {/* Deductions */}
                <div className="w-full md:w-1/2 flex flex-col border-t border-gray-800 md:border-t-0">
                  <div className="bg-gray-100 flex justify-between px-4 py-2 border-b border-gray-800 font-bold text-gray-800 uppercase text-xs md:text-sm">
                    <span>Deductions</span>
                    <span>Amount (₹)</span>
                  </div>
                  <div className="flex-grow divide-y divide-gray-100">
                    <div className="flex justify-between px-4 py-2.5 text-xs md:text-sm">
                      <span className="text-gray-700">Professional Tax</span>
                      <span className="text-gray-900 font-semibold">{livePayslip.professionalTax.toFixed(2)}</span>
                    </div>
                    <div className="flex justify-between px-4 py-2.5 text-xs md:text-sm">
                      <span className="text-gray-700">TDS</span>
                      <span className="text-gray-900 font-semibold">{livePayslip.tds.toFixed(2)}</span>
                    </div>
                    <div className="flex justify-between px-4 py-2.5 text-xs md:text-sm">
                      <span className="text-gray-700">
                        Leave / Attendance Deduction <span className="text-[9px] text-slate-400 uppercase font-bold">(auto)</span>
                      </span>
                      <span className="text-gray-900 font-semibold">{livePayslip.leaveDeduction.toFixed(2)}</span>
                    </div>
                  </div>
                  <div className="bg-gray-50 flex justify-between px-4 py-2.5 border-t border-gray-800 font-bold text-gray-900 text-xs md:text-sm">
                    <span>Total Deductions</span>
                    <span>{livePayslip.totalDeductions.toFixed(2)}</span>
                  </div>
                </div>
              </div>

              {/* Net Amount Highlight Bar */}
              <div className="bg-blue-50 border-t border-gray-800 flex justify-between items-center px-4 py-3.5 w-full">
                <span className="font-bold text-gray-800 uppercase text-sm md:text-base">Net Amount</span>
                <span className="font-black text-gray-900 text-lg md:text-xl tracking-tight">
                  ₹ {livePayslip.netPay.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}
                </span>
              </div>
            </div>

            {/* Amount in words */}
            <div className="mb-10 border-l-4 border-blue-600 pl-4 py-2 bg-gray-50 text-xs md:text-sm">
              <span className="font-semibold text-gray-700 mr-2 uppercase">Amount (in words):</span>
              <span className="text-gray-900 italic font-medium">INR {amountInWords}</span>
            </div>

            {/* Signature Block */}
            <div className="flex flex-col items-end mt-12 pt-6 text-xs md:text-sm">
              <div className="text-center w-64">
                <p className="font-bold text-gray-800 mb-12">for SIXS SPORTS AND BUSINESS SOLUTION INC</p>
                <div className="border-t border-gray-400 pt-2 w-full">
                  <p className="text-gray-600 font-medium">Authorised Signatory</p>
                </div>
              </div>
              <p className="text-[11px] text-gray-400 mt-8 w-full text-center">
                This is a system generated payslip and does not require a physical signature.
              </p>
            </div>
          </div>
        </div>
      </div>

      {/* SUB-MODAL 1: Edit Employee Info (matches legacy-php/it_payslip.php lines 628-675) */}
      {showEmpModal && (
        <div className="no-print fixed inset-0 z-[100] flex items-center justify-center p-4" role="dialog" aria-modal="true">
          <div className="absolute inset-0 bg-black/60" onClick={() => setShowEmpModal(false)} />
          <div className="relative z-10 w-full max-w-lg rounded-3xl border border-white/50 bg-white shadow-2xl overflow-hidden">
            <div className="px-6 py-5 border-b border-slate-100 flex items-center justify-between bg-gradient-to-r from-slate-50 to-slate-100/50">
              <h3 className="text-sm font-black uppercase tracking-wider text-slate-800">Edit Employee Info</h3>
              <button
                type="button"
                onClick={() => setShowEmpModal(false)}
                className="w-8 h-8 rounded-xl flex items-center justify-center bg-white border border-slate-200 text-slate-400 hover:text-slate-800"
              >
                &times;
              </button>
            </div>
            <form onSubmit={handleSaveEmpInfo} className="p-6 space-y-4">
              <div className="grid grid-cols-2 gap-4">
                <div>
                  <label className="block text-[9px] font-black text-slate-400 uppercase tracking-widest mb-1.5">
                    Employee Number
                  </label>
                  <input
                    type="text"
                    value={empForm.employee_number}
                    onChange={(e) => setEmpForm({ ...empForm, employee_number: e.target.value })}
                    className="w-full px-4 py-2.5 text-xs font-bold border border-slate-200 rounded-xl focus:outline-none focus:border-blue-500"
                  />
                </div>
                <div>
                  <label className="block text-[9px] font-black text-slate-400 uppercase tracking-widest mb-1.5">
                    Function
                  </label>
                  <input
                    type="text"
                    value={empForm.function_dept}
                    onChange={(e) => setEmpForm({ ...empForm, function_dept: e.target.value })}
                    className="w-full px-4 py-2.5 text-xs font-bold border border-slate-200 rounded-xl focus:outline-none focus:border-blue-500"
                  />
                </div>
              </div>
              <div className="grid grid-cols-2 gap-4">
                <div>
                  <label className="block text-[9px] font-black text-slate-400 uppercase tracking-widest mb-1.5">
                    Designation
                  </label>
                  <input
                    type="text"
                    value={empForm.designation}
                    onChange={(e) => setEmpForm({ ...empForm, designation: e.target.value })}
                    placeholder={livePayslip.designation || 'Specialist'}
                    className="w-full px-4 py-2.5 text-xs font-bold border border-slate-200 rounded-xl focus:outline-none focus:border-blue-500"
                  />
                </div>
                <div>
                  <label className="block text-[9px] font-black text-slate-400 uppercase tracking-widest mb-1.5">
                    Location
                  </label>
                  <input
                    type="text"
                    value={empForm.location}
                    onChange={(e) => setEmpForm({ ...empForm, location: e.target.value })}
                    className="w-full px-4 py-2.5 text-xs font-bold border border-slate-200 rounded-xl focus:outline-none focus:border-blue-500"
                  />
                </div>
              </div>
              <div className="grid grid-cols-2 gap-4">
                <div>
                  <label className="block text-[9px] font-black text-slate-400 uppercase tracking-widest mb-1.5">
                    Tax Regime
                  </label>
                  <select
                    value={empForm.tax_regime}
                    onChange={(e) => setEmpForm({ ...empForm, tax_regime: e.target.value })}
                    className="w-full px-4 py-2.5 text-xs font-bold border border-slate-200 rounded-xl focus:outline-none focus:border-blue-500 bg-white"
                  >
                    <option value="Regular Tax Regime">Regular Tax Regime</option>
                    <option value="New Tax Regime">New Tax Regime</option>
                    <option value="Old Tax Regime">Old Tax Regime</option>
                  </select>
                </div>
              </div>
              <p className="text-[10px] text-slate-400 font-semibold leading-relaxed">
                Aadhaar No, PAN No &amp; Date of Joining are pulled automatically from the staff member&apos;s My Profile page and can&apos;t be edited here. Function, Designation &amp; Location are saved once and apply to every month automatically.
              </p>
              <div className="pt-4 border-t border-slate-100 flex items-center justify-end gap-2.5">
                <button
                  type="button"
                  onClick={() => setShowEmpModal(false)}
                  className="px-4 py-2 border border-slate-200 hover:bg-slate-50 text-slate-500 rounded-xl font-bold text-xs"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl font-bold text-xs"
                >
                  Save
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* SUB-MODAL 2: Bank & Salary Details Modal (matches legacy-php/includes/bank_details_modal.php) */}
      {showBankModal && (
        <div className="no-print fixed inset-0 z-[100] flex items-center justify-center p-4" role="dialog" aria-modal="true">
          <div className="absolute inset-0 bg-black/60" onClick={() => setShowBankModal(false)} />
          <div className="relative z-10 w-full max-w-md rounded-3xl border border-white/50 bg-white/95 backdrop-blur-xl shadow-2xl overflow-hidden">
            <div className="px-6 py-5 border-b border-slate-100 flex items-center justify-between bg-gradient-to-r from-slate-50 to-slate-100/50">
              <div>
                <h3 className="text-sm font-black uppercase tracking-wider text-slate-800">Bank &amp; Salary Details</h3>
                <p className="text-[10px] font-black text-slate-400 uppercase tracking-widest mt-1">
                  {livePayslip.name} ({livePayslip.month})
                </p>
              </div>
              <button
                type="button"
                onClick={() => setShowBankModal(false)}
                className="w-8 h-8 rounded-xl flex items-center justify-center bg-white border border-slate-200 text-slate-400 hover:text-slate-800 shadow-sm transition-all"
              >
                &times;
              </button>
            </div>

            <form onSubmit={handleSaveBankDetails} className="p-6 space-y-4">
              <p className="text-[10px] text-slate-400 font-semibold leading-relaxed -mt-1">
                Bank Name, Account Number &amp; IFSC Code are saved once and apply to every month automatically.
              </p>

              <div>
                <label className="block text-[9px] font-black text-slate-400 uppercase tracking-widest mb-1.5">
                  Bank Name
                </label>
                <input
                  type="text"
                  required
                  value={bankForm.bank_name}
                  onChange={(e) => setBankForm({ ...bankForm, bank_name: e.target.value })}
                  placeholder="e.g. HDFC Bank"
                  className="w-full px-4 py-2.5 text-xs font-bold border border-slate-200 rounded-xl focus:outline-none focus:border-blue-500 bg-white text-slate-800"
                />
              </div>

              <div>
                <label className="block text-[9px] font-black text-slate-400 uppercase tracking-widest mb-1.5">
                  Account Number
                </label>
                <input
                  type="text"
                  required
                  value={bankForm.account_number}
                  onChange={(e) => setBankForm({ ...bankForm, account_number: e.target.value })}
                  placeholder="e.g. 50100123456789"
                  pattern="\d{9,18}"
                  title="Account number should be 9 to 18 digits."
                  className="w-full px-4 py-2.5 text-xs font-bold border border-slate-200 rounded-xl focus:outline-none focus:border-blue-500 bg-white text-slate-800"
                />
              </div>

              <div>
                <label className="block text-[9px] font-black text-slate-400 uppercase tracking-widest mb-1.5">
                  IFSC Code
                </label>
                <input
                  type="text"
                  value={bankForm.ifsc_code}
                  onChange={(e) => setBankForm({ ...bankForm, ifsc_code: e.target.value.toUpperCase() })}
                  placeholder="e.g. HDFC0000123"
                  pattern="^[A-Za-z]{4}0[A-Za-z0-9]{6}$"
                  title="IFSC must be 11 characters (e.g. HDFC0000123: 4 letters, 0, and 6 alphanumeric digits)"
                  className="w-full px-4 py-2.5 text-xs font-mono font-bold border border-slate-200 rounded-xl focus:outline-none focus:border-blue-500 bg-white text-slate-800 uppercase"
                />
              </div>

              <div className="pt-2 border-t border-slate-100 grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-[9px] font-black text-slate-400 uppercase tracking-widest mb-1.5">
                    Monthly Salary / Basic Pay (₹)
                    <span className="normal-case font-semibold text-slate-400 block">this month only</span>
                  </label>
                  <div className="relative">
                    <span className="absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 font-bold text-xs">₹</span>
                    <input
                      type="number"
                      required
                      min="0"
                      step="1"
                      value={bankForm.monthly_salary}
                      onChange={(e) => setBankForm({ ...bankForm, monthly_salary: e.target.value })}
                      className="w-full pl-7 pr-3 py-2.5 text-xs font-bold border border-slate-200 rounded-xl focus:outline-none focus:border-blue-500 bg-white text-slate-800"
                    />
                  </div>
                </div>
                <div>
                  <label className="block text-[9px] font-black text-slate-400 uppercase tracking-widest mb-1.5">
                    Special Allowance (₹)
                    <span className="normal-case font-semibold text-slate-400 block">this month only</span>
                  </label>
                  <div className="relative">
                    <span className="absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 font-bold text-xs">₹</span>
                    <input
                      type="number"
                      min="0"
                      step="1"
                      value={bankForm.allowances}
                      onChange={(e) => setBankForm({ ...bankForm, allowances: e.target.value })}
                      className="w-full pl-7 pr-3 py-2.5 text-xs font-bold border border-slate-200 rounded-xl focus:outline-none focus:border-blue-500 bg-white text-slate-800"
                    />
                  </div>
                </div>
              </div>

              <div className="pt-4 border-t border-slate-100 flex items-center justify-end gap-2.5">
                <button
                  type="button"
                  onClick={() => setShowBankModal(false)}
                  className="px-4 py-2 border border-slate-200 hover:bg-slate-50 text-slate-500 hover:text-slate-800 rounded-xl font-bold text-xs shadow-sm transition-all"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl font-bold text-xs shadow-sm transition-all"
                >
                  Save Details
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* SUB-MODAL 3: Adjust Attendance Modal (matches legacy-php/it_payslip.php lines 678-734) */}
      {showAttModal && (
        <div className="no-print fixed inset-0 z-[100] flex items-center justify-center p-4" role="dialog" aria-modal="true">
          <div className="absolute inset-0 bg-black/60" onClick={() => setShowAttModal(false)} />
          <div className="relative z-10 w-full max-w-md rounded-3xl border border-white/50 bg-white shadow-2xl overflow-hidden">
            <div className="px-6 py-5 border-b border-slate-100 flex items-center justify-between bg-gradient-to-r from-slate-50 to-slate-100/50">
              <h3 className="text-sm font-black uppercase tracking-wider text-slate-800">Adjust Attendance</h3>
              <button
                type="button"
                onClick={() => setShowAttModal(false)}
                className="w-8 h-8 rounded-xl flex items-center justify-center bg-white border border-slate-200 text-slate-400 hover:text-slate-800"
              >
                &times;
              </button>
            </div>
            <form onSubmit={handleSaveAttendance} className="p-6 space-y-4">
              <p className="text-xs text-slate-500 leading-relaxed">
                Overrides the auto-calculated attendance for {formattedMonth} only. Leave a field blank to keep it auto-calculated.
              </p>
              <div className="grid grid-cols-2 gap-4">
                <div>
                  <label className="block text-[9px] font-black text-slate-400 uppercase tracking-widest mb-1.5">
                    Present Days
                  </label>
                  <input
                    type="number"
                    step="0.5"
                    min="0"
                    value={attForm.present_days}
                    onChange={(e) => setAttForm({ ...attForm, present_days: e.target.value })}
                    className="w-full px-4 py-2.5 text-xs font-bold border border-slate-200 rounded-xl focus:outline-none focus:border-blue-500"
                  />
                </div>
                <div>
                  <label className="block text-[9px] font-black text-slate-400 uppercase tracking-widest mb-1.5">
                    Absent Days (Deducted)
                  </label>
                  <input
                    type="number"
                    step="0.5"
                    min="0"
                    value={attForm.absent_days}
                    onChange={(e) => setAttForm({ ...attForm, absent_days: e.target.value })}
                    className="w-full px-4 py-2.5 text-xs font-bold border border-slate-200 rounded-xl focus:outline-none focus:border-blue-500"
                  />
                </div>
              </div>
              <div>
                <label className="block text-[9px] font-black text-slate-400 uppercase tracking-widest mb-1.5">
                  Paid Leave Days
                </label>
                <input
                  type="number"
                  step="0.5"
                  min="0"
                  value={attForm.paid_leave_days}
                  onChange={(e) => setAttForm({ ...attForm, paid_leave_days: e.target.value })}
                  className="w-full px-4 py-2.5 text-xs font-bold border border-slate-200 rounded-xl focus:outline-none focus:border-blue-500"
                />
              </div>
              <div>
                <label className="block text-[9px] font-black text-slate-400 uppercase tracking-widest mb-1.5">
                  Note (reason for override)
                </label>
                <input
                  type="text"
                  value={attForm.note}
                  onChange={(e) => setAttForm({ ...attForm, note: e.target.value })}
                  className="w-full px-4 py-2.5 text-xs font-bold border border-slate-200 rounded-xl focus:outline-none focus:border-blue-500"
                />
              </div>
              <div className="pt-4 border-t border-slate-100 flex items-center justify-between gap-2.5">
                <button
                  type="button"
                  onClick={handleClearAttendance}
                  className="px-4 py-2 border border-red-200 bg-red-50 hover:bg-red-100 text-red-600 rounded-xl font-bold text-xs"
                >
                  Clear Override
                </button>
                <div className="flex gap-2.5">
                  <button
                    type="button"
                    onClick={() => setShowAttModal(false)}
                    className="px-4 py-2 border border-slate-200 hover:bg-slate-50 text-slate-500 rounded-xl font-bold text-xs"
                  >
                    Cancel
                  </button>
                  <button
                    type="submit"
                    className="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl font-bold text-xs"
                  >
                    Save
                  </button>
                </div>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Toast Notification */}
      {toast && (
        <div
          className={`no-print fixed bottom-6 right-6 z-[120] px-5 py-3 rounded-2xl text-xs font-black uppercase tracking-widest shadow-xl border transition-all ${
            toast.ok
              ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
              : 'bg-red-50 text-red-700 border-red-200'
          }`}
        >
          {toast.msg}
        </div>
      )}

      {/* Embedded Print CSS to guarantee standard A4 portrait layout during native Ctrl+P */}
      <style>{`
        @media print {
          @page {
            size: A4 portrait;
            margin: 8mm 12mm;
          }
          html, body {
            margin: 0 !important;
            padding: 0 !important;
            background: #ffffff !important;
            overflow: visible !important;
            height: auto !important;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
          }
          body * {
            visibility: hidden;
          }
          .official-payslip-modal-backdrop,
          .official-payslip-modal-backdrop * {
            visibility: visible;
          }
          .official-payslip-modal-backdrop {
            position: absolute !important;
            left: 0 !important;
            top: 0 !important;
            width: 100% !important;
            max-width: 100% !important;
            background: transparent !important;
            padding: 0 !important;
            margin: 0 !important;
            overflow: visible !important;
            display: block !important;
            box-shadow: none !important;
            border: none !important;
          }
          .official-payslip-modal-card {
            position: static !important;
            background: transparent !important;
            border: none !important;
            box-shadow: none !important;
            width: 100% !important;
            max-width: 100% !important;
            border-radius: 0 !important;
            overflow: visible !important;
            padding: 0 !important;
            margin: 0 !important;
          }
          .official-payslip-scroll-area {
            background: transparent !important;
            padding: 0 !important;
            margin: 0 !important;
            max-height: none !important;
            height: auto !important;
            overflow: visible !important;
            display: block !important;
          }
          .payslip-document {
            position: relative !important;
            width: 100% !important;
            max-width: 190mm !important;
            min-height: auto !important;
            margin: 0 auto !important;
            padding: 6mm 10mm !important;
            border: 1px solid #1f2937 !important;
            box-shadow: none !important;
            page-break-inside: avoid !important;
            overflow: hidden !important;
          }
          .no-print {
            display: none !important;
          }
        }
      `}</style>
    </div>
  );
};
