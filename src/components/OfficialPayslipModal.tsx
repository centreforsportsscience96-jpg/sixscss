import React from 'react';
import { X, Printer, ArrowLeft } from 'lucide-react';

export interface OfficialPayslipData {
  name: string;
  employee_number?: string;
  function_dept?: string;
  designation?: string;
  location?: string;
  bank_name?: string;
  account_number?: string;
  date_of_joining?: string;
  tax_regime?: string;
  aadhaar_no?: string;
  pan_no?: string;
  present_days?: number;
  paid_leave_days?: number;
  deduction_days?: number;
  basicPay: number;
  allowances?: number;
  professionalTax: number;
  tds: number;
  leaveDeduction: number;
  totalDeductions: number;
  netPay: number;
  month: string;
}

interface OfficialPayslipModalProps {
  payslip: OfficialPayslipData;
  onClose: () => void;
}

export function numberToWords(num: number): string {
  if (num === 0) return 'Zero Only';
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

  const rounded = Math.round(num);
  return inWords(rounded) + ' Only';
}

export const OfficialPayslipModal: React.FC<OfficialPayslipModalProps> = ({ payslip, onClose }) => {
  const handlePrint = () => {
    window.print();
  };

  const formattedMonth = payslip.month.includes('-')
    ? new Date(payslip.month + '-01').toLocaleDateString('en-US', { month: 'long', year: 'numeric' })
    : payslip.month;

  const amountInWords = numberToWords(payslip.netPay);

  return (
    <div className="fixed inset-0 z-50 overflow-y-auto bg-slate-900/70 backdrop-blur-sm p-4 md:p-8 flex items-center justify-center">
      {/* Container wrapper */}
      <div className="relative w-full max-w-4xl bg-slate-100 rounded-3xl shadow-2xl overflow-hidden border border-slate-300">
        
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
              <p className="text-[11px] text-slate-400 font-mono">Format: SIXS Sports & Business Solutions Inc</p>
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
        <div className="p-6 md:p-12 overflow-y-auto max-h-[85vh] bg-slate-200/50 flex justify-center">
          <div className="payslip-document w-full max-w-[210mm] min-h-[280mm] bg-white p-8 md:p-12 shadow-md border border-gray-200 text-slate-900 font-sans">
            
            {/* Header matching legacy it_payslip.php */}
            <header className="flex flex-col md:flex-row justify-between items-start border-b-2 border-gray-800 pb-5 mb-6">
              <div className="mb-4 md:mb-0 flex items-center">
                <div className="flex items-center gap-3">
                  <div className="w-12 h-12 rounded-xl bg-blue-600 text-white flex items-center justify-center font-black text-xl shadow-xs">
                    ⚡
                  </div>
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
                {payslip.name}
              </h3>
            </div>

            {/* Employee Details Grid (2 columns matching legacy it_payslip.php) */}
            <div className="grid grid-cols-1 md:grid-cols-2 gap-x-8 gap-y-2 text-xs md:text-sm mb-6">
              <div className="space-y-1.5">
                <div className="grid grid-cols-3">
                  <span className="font-semibold text-gray-600 col-span-1">Employee Number:</span>
                  <span className="text-gray-900 col-span-2 font-medium">{payslip.employee_number || '—'}</span>
                </div>
                <div className="grid grid-cols-3">
                  <span className="font-semibold text-gray-600 col-span-1">Function:</span>
                  <span className="text-gray-900 col-span-2 uppercase font-medium">{payslip.function_dept || 'Sports Science & Medicine'}</span>
                </div>
                <div className="grid grid-cols-3">
                  <span className="font-semibold text-gray-600 col-span-1">Designation:</span>
                  <span className="text-gray-900 col-span-2 uppercase font-medium">{payslip.designation || 'Specialist'}</span>
                </div>
                <div className="grid grid-cols-3">
                  <span className="font-semibold text-gray-600 col-span-1">Location:</span>
                  <span className="text-gray-900 col-span-2 uppercase font-medium">{payslip.location || 'BLR-CENTRAL - BENGALURU'}</span>
                </div>
                <div className="grid grid-cols-3">
                  <span className="font-semibold text-gray-600 col-span-1">Bank Details:</span>
                  <span className="text-gray-900 col-span-2 font-medium">
                    {payslip.bank_name ? `${payslip.bank_name} - ${payslip.account_number || '••••••••'}` : 'HDFC Bank - 50100492817263'}
                  </span>
                </div>
                <div className="grid grid-cols-3">
                  <span className="font-semibold text-gray-600 col-span-1">Date of Joining:</span>
                  <span className="text-gray-900 col-span-2 font-medium">{payslip.date_of_joining || '01-Nov-2026'}</span>
                </div>
              </div>

              <div className="space-y-1.5">
                <div className="grid grid-cols-3">
                  <span className="font-semibold text-gray-600 col-span-1">Tax Regime:</span>
                  <span className="text-gray-900 col-span-2 font-medium">{payslip.tax_regime || 'Regular Tax Regime'}</span>
                </div>
                <div className="grid grid-cols-3">
                  <span className="font-semibold text-gray-600 col-span-1">Aadhaar No:</span>
                  <span className="text-gray-900 col-span-2 font-medium">{payslip.aadhaar_no || 'XXXX XXXX XXXX'}</span>
                </div>
                <div className="grid grid-cols-3">
                  <span className="font-semibold text-gray-600 col-span-1">PAN No:</span>
                  <span className="text-gray-900 col-span-2 font-medium">{payslip.pan_no || 'ABCDE1234F'}</span>
                </div>
                <div className="grid grid-cols-3 mt-3 pt-3 border-t border-gray-200">
                  <span className="font-semibold text-gray-600 col-span-1">Attendance:</span>
                  <span className="text-gray-900 col-span-2 font-medium">
                    Present {payslip.present_days ?? 26} days
                    {(payslip.paid_leave_days ?? 0) > 0 ? ` · Paid Leave ${payslip.paid_leave_days} d` : ''}
                    {(payslip.deduction_days ?? 0) > 0 ? ` · Absent/UPL ${payslip.deduction_days} d` : ''}
                  </span>
                </div>
              </div>
            </div>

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
                      <span className="text-gray-900 font-semibold">{payslip.basicPay.toFixed(2)}</span>
                    </div>
                    {payslip.allowances ? (
                      <div className="flex justify-between px-4 py-2.5 text-xs md:text-sm">
                        <span className="text-gray-700">Special Allowance</span>
                        <span className="text-gray-900 font-semibold">{payslip.allowances.toFixed(2)}</span>
                      </div>
                    ) : null}
                    <div className="min-h-[36px] flex justify-between px-4 py-2 text-xs text-transparent select-none">
                      <span>-</span><span>-</span>
                    </div>
                  </div>
                  <div className="bg-gray-50 flex justify-between px-4 py-2.5 border-t border-gray-800 font-bold text-gray-900 text-xs md:text-sm">
                    <span>Total Earnings</span>
                    <span>{(payslip.basicPay + (payslip.allowances || 0)).toFixed(2)}</span>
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
                      <span className="text-gray-900 font-semibold">{payslip.professionalTax.toFixed(2)}</span>
                    </div>
                    <div className="flex justify-between px-4 py-2.5 text-xs md:text-sm">
                      <span className="text-gray-700">TDS</span>
                      <span className="text-gray-900 font-semibold">{payslip.tds.toFixed(2)}</span>
                    </div>
                    <div className="flex justify-between px-4 py-2.5 text-xs md:text-sm">
                      <span className="text-gray-700">
                        Leave / Attendance Deduction <span className="text-[9px] text-slate-400 uppercase font-bold">(auto)</span>
                      </span>
                      <span className="text-gray-900 font-semibold">{payslip.leaveDeduction.toFixed(2)}</span>
                    </div>
                  </div>
                  <div className="bg-gray-50 flex justify-between px-4 py-2.5 border-t border-gray-800 font-bold text-gray-900 text-xs md:text-sm">
                    <span>Total Deductions</span>
                    <span>{payslip.totalDeductions.toFixed(2)}</span>
                  </div>
                </div>
              </div>

              {/* Net Amount Highlight Bar */}
              <div className="bg-blue-50 border-t border-gray-800 flex justify-between items-center px-4 py-3.5 w-full">
                <span className="font-bold text-gray-800 uppercase text-sm md:text-base">Net Amount</span>
                <span className="font-black text-gray-900 text-lg md:text-xl tracking-tight">
                  ₹ {payslip.netPay.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}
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

      {/* Embedded Print CSS to guarantee standard A4 portrait layout */}
      <style>{`
        @media print {
          body * {
            visibility: hidden;
          }
          .payslip-document, .payslip-document * {
            visibility: visible;
          }
          .payslip-document {
            position: absolute;
            left: 0;
            top: 0;
            width: 100% !important;
            max-width: 100% !important;
            padding: 10mm 15mm !important;
            border: none !important;
            box-shadow: none !important;
          }
          .no-print {
            display: none !important;
          }
        }
      `}</style>
    </div>
  );
};
