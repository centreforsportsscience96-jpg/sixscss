import React, { useState, useEffect } from 'react';
import { Invoice, TreatmentPrice, PackageItem, PatientPackage, ExpenditureRecord } from '../types';
import { 
  DEMO_INVOICES, 
  DEMO_PACKAGES, 
  DEMO_PATIENT_PACKAGES,
  DEMO_TREATMENT_PRICES,
  DEMO_EXPENDITURES,
  DEMO_STAFF,
  supabase, 
  isSupabaseConfigured 
} from '../lib/supabase';
import { 
  ReceiptText, 
  Plus, 
  Search, 
  Filter, 
  CheckCircle, 
  Clock, 
  Printer, 
  X, 
  IndianRupee,
  FileCheck,
  Package,
  Wallet,
  Building,
  Tag,
  Download,
  AlertTriangle,
  CreditCard,
  DollarSign,
  Users
} from 'lucide-react';

export interface BillingViewProps {
  initialTab?: 'invoices' | 'prices' | 'packages' | 'expenses' | 'sponsorships' | 'payroll';
}

export const BillingView: React.FC<BillingViewProps> = ({ initialTab = 'invoices' }) => {
  const [activeMainTab, setActiveMainTab] = useState<'invoices' | 'prices' | 'packages' | 'expenses' | 'sponsorships' | 'payroll'>(initialTab);

  useEffect(() => {
    if (initialTab) {
      setActiveMainTab(initialTab);
    }
  }, [initialTab]);
  
  // Invoices State
  const [invoices, setInvoices] = useState<Invoice[]>(DEMO_INVOICES);
  const [statusFilter, setStatusFilter] = useState('All');
  const [search, setSearch] = useState('');
  const [showCreateModal, setShowCreateModal] = useState(false);
  const [viewInvoice, setViewInvoice] = useState<Invoice | null>(null);

  // Treatment Prices State
  const [treatmentPrices, setTreatmentPrices] = useState<TreatmentPrice[]>(DEMO_TREATMENT_PRICES);
  const [showPriceModal, setShowPriceModal] = useState(false);
  const [newPriceForm, setNewPriceForm] = useState({
    treatment_code: '',
    treatment_name: '',
    amount: '',
    department_id: 1,
    is_extra: false
  });

  // Athletes from Supabase
  const [athletesList, setAthletesList] = useState<any[]>([]);

  useEffect(() => {
    let isMounted = true;
    if (isSupabaseConfigured) {
      // 1. Fetch Registrations
      supabase.from('registrations').select('*').then(({ data }) => {
        if (data && isMounted && data.length > 0) {
          const mapped = data.map((r: any) => ({
            id: r.id,
            athlete_uid: r.athlete_uid || r.uhid || `ATH-${r.id}`,
            full_name: r.full_name,
            email: r.email,
            phone: r.phone
          }));
          setAthletesList(mapped);
          setFormData(prev => ({
            ...prev,
            athlete_id: mapped[0].id,
            billed_to: mapped[0].full_name
          }));
          setAssignPkgForm(prev => ({
            ...prev,
            athlete_id: mapped[0].id
          }));
        }
      });

      // 2. Fetch Invoices from Supabase
      supabase.from('invoices').select('*').order('created_at', { ascending: false }).then(({ data }) => {
        if (data && isMounted && data.length > 0) {
          setInvoices(data as Invoice[]);
        }
      });

      // 3. Fetch Treatment Prices from Supabase
      supabase.from('treatment_prices').select('*').order('id', { ascending: true }).then(({ data }) => {
        if (data && isMounted && data.length > 0) {
          setTreatmentPrices(data as TreatmentPrice[]);
        }
      });

      // 4. Fetch Patient Packages from Supabase
      supabase.from('patient_packages').select('*').order('created_at', { ascending: false }).then(({ data }) => {
        if (data && isMounted && data.length > 0) {
          setPatientPackages(data as PatientPackage[]);
        }
      });

      // 5. Fetch Expenditures from Supabase
      supabase.from('expenditures').select('*').order('created_at', { ascending: false }).then(({ data }) => {
        if (data && isMounted && data.length > 0) {
          setExpenses(data as ExpenditureRecord[]);
        }
      });
    }
    return () => { isMounted = false; };
  }, []);

  // Packages State
  const [patientPackages, setPatientPackages] = useState<PatientPackage[]>(DEMO_PATIENT_PACKAGES);
  const [showAssignPkgModal, setShowAssignPkgModal] = useState(false);
  const [assignPkgForm, setAssignPkgForm] = useState({
    athlete_id: 0,
    package_id: DEMO_PACKAGES[0]?.id || 0
  });

  // Expenditures State
  const [expenses, setExpenses] = useState<ExpenditureRecord[]>(DEMO_EXPENDITURES);
  const [showExpenseModal, setShowExpenseModal] = useState(false);
  const [expenseForm, setExpenseForm] = useState({
    expense_date: new Date().toISOString().split('T')[0],
    category: 'Medical Consumables' as ExpenditureRecord['category'],
    description: '',
    vendor: '',
    amount: '',
    payment_mode: 'UPI',
    authorized_by: 'Centre Head'
  });

  // Payroll State
  const [payrollMonth, setPayrollMonth] = useState('2026-11');
  const [selectedPayslip, setSelectedPayslip] = useState<any | null>(null);
  const [payrollSearch, setPayrollSearch] = useState('');

  const payrollStaff = DEMO_STAFF.map((staff, idx) => {
    const basePay = staff.designation === 'Specialist' ? 65000 : 55000;
    const allowances = 5000;
    const pfDeduction = Math.round(basePay * 0.12);
    const professionalTax = 200;
    const netPay = basePay + allowances - pfDeduction - professionalTax;
    return {
      id: staff.id,
      staff_id: staff.staff_id,
      name: staff.full_name,
      email: staff.email,
      role: staff.designation,
      department: staff.department_name,
      basePay,
      allowances,
      pfDeduction,
      professionalTax,
      totalDeductions: pfDeduction + professionalTax,
      netPay,
      status: 'Published' as const,
      paymentStatus: idx === 0 ? 'Disbursed' : 'Processed'
    };
  });

  const exportPayrollCSV = () => {
    const headers = ['Staff ID', 'Name', 'Role', 'Department', 'Month', 'Basic Pay (INR)', 'Allowances (INR)', 'Deductions (INR)', 'Net Pay (INR)', 'Status'];
    const rows = payrollStaff.map(s => [
      s.staff_id,
      `"${s.name}"`,
      `"${s.role}"`,
      `"${s.department}"`,
      payrollMonth,
      s.basePay,
      s.allowances,
      s.totalDeductions,
      s.netPay,
      s.paymentStatus
    ]);
    const csvContent = 'data:text/csv;charset=utf-8,' + [headers.join(','), ...rows.map(r => r.join(','))].join('\n');
    const encodedUri = encodeURI(csvContent);
    const link = document.createElement('a');
    link.setAttribute('href', encodedUri);
    link.setAttribute('download', `CSS_Payroll_Register_${payrollMonth}.csv`);
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
  };

  // Invoice Create Form
  const [formData, setFormData] = useState({
    athlete_id: 0,
    billed_to: '',
    treatment_code: DEMO_TREATMENT_PRICES[0]?.treatment_code || '',
    amount: DEMO_TREATMENT_PRICES[0]?.amount || 0,
    discount: 0,
    payment_mode: 'UPI',
    payment_status: 'Paid' as 'Paid' | 'Pending' | 'Partially Paid',
    installment_plan: false,
    installments: 1
  });

  const handleCreateInvoice = async (e: React.FormEvent) => {
    e.preventDefault();
    const athlete = athletesList.find(a => a.id === Number(formData.athlete_id)) || {
      id: 0,
      full_name: formData.billed_to || 'General Patient'
    };
    const total = Number(formData.amount);
    const disc = Number(formData.discount);
    const finalAmt = Math.max(0, total - disc);
    const balanceDue = formData.installment_plan ? Math.round(finalAmt * 0.5) : 0;

    const newInvId = `INV-2026-${1040 + invoices.length + 1}`;
    const newInvoice: Invoice = {
      id: invoices.length + 1,
      invoice_id: newInvId,
      registration_id: athlete.id,
      athlete_name: athlete.full_name,
      billed_to: formData.billed_to || athlete.full_name,
      total_amount: total,
      discount_amount: disc,
      final_amount: finalAmt,
      payment_status: formData.payment_status,
      payment_mode: formData.payment_mode,
      installment_plan: formData.installment_plan,
      number_of_installments: formData.installment_plan ? Number(formData.installments) : 1,
      balance_due: balanceDue,
      created_at: new Date().toISOString().split('T')[0],
      lines: [
        {
          description: formData.treatment_code,
          quantity: 1,
          unit_price: total,
          total: total
        }
      ]
    };

    if (isSupabaseConfigured) {
      try {
        await supabase.from('invoices').insert([newInvoice]);
      } catch (err) {
        console.warn('Supabase sync note:', err);
      }
    }

    setInvoices([newInvoice, ...invoices]);
    setShowCreateModal(false);
  };

  const handleAddTreatmentPrice = (e: React.FormEvent) => {
    e.preventDefault();
    if (!newPriceForm.treatment_code || !newPriceForm.treatment_name) return;

    const newPrice: TreatmentPrice = {
      id: treatmentPrices.length + 1,
      treatment_code: newPriceForm.treatment_code.toUpperCase(),
      treatment_name: newPriceForm.treatment_name,
      amount: Number(newPriceForm.amount) || 1000,
      department_id: Number(newPriceForm.department_id),
      department_name: 'Physiotherapy',
      is_extra_treatment: newPriceForm.is_extra,
      is_active: true
    };

    setTreatmentPrices([...treatmentPrices, newPrice]);
    setShowPriceModal(false);
    setNewPriceForm({ treatment_code: '', treatment_name: '', amount: '', department_id: 1, is_extra: false });
  };

  const handleAssignPackage = async (e: React.FormEvent) => {
    e.preventDefault();
    const athlete = athletesList.find(a => a.id === Number(assignPkgForm.athlete_id));
    const pkg = DEMO_PACKAGES.find(p => p.id === Number(assignPkgForm.package_id)) || DEMO_PACKAGES[0];
    if (!athlete || !pkg) return;

    const newPkg: PatientPackage = {
      id: Date.now(),
      registration_id: athlete.id,
      athlete_name: athlete.full_name,
      package_id: pkg.id,
      package_name: pkg.display_name,
      total_sessions: pkg.total_sessions,
      sessions_completed: 0,
      status: 'Active',
      expiry_date: new Date(Date.now() + (pkg.validity_days || 60) * 86400000).toISOString().slice(0, 10)
    };

    if (isSupabaseConfigured) {
      try {
        await supabase.from('patient_packages').insert({
          athlete_id: athlete.id,
          athlete_name: athlete.full_name,
          package_name: pkg.display_name,
          total_sessions: pkg.total_sessions,
          sessions_completed: 0,
          status: 'Active'
        });
      } catch (err) {
        console.warn('Patient package persist notice:', err);
      }
    }

    setPatientPackages([newPkg, ...patientPackages]);
    setShowAssignPkgModal(false);
  };

  const handleAddExpense = (e: React.FormEvent) => {
    e.preventDefault();
    if (!expenseForm.description || !expenseForm.amount) return;

    const newExp: ExpenditureRecord = {
      id: expenses.length + 1,
      expense_date: expenseForm.expense_date,
      category: expenseForm.category,
      description: expenseForm.description,
      vendor: expenseForm.vendor || 'Local Vendor',
      amount: Number(expenseForm.amount),
      payment_mode: expenseForm.payment_mode,
      authorized_by: expenseForm.authorized_by
    };

    if (isSupabaseConfigured) {
      try {
        supabase.from('expenditures').insert({
          expense_date: expenseForm.expense_date,
          category: expenseForm.category,
          description: expenseForm.description,
          vendor: expenseForm.vendor || 'Local Vendor',
          amount: Number(expenseForm.amount),
          payment_mode: expenseForm.payment_mode,
          authorized_by: expenseForm.authorized_by
        }).then(() => {});
      } catch (err) {
        console.warn('Expenditure persist notice:', err);
      }
    }
    setExpenses([newExp, ...expenses]);
    setShowExpenseModal(false);
    setExpenseForm({
      expense_date: new Date().toISOString().split('T')[0],
      category: 'Medical Consumables',
      description: '',
      vendor: '',
      amount: '',
      payment_mode: 'UPI',
      authorized_by: 'Centre Head'
    });
  };

  const exportExpensesCSV = () => {
    const headers = 'ID,Date,Category,Description,Vendor,Amount,Payment Mode,Authorized By\n';
    const rows = expenses.map(e => `${e.id},${e.expense_date},"${e.category}","${e.description}","${e.vendor}",${e.amount},${e.payment_mode},"${e.authorized_by}"`).join('\n');
    const blob = new Blob([headers + rows], { type: 'text/csv' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `CSS_Expenditures_${new Date().toISOString().split('T')[0]}.csv`;
    a.click();
  };

  const filteredInvoices = invoices.filter(inv => {
    const matchSearch = inv.athlete_name.toLowerCase().includes(search.toLowerCase()) || inv.invoice_id.toLowerCase().includes(search.toLowerCase());
    const matchStatus = statusFilter === 'All' || inv.payment_status === statusFilter;
    return matchSearch && matchStatus;
  });

  const totalRevenue = invoices.reduce((sum, i) => sum + i.final_amount, 0);
  const totalPaid = invoices.filter(i => i.payment_status === 'Paid').reduce((sum, i) => sum + i.final_amount, 0);
  const totalPending = invoices.filter(i => i.payment_status !== 'Paid').reduce((sum, i) => sum + i.final_amount, 0);
  const totalExpenses = expenses.reduce((sum, e) => sum + e.amount, 0);

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h1 className="text-xl font-extrabold text-slate-900 tracking-tight flex items-center gap-2">
            <ReceiptText className="w-5 h-5 text-blue-600" />
            Billing, Package Ledger & Clinic Financials
          </h1>
          <p className="text-2xs text-slate-500 mt-0.5">
            Manage treatment fee tariffs, tax invoices, package allocations, DYES government subsidies, and operating expenditures
          </p>
        </div>

        <div className="flex items-center gap-2">
          <button
            onClick={() => setShowCreateModal(true)}
            className="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold shadow-sm transition flex items-center gap-1.5"
          >
            <Plus className="w-4 h-4" />
            Create Tax Invoice
          </button>
        </div>
      </div>

      {/* KPI Financial Overview Strip (Legacy PHP Style) */}
      <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
        <div className="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 p-6 rounded-2xl flex items-center justify-between">
          <div>
            <p className="text-slate-500 text-sm font-semibold uppercase tracking-wider">Gross Billed</p>
            <p className="text-3xl font-extrabold text-[#0a192f] mt-1">₹{totalRevenue.toLocaleString()}</p>
            <p className="text-[10px] text-slate-400 mt-1">{invoices.length} Invoices generated</p>
          </div>
          <div className="w-12 h-12 rounded-full bg-blue-500/20 text-[#005af5] flex items-center justify-center font-bold text-xl select-none">
            ₹
          </div>
        </div>

        <div className="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 p-6 rounded-2xl flex items-center justify-between">
          <div>
            <p className="text-slate-500 text-sm font-semibold uppercase tracking-wider">Total Collected</p>
            <p className="text-3xl font-extrabold text-emerald-600 mt-1">₹{totalPaid.toLocaleString()}</p>
            <p className="text-[10px] text-slate-400 mt-1">UPI, Net Banking, Cards</p>
          </div>
          <div className="w-12 h-12 rounded-full bg-emerald-500/20 text-emerald-600 flex items-center justify-center font-bold text-xl select-none">
            ✓
          </div>
        </div>

        <div className="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 p-6 rounded-2xl flex items-center justify-between">
          <div>
            <p className="text-slate-500 text-sm font-semibold uppercase tracking-wider">Receivables / Due</p>
            <p className="text-3xl font-extrabold text-amber-600 mt-1">₹{totalPending.toLocaleString()}</p>
            <p className="text-[10px] text-slate-400 mt-1">Installments & pending</p>
          </div>
          <div className="w-12 h-12 rounded-full bg-amber-500/20 text-amber-600 flex items-center justify-center font-bold text-xl select-none">
            ⏳
          </div>
        </div>

        <div className="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 p-6 rounded-2xl flex items-center justify-between">
          <div>
            <p className="text-slate-500 text-sm font-semibold uppercase tracking-wider">Clinic Expenses</p>
            <p className="text-3xl font-extrabold text-purple-600 mt-1">₹{totalExpenses.toLocaleString()}</p>
            <p className="text-[10px] text-slate-400 mt-1">{expenses.length} Authorized vouchers</p>
          </div>
          <div className="w-12 h-12 rounded-full bg-purple-500/20 text-purple-600 flex items-center justify-center font-bold text-xl select-none">
            💼
          </div>
        </div>
      </div>

      {/* Main Tabs Navigation (Legacy PHP Style) */}
      <div>
        <div className="inline-flex bg-white/90 backdrop-blur-2xl border border-white/50 rounded-xl p-1 gap-1 shadow-xs">
          <button
            onClick={() => setActiveMainTab('invoices')}
            className={`px-4 py-2 rounded-lg text-xs font-bold uppercase tracking-wider transition flex items-center gap-1.5 ${
              activeMainTab === 'invoices'
                ? 'bg-[#005af5] text-white shadow-sm'
                : 'text-slate-600 hover:text-[#005af5] hover:bg-white/80'
            }`}
          >
            <ReceiptText className="w-3.5 h-3.5" />
            Tax Invoices ({invoices.length})
          </button>

          <button
            onClick={() => setActiveMainTab('packages')}
            className={`px-4 py-2 rounded-lg text-xs font-bold uppercase tracking-wider transition flex items-center gap-1.5 ${
              activeMainTab === 'packages'
                ? 'bg-[#005af5] text-white shadow-sm'
                : 'text-slate-600 hover:text-[#005af5] hover:bg-white/80'
            }`}
          >
            <Package className="w-3.5 h-3.5" />
            Patient Packages ({patientPackages.length})
          </button>

          <button
            onClick={() => setActiveMainTab('prices')}
            className={`px-4 py-2 rounded-lg text-xs font-bold uppercase tracking-wider transition flex items-center gap-1.5 ${
              activeMainTab === 'prices'
                ? 'bg-[#005af5] text-white shadow-sm'
                : 'text-slate-600 hover:text-[#005af5] hover:bg-white/80'
            }`}
          >
            <Tag className="w-3.5 h-3.5" />
            Tariff Master ({treatmentPrices.length})
          </button>

          <button
            onClick={() => setActiveMainTab('expenses')}
            className={`px-4 py-2 rounded-lg text-xs font-bold uppercase tracking-wider transition flex items-center gap-1.5 ${
              activeMainTab === 'expenses'
                ? 'bg-[#005af5] text-white shadow-sm'
                : 'text-slate-600 hover:text-[#005af5] hover:bg-white/80'
            }`}
          >
            <Wallet className="w-3.5 h-3.5" />
            Operating Expenses ({expenses.length})
          </button>

          <button
            onClick={() => setActiveMainTab('sponsorships')}
            className={`px-4 py-2 rounded-lg text-xs font-bold uppercase tracking-wider transition flex items-center gap-1.5 ${
              activeMainTab === 'sponsorships'
                ? 'bg-[#005af5] text-white shadow-sm'
                : 'text-slate-600 hover:text-[#005af5] hover:bg-white/80'
            }`}
          >
            <Building className="w-3.5 h-3.5" />
            DYES Subsidies
          </button>

          <button
            onClick={() => setActiveMainTab('payroll')}
            className={`px-4 py-2 rounded-lg text-xs font-bold uppercase tracking-wider transition flex items-center gap-1.5 ${
              activeMainTab === 'payroll'
                ? 'bg-[#005af5] text-white shadow-sm'
                : 'text-slate-600 hover:text-[#005af5] hover:bg-white/80'
            }`}
          >
            <DollarSign className="w-3.5 h-3.5" />
            Staff Payroll
          </button>
        </div>
      </div>

      {/* ------------------------------------------------------------- */}
      {/* SUB-VIEW 1: INVOICES & BILLING LEDGER */}
      {/* ------------------------------------------------------------- */}
      {activeMainTab === 'invoices' && (
        <div className="bg-white/90 backdrop-blur-2xl rounded-2xl border border-white/50 shadow-sm overflow-hidden">
          {/* Controls */}
          <div className="p-4 border-b border-slate-100 flex flex-col sm:flex-row items-center justify-between gap-4">
            <div className="relative w-full sm:w-72">
              <Search className="w-4 h-4 text-slate-400 absolute left-3 top-2.5" />
              <input
                type="text"
                placeholder="Search invoice or patient..."
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                className="w-full text-xs pl-9 pr-3 py-2 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none"
              />
            </div>

            <div className="flex items-center gap-2 w-full sm:w-auto">
              <span className="text-2xs font-bold text-slate-400 uppercase">Status:</span>
              <select
                value={statusFilter}
                onChange={(e) => setStatusFilter(e.target.value)}
                className="text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-1.5 font-bold text-slate-700 outline-none"
              >
                <option value="All">All Invoices</option>
                <option value="Paid">Paid</option>
                <option value="Partially Paid">Partially Paid</option>
                <option value="Pending">Pending</option>
              </select>
            </div>
          </div>

          {/* Table */}
          <table className="w-full text-left text-xs">
            <thead className="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200">
              <tr>
                <th className="px-5 py-3.5">Invoice #</th>
                <th className="px-5 py-3.5">Billed To / Athlete</th>
                <th className="px-5 py-3.5">Treatment / Package</th>
                <th className="px-5 py-3.5">Amount</th>
                <th className="px-5 py-3.5">Status</th>
                <th className="px-5 py-3.5">Mode</th>
                <th className="px-5 py-3.5">Date</th>
                <th className="px-5 py-3.5 text-right">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {filteredInvoices.length === 0 ? (
                <tr>
                  <td colSpan={8} className="py-12 text-center text-slate-400">
                    <ReceiptText className="w-8 h-8 text-slate-300 stroke-[1.5] mx-auto mb-2" />
                    <p className="text-sm font-semibold text-slate-600">No invoices generated yet</p>
                    <p className="text-xs text-slate-400 mt-0.5">Click "+ Create Tax Invoice" above to bill an athlete or sponsor.</p>
                  </td>
                </tr>
              ) : (
                filteredInvoices.map((inv) => (
                  <tr key={inv.id} className="hover:bg-slate-50/50 transition">
                    <td className="px-5 py-3.5 font-mono font-bold text-blue-600">{inv.invoice_id}</td>
                    <td className="px-5 py-3.5 font-bold text-slate-800">{inv.athlete_name}</td>
                    <td className="px-5 py-3.5 text-slate-600">
                      {inv.lines && inv.lines[0] ? inv.lines[0].description : 'Consultation'}
                      {inv.installment_plan && (
                        <span className="ml-2 px-1.5 py-0.5 bg-purple-50 text-purple-700 text-3xs font-bold rounded">
                          Installments
                        </span>
                      )}
                    </td>
                    <td className="px-5 py-3.5 font-extrabold text-slate-900">
                      ₹{inv.final_amount.toLocaleString()}
                      {inv.discount_amount > 0 && (
                        <span className="text-3xs text-emerald-600 block font-normal">
                          -₹{inv.discount_amount} disc
                        </span>
                      )}
                    </td>
                    <td className="px-5 py-3.5">
                      <span className={`px-2.5 py-1 rounded-lg text-3xs font-bold ${
                        inv.payment_status === 'Paid' ? 'bg-emerald-100 text-emerald-800' :
                        inv.payment_status === 'Partially Paid' ? 'bg-purple-100 text-purple-800' :
                        'bg-amber-100 text-amber-800'
                      }`}>
                        {inv.payment_status}
                      </span>
                    </td>
                    <td className="px-5 py-3.5 text-slate-600">{inv.payment_mode}</td>
                    <td className="px-5 py-3.5 text-slate-500">{inv.created_at}</td>
                    <td className="px-5 py-3.5 text-right">
                      <button
                        onClick={() => setViewInvoice(inv)}
                        className="px-2.5 py-1 bg-slate-100 hover:bg-blue-50 text-slate-700 hover:text-blue-600 font-bold rounded-lg text-2xs transition inline-flex items-center gap-1"
                      >
                        <Printer className="w-3 h-3" /> View Tax Invoice
                      </button>
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* SUB-VIEW 2: TREATMENT PRICES MASTER CATALOG */}
      {/* ------------------------------------------------------------- */}
      {activeMainTab === 'prices' && (
        <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden space-y-4 p-5">
          <div className="flex items-center justify-between border-b border-slate-100 pb-3">
            <div>
              <h3 className="font-extrabold text-sm text-slate-900">Treatment Fee Tariffs & Clinical Service Pricing</h3>
              <p className="text-3xs text-slate-400">Master tariff table referenced during frontdesk billing & consultation invoicing</p>
            </div>
            <button
              onClick={() => setShowPriceModal(true)}
              className="px-3.5 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-1"
            >
              <Plus className="w-3.5 h-3.5" /> Add Treatment Item
            </button>
          </div>

          <table className="w-full text-left text-xs border border-slate-200 rounded-xl overflow-hidden">
            <thead className="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200">
              <tr>
                <th className="px-5 py-3.5">Code</th>
                <th className="px-5 py-3.5">Treatment / Diagnostic Service</th>
                <th className="px-5 py-3.5">Department</th>
                <th className="px-5 py-3.5">Tariff (INR)</th>
                <th className="px-5 py-3.5">Service Type</th>
                <th className="px-5 py-3.5">Status</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {treatmentPrices.map(tp => (
                <tr key={tp.id} className="hover:bg-slate-50/50">
                  <td className="px-5 py-3.5 font-mono font-bold text-slate-800">{tp.treatment_code}</td>
                  <td className="px-5 py-3.5 font-bold text-slate-900">{tp.treatment_name}</td>
                  <td className="px-5 py-3.5 text-slate-600">{tp.department_name}</td>
                  <td className="px-5 py-3.5 font-black text-blue-600">₹{tp.amount.toLocaleString()}.00</td>
                  <td className="px-5 py-3.5">
                    {tp.is_extra_treatment ? (
                      <span className="px-2 py-0.5 bg-amber-50 text-amber-700 font-bold rounded text-3xs border border-amber-200">
                        Add-on Modality
                      </span>
                    ) : (
                      <span className="px-2 py-0.5 bg-blue-50 text-blue-700 font-bold rounded text-3xs">
                        Primary Consultation
                      </span>
                    )}
                  </td>
                  <td className="px-5 py-3.5">
                    <span className="px-2 py-0.5 bg-emerald-100 text-emerald-800 font-bold rounded text-3xs">
                      Active
                    </span>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* SUB-VIEW 3: PACKAGE ALLOCATIONS */}
      {/* ------------------------------------------------------------- */}
      {activeMainTab === 'packages' && (
        <div className="space-y-6">
          <div className="flex items-center justify-between">
            <h3 className="font-extrabold text-sm text-slate-900">Patient Package Subscriptions & Sessions Left</h3>
            <button
              onClick={() => setShowAssignPkgModal(true)}
              className="px-3.5 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-1"
            >
              <Plus className="w-3.5 h-3.5" /> Assign Package to Patient
            </button>
          </div>

          <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
            {patientPackages.length === 0 ? (
              <div className="col-span-full p-8 text-center text-slate-400 bg-white rounded-2xl border border-slate-200/80">
                <Package className="w-8 h-8 text-slate-300 stroke-[1.5] mx-auto mb-2" />
                <p className="text-xs font-semibold text-slate-600">No patient package subscriptions active</p>
                <p className="text-3xs text-slate-400 mt-0.5">Click "+ Assign Package" to link multi-session care to an athlete.</p>
              </div>
            ) : (
              patientPackages.map(pkg => {
                const remaining = pkg.total_sessions - pkg.sessions_completed;
                const pct = Math.round((pkg.sessions_completed / pkg.total_sessions) * 100);
                return (
                  <div key={pkg.id} className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs space-y-3">
                    <div className="flex items-center justify-between">
                      <span className="text-2xs font-black uppercase text-blue-600">Active Package</span>
                      <span className="px-2 py-0.5 bg-emerald-100 text-emerald-800 font-bold rounded text-3xs">
                        {pkg.status}
                      </span>
                    </div>
                    <h4 className="font-black text-slate-900 text-sm">{pkg.package_name}</h4>
                    <p className="text-xs font-bold text-slate-700">Patient: {pkg.athlete_name}</p>

                    <div className="space-y-1">
                      <div className="flex justify-between text-2xs font-bold text-slate-500">
                        <span>{pkg.sessions_completed} Completed</span>
                        <span>{remaining} Remaining</span>
                      </div>
                      <div className="w-full bg-slate-100 h-2 rounded-full overflow-hidden">
                        <div className="bg-blue-600 h-full rounded-full transition-all" style={{ width: `${pct}%` }} />
                      </div>
                    </div>

                    <div className="pt-2 border-t border-slate-100 flex justify-between items-center text-3xs text-slate-400">
                      <span>Expires: {pkg.expiry_date}</span>
                      <button
                        onClick={() => alert(`Package ${pkg.package_name} renewed for ${pkg.athlete_name}. +${pkg.total_sessions} sessions added.`)}
                        className="text-blue-600 hover:underline font-bold"
                      >
                        Renew Package
                      </button>
                    </div>
                  </div>
                );
              })
            )}
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* SUB-VIEW 4: OPERATING EXPENDITURES */}
      {/* ------------------------------------------------------------- */}
      {activeMainTab === 'expenses' && (
        <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden space-y-4 p-5">
          <div className="flex items-center justify-between border-b border-slate-100 pb-3">
            <div>
              <h3 className="font-extrabold text-sm text-slate-900">Clinic Operational Expenditures & Petty Cash Ledger</h3>
              <p className="text-3xs text-slate-400">Consumables, biomechanics hardware maintenance, office utilities, and team travel</p>
            </div>
            <div className="flex items-center gap-2">
              <button
                onClick={exportExpensesCSV}
                className="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-bold transition flex items-center gap-1"
              >
                <Download className="w-3.5 h-3.5" /> Export CSV
              </button>
              <button
                onClick={() => setShowExpenseModal(true)}
                className="px-3.5 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-1"
              >
                <Plus className="w-3.5 h-3.5" /> Log Expenditure
              </button>
            </div>
          </div>

          <table className="w-full text-left text-xs border border-slate-200 rounded-xl overflow-hidden">
            <thead className="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200">
              <tr>
                <th className="px-5 py-3.5">Date</th>
                <th className="px-5 py-3.5">Category</th>
                <th className="px-5 py-3.5">Description</th>
                <th className="px-5 py-3.5">Vendor</th>
                <th className="px-5 py-3.5">Amount (INR)</th>
                <th className="px-5 py-3.5">Mode</th>
                <th className="px-5 py-3.5">Authorized By</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {expenses.length === 0 ? (
                <tr>
                  <td colSpan={7} className="py-12 text-center text-slate-400">
                    <Wallet className="w-8 h-8 text-slate-300 stroke-[1.5] mx-auto mb-2" />
                    <p className="text-sm font-semibold text-slate-600">No operating expenditures logged</p>
                    <p className="text-xs text-slate-400 mt-0.5">Click "+ Log Expenditure" above to record department expenses.</p>
                  </td>
                </tr>
              ) : (
                expenses.map(e => (
                  <tr key={e.id} className="hover:bg-slate-50/50">
                    <td className="px-5 py-3.5 font-mono text-slate-600">{e.expense_date}</td>
                    <td className="px-5 py-3.5">
                      <span className="px-2 py-0.5 bg-purple-50 text-purple-700 font-bold rounded text-3xs">
                        {e.category}
                      </span>
                    </td>
                    <td className="px-5 py-3.5 font-bold text-slate-900">{e.description}</td>
                    <td className="px-5 py-3.5 text-slate-700">{e.vendor}</td>
                    <td className="px-5 py-3.5 font-black text-rose-600">₹{e.amount.toLocaleString()}</td>
                    <td className="px-5 py-3.5 text-slate-600">{e.payment_mode}</td>
                    <td className="px-5 py-3.5 text-slate-500">{e.authorized_by}</td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* SUB-VIEW 5: DYES & GOVERNMENT SPONSORSHIPS */}
      {/* ------------------------------------------------------------- */}
      {activeMainTab === 'sponsorships' && (
        <div className="bg-white p-6 rounded-2xl border border-slate-200/80 shadow-xs space-y-6">
          <div className="border-b border-slate-100 pb-3">
            <h3 className="font-extrabold text-sm text-slate-900">Government & Institutional Sponsorship Tracking</h3>
            <p className="text-3xs text-slate-400">Department of Youth Empowerment and Sports (DYES) Karnataka & GETHNA Concessions</p>
          </div>

          <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div className="p-5 bg-gradient-to-br from-amber-50 to-orange-50/50 rounded-2xl border border-amber-200 space-y-2">
              <span className="text-2xs font-black uppercase tracking-wider text-amber-800">DYES State Sponsorship</span>
              <p className="text-sm font-extrabold text-slate-900">100% Subsidized High Performance Support</p>
              <p className="text-xs text-slate-600">
                Covers state-ranked and national-level athletes representing Karnataka. Invoices are billed directly to DYES quarterly batch ledger.
              </p>
              <div className="pt-2 flex justify-between items-center text-xs font-bold text-amber-900">
                <span>Active Sponsored Athletes: 14</span>
                <button
                  onClick={() => alert('DYES Quarterly Reimbursement Ledger generated and exported.')}
                  className="px-3 py-1 bg-amber-600 text-white rounded-lg text-2xs hover:bg-amber-700 transition"
                >
                  Download DYES Ledger
                </button>
              </div>
            </div>

            <div className="p-5 bg-gradient-to-br from-blue-50 to-indigo-50/50 rounded-2xl border border-blue-200 space-y-2">
              <span className="text-2xs font-black uppercase tracking-wider text-blue-800">GETHNA University Scheme</span>
              <p className="text-sm font-extrabold text-slate-900">50% Collegiate Concession</p>
              <p className="text-xs text-slate-600">
                Special discounted rehabilitation tariff for affiliated university and inter-collegiate athletes.
              </p>
              <div className="pt-2 flex justify-between items-center text-xs font-bold text-blue-900">
                <span>Active Enrolled Students: 28</span>
                <button
                  onClick={() => alert('GETHNA verification certificate template opened.')}
                  className="px-3 py-1 bg-blue-600 text-white rounded-lg text-2xs hover:bg-blue-700 transition"
                >
                  Verify Student ID
                </button>
              </div>
            </div>
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* SUB-VIEW 6: STAFF PAYROLL REGISTER (Legacy admin_payroll.php / it_payroll.php) */}
      {/* ------------------------------------------------------------- */}
      {activeMainTab === 'payroll' && (
        <div className="space-y-6">
          {/* Header & Controls */}
          <div className="bg-white/90 backdrop-blur-2xl p-6 rounded-3xl border border-white/50 shadow-sm flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div>
              <div className="flex items-center gap-2">
                <span className="p-2 rounded-xl bg-blue-50 text-blue-600">
                  <DollarSign className="w-5 h-5" />
                </span>
                <h3 className="font-extrabold text-base text-slate-900">Staff Salary & Payroll Register</h3>
              </div>
              <p className="text-xs text-slate-500 mt-1">
                Official monthly salary ledger, attendance deductions, and payslip generation matching legacy PHP IT & Admin payroll engine.
              </p>
            </div>

            <div className="flex flex-wrap items-center gap-3">
              <div className="flex items-center gap-2 bg-slate-50 border border-slate-200 rounded-xl px-3 py-1.5 shadow-2xs">
                <span className="text-[10px] font-black uppercase text-slate-400">Month:</span>
                <input
                  type="month"
                  value={payrollMonth}
                  onChange={(e) => setPayrollMonth(e.target.value)}
                  className="bg-transparent text-xs font-bold text-slate-800 outline-none cursor-pointer"
                />
              </div>

              <button
                onClick={exportPayrollCSV}
                className="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-2 shadow-sm"
              >
                <Download className="w-3.5 h-3.5" />
                Export Salary CSV
              </button>
            </div>
          </div>

          {/* Payroll KPI Cards */}
          <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs">
              <p className="text-[10px] font-black text-slate-400 uppercase tracking-widest">Active Staff</p>
              <h4 className="text-2xl font-black text-slate-900 mt-1">{payrollStaff.length}</h4>
              <p className="text-3xs text-emerald-600 font-bold mt-1">100% attendance calculated</p>
            </div>

            <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs">
              <p className="text-[10px] font-black text-slate-400 uppercase tracking-widest">Gross Remuneration</p>
              <h4 className="text-2xl font-black text-slate-900 mt-1">
                ₹{payrollStaff.reduce((acc, s) => acc + s.basePay + s.allowances, 0).toLocaleString()}
              </h4>
              <p className="text-3xs text-slate-500 mt-1">Basic pay + clinical incentives</p>
            </div>

            <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs">
              <p className="text-[10px] font-black text-slate-400 uppercase tracking-widest">Statutory Deductions</p>
              <h4 className="text-2xl font-black text-amber-600 mt-1">
                ₹{payrollStaff.reduce((acc, s) => acc + s.totalDeductions, 0).toLocaleString()}
              </h4>
              <p className="text-3xs text-slate-500 mt-1">12% PF & ₹200 Professional Tax</p>
            </div>

            <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs">
              <p className="text-[10px] font-black text-slate-400 uppercase tracking-widest">Net Disbursed</p>
              <h4 className="text-2xl font-black text-blue-600 mt-1">
                ₹{payrollStaff.reduce((acc, s) => acc + s.netPay, 0).toLocaleString()}
              </h4>
              <span className="inline-flex items-center gap-1 text-[9px] font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-full mt-1">
                <CheckCircle className="w-2.5 h-2.5" /> Published by IT
              </span>
            </div>
          </div>

          {/* Staff Table */}
          <div className="bg-white/90 backdrop-blur-2xl rounded-2xl border border-white/50 shadow-sm overflow-hidden">
            <div className="p-4 border-b border-slate-100 flex items-center justify-between gap-4">
              <div className="relative w-72">
                <Search className="w-4 h-4 text-slate-400 absolute left-3 top-2.5" />
                <input
                  type="text"
                  placeholder="Filter staff by name or role..."
                  value={payrollSearch}
                  onChange={(e) => setPayrollSearch(e.target.value)}
                  className="w-full text-xs pl-9 pr-3 py-2 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none"
                />
              </div>
              <span className="text-xs text-slate-500 font-semibold">
                Showing {payrollStaff.filter(s => s.name.toLowerCase().includes(payrollSearch.toLowerCase()) || s.role.toLowerCase().includes(payrollSearch.toLowerCase())).length} staff
              </span>
            </div>

            <div className="overflow-x-auto">
              <table className="w-full text-left text-xs">
                <thead className="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200">
                  <tr>
                    <th className="px-5 py-3.5">Staff Code</th>
                    <th className="px-5 py-3.5">Employee Name & Dept</th>
                    <th className="px-5 py-3.5">Designation</th>
                    <th className="px-5 py-3.5">Basic Pay</th>
                    <th className="px-5 py-3.5">Allowances</th>
                    <th className="px-5 py-3.5">Deductions</th>
                    <th className="px-5 py-3.5">Net Pay</th>
                    <th className="px-5 py-3.5">Status</th>
                    <th className="px-5 py-3.5 text-right">Actions</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {payrollStaff
                    .filter(s => s.name.toLowerCase().includes(payrollSearch.toLowerCase()) || s.role.toLowerCase().includes(payrollSearch.toLowerCase()))
                    .map((staff) => (
                      <tr key={staff.id} className="hover:bg-slate-50/80 transition">
                        <td className="px-5 py-4 font-mono font-bold text-slate-500 text-2xs">{staff.staff_id}</td>
                        <td className="px-5 py-4">
                          <p className="font-bold text-slate-900">{staff.name}</p>
                          <p className="text-3xs text-slate-400">{staff.department}</p>
                        </td>
                        <td className="px-5 py-4">
                          <span className="px-2.5 py-1 bg-slate-100 text-slate-700 rounded-md text-3xs font-black uppercase">
                            {staff.role}
                          </span>
                        </td>
                        <td className="px-5 py-4 font-bold text-slate-700">₹{staff.basePay.toLocaleString()}</td>
                        <td className="px-5 py-4 text-emerald-600 font-bold">+₹{staff.allowances.toLocaleString()}</td>
                        <td className="px-5 py-4 text-red-500 font-bold">-₹{staff.totalDeductions.toLocaleString()}</td>
                        <td className="px-5 py-4 font-black text-slate-900 text-sm">₹{staff.netPay.toLocaleString()}</td>
                        <td className="px-5 py-4">
                          <span className={`px-2.5 py-1 rounded-full text-3xs font-black uppercase tracking-wider ${
                            staff.paymentStatus === 'Disbursed'
                              ? 'bg-emerald-50 text-emerald-700 border border-emerald-200'
                              : 'bg-blue-50 text-blue-700 border border-blue-200'
                          }`}>
                            {staff.paymentStatus}
                          </span>
                        </td>
                        <td className="px-5 py-4 text-right">
                          <button
                            onClick={() => setSelectedPayslip(staff)}
                            className="px-3 py-1.5 bg-slate-100 hover:bg-blue-50 hover:text-blue-600 text-slate-700 rounded-xl text-3xs font-bold transition flex items-center gap-1.5 ml-auto"
                          >
                            <ReceiptText className="w-3 h-3" />
                            View Payslip
                          </button>
                        </td>
                      </tr>
                    ))}
                </tbody>
              </table>
            </div>
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* MODAL 1: CREATE TAX INVOICE */}
      {/* ------------------------------------------------------------- */}
      {showCreateModal && (
        <div className="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl space-y-4 animate-in zoom-in-95 duration-200">
            <div className="flex items-center justify-between border-b border-slate-100 pb-3">
              <h3 className="font-extrabold text-sm text-slate-900 flex items-center gap-2">
                <ReceiptText className="w-4 h-4 text-blue-600" />
                Generate New Official Tax Invoice
              </h3>
              <button onClick={() => setShowCreateModal(false)} className="text-slate-400 hover:text-slate-600">
                <X className="w-5 h-5" />
              </button>
            </div>

            <form onSubmit={handleCreateInvoice} className="space-y-4 text-xs">
              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Select Athlete / Client</label>
                <select
                  value={formData.athlete_id}
                  onChange={(e) => {
                    const ath = athletesList.find(a => a.id === Number(e.target.value));
                    setFormData({ ...formData, athlete_id: Number(e.target.value), billed_to: ath ? ath.full_name : '' });
                  }}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl"
                >
                  {athletesList.length === 0 ? (
                    <option value="0">No registered athletes — register athlete first</option>
                  ) : (
                    athletesList.map(a => (
                      <option key={a.id} value={a.id}>{a.full_name} ({a.athlete_uid})</option>
                    ))
                  )}
                </select>
              </div>

              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Treatment / Package Item</label>
                <select
                  value={formData.treatment_code}
                  onChange={(e) => {
                    const priceItem = treatmentPrices.find(t => t.treatment_code === e.target.value);
                    setFormData({
                      ...formData,
                      treatment_code: e.target.value,
                      amount: priceItem ? priceItem.amount : 1500
                    });
                  }}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl"
                >
                  {treatmentPrices.map(t => (
                    <option key={t.id} value={t.treatment_code}>
                      {t.treatment_name} (₹{t.amount})
                    </option>
                  ))}
                </select>
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Base Amount (₹)</label>
                  <input
                    type="number"
                    value={formData.amount}
                    onChange={(e) => setFormData({ ...formData, amount: Number(e.target.value) })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold"
                  />
                </div>
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Discount (₹)</label>
                  <input
                    type="number"
                    value={formData.discount}
                    onChange={(e) => setFormData({ ...formData, discount: Number(e.target.value) })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl text-emerald-600 font-bold"
                  />
                </div>
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Payment Mode</label>
                  <select
                    value={formData.payment_mode}
                    onChange={(e) => setFormData({ ...formData, payment_mode: e.target.value })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl"
                  >
                    <option value="UPI">UPI (GooglePay / PhonePe)</option>
                    <option value="Credit Card">Credit Card</option>
                    <option value="Debit Card">Debit Card</option>
                    <option value="Net Banking">Net Banking</option>
                    <option value="Cash">Cash</option>
                    <option value="DYES Sponsored">DYES Government Voucher</option>
                  </select>
                </div>

                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Payment Status</label>
                  <select
                    value={formData.payment_status}
                    onChange={(e) => setFormData({ ...formData, payment_status: e.target.value as any })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold"
                  >
                    <option value="Paid">Paid (Full)</option>
                    <option value="Partially Paid">Partially Paid</option>
                    <option value="Pending">Pending</option>
                  </select>
                </div>
              </div>

              <div className="flex items-center gap-2 p-3 bg-slate-50 rounded-xl border border-slate-200">
                <input
                  type="checkbox"
                  id="inst_plan"
                  checked={formData.installment_plan}
                  onChange={(e) => setFormData({ ...formData, installment_plan: e.target.checked })}
                  className="rounded text-blue-600 accent-blue-600"
                />
                <label htmlFor="inst_plan" className="text-2xs font-bold text-slate-700">
                  Enable Multi-Stage Installment Plan (e.g. 50% advance, balance post-treatment)
                </label>
              </div>

              <div className="flex justify-end gap-2 pt-2">
                <button
                  type="button"
                  onClick={() => setShowCreateModal(false)}
                  className="px-4 py-2 bg-slate-100 text-slate-700 text-xs font-bold rounded-xl"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="px-4 py-2 bg-blue-600 text-white text-xs font-bold rounded-xl hover:bg-blue-700 shadow-sm"
                >
                  Generate Invoice
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* MODAL 2: PRINTABLE OFFICIAL TAX INVOICE PREVIEW */}
      {/* ------------------------------------------------------------- */}
      {viewInvoice && (
        <div className="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-2xl w-full p-8 shadow-2xl space-y-6">
            <div className="flex items-center justify-between border-b border-slate-200 pb-4">
              <div>
                <h2 className="text-lg font-black text-slate-900">CENTRE FOR SPORTS SCIENCE (SIXS)</h2>
                <p className="text-2xs font-semibold text-slate-500 uppercase tracking-widest">
                  Official GST Tax Invoice / Receipt
                </p>
              </div>
              <div className="flex items-center gap-2">
                <button
                  onClick={() => window.print()}
                  className="px-3 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-1.5"
                >
                  <Printer className="w-3.5 h-3.5" /> Print Tax Invoice
                </button>
                <button onClick={() => setViewInvoice(null)} className="text-slate-400 hover:text-slate-600">
                  <X className="w-5 h-5" />
                </button>
              </div>
            </div>

            <div className="grid grid-cols-2 gap-4 text-xs">
              <div>
                <span className="text-3xs uppercase font-bold text-slate-400">Clinic Information</span>
                <p className="font-bold text-slate-800">Centre for Sports Science</p>
                <p className="text-slate-500">Karnataka Sports Authority Complex</p>
                <p className="text-slate-500">GSTIN: 29AAAAA0000A1Z5 • SAC: 999312</p>
              </div>
              <div className="text-right">
                <span className="text-3xs uppercase font-bold text-slate-400">Invoice Details</span>
                <p className="font-mono font-bold text-blue-600">{viewInvoice.invoice_id}</p>
                <p className="text-slate-500">Date: {viewInvoice.created_at}</p>
                <p className="font-bold text-slate-800">Billed To: {viewInvoice.billed_to}</p>
              </div>
            </div>

            <table className="w-full text-left text-xs border border-slate-200 rounded-xl overflow-hidden">
              <thead className="bg-slate-50 text-slate-600 font-semibold border-b border-slate-200">
                <tr>
                  <th className="p-3">Description</th>
                  <th className="p-3 text-center">Qty</th>
                  <th className="p-3 text-right">Unit Price</th>
                  <th className="p-3 text-right">Total</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {viewInvoice.lines && viewInvoice.lines.map((line, idx) => (
                  <tr key={idx}>
                    <td className="p-3 font-bold text-slate-800">{line.description}</td>
                    <td className="p-3 text-center">{line.quantity}</td>
                    <td className="p-3 text-right font-mono">₹{line.unit_price.toLocaleString()}</td>
                    <td className="p-3 text-right font-mono font-bold">₹{line.total.toLocaleString()}</td>
                  </tr>
                ))}
              </tbody>
            </table>

            <div className="flex justify-end text-xs">
              <div className="w-64 space-y-1.5 text-right">
                <div className="flex justify-between text-slate-500">
                  <span>Subtotal:</span>
                  <span>₹{viewInvoice.total_amount.toLocaleString()}</span>
                </div>
                {viewInvoice.discount_amount > 0 && (
                  <div className="flex justify-between text-emerald-600 font-bold">
                    <span>Discount:</span>
                    <span>-₹{viewInvoice.discount_amount.toLocaleString()}</span>
                  </div>
                )}
                <div className="flex justify-between text-slate-900 font-black text-sm border-t border-slate-200 pt-2">
                  <span>Final Total:</span>
                  <span>₹{viewInvoice.final_amount.toLocaleString()}</span>
                </div>
                <div className="flex justify-between text-3xs font-semibold text-slate-400">
                  <span>Payment Mode:</span>
                  <span>{viewInvoice.payment_mode}</span>
                </div>
                <div className="flex justify-between text-3xs font-semibold text-slate-400">
                  <span>Payment Status:</span>
                  <span className="font-bold text-emerald-600">{viewInvoice.payment_status}</span>
                </div>
              </div>
            </div>

            <div className="pt-6 border-t border-slate-200 flex justify-between items-end text-xs">
              <div>
                <p className="text-3xs text-slate-400 font-mono">This is a computer generated tax invoice. No signature required.</p>
              </div>
              <div className="text-right">
                <div className="w-32 border-b border-slate-400 mb-1" />
                <p className="font-bold text-slate-900">Authorized Accounts Signatory</p>
                <p className="text-3xs text-slate-400">Centre for Sports Science</p>
              </div>
            </div>
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* MODAL 3: ADD TREATMENT ITEM */}
      {/* ------------------------------------------------------------- */}
      {showPriceModal && (
        <div className="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl space-y-4 animate-in zoom-in-95 duration-200">
            <div className="flex items-center justify-between border-b border-slate-100 pb-3">
              <h3 className="font-extrabold text-sm text-slate-900 flex items-center gap-2">
                <Tag className="w-4 h-4 text-blue-600" />
                Add Treatment Fee Item
              </h3>
              <button onClick={() => setShowPriceModal(false)} className="text-slate-400 hover:text-slate-600">
                <X className="w-5 h-5" />
              </button>
            </div>

            <form onSubmit={handleAddTreatmentPrice} className="space-y-3 text-xs">
              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Treatment Code (e.g. DRY_NEEDLE)</label>
                <input
                  type="text"
                  required
                  value={newPriceForm.treatment_code}
                  onChange={(e) => setNewPriceForm({ ...newPriceForm, treatment_code: e.target.value })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-mono uppercase"
                />
              </div>

              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Treatment Description</label>
                <input
                  type="text"
                  required
                  value={newPriceForm.treatment_name}
                  onChange={(e) => setNewPriceForm({ ...newPriceForm, treatment_name: e.target.value })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold"
                />
              </div>

              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Tariff Amount (₹)</label>
                <input
                  type="number"
                  required
                  value={newPriceForm.amount}
                  onChange={(e) => setNewPriceForm({ ...newPriceForm, amount: e.target.value })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold text-blue-600"
                />
              </div>

              <div className="flex items-center gap-2 p-3 bg-slate-50 rounded-xl">
                <input
                  type="checkbox"
                  id="is_extra"
                  checked={newPriceForm.is_extra}
                  onChange={(e) => setNewPriceForm({ ...newPriceForm, is_extra: e.target.checked })}
                  className="rounded text-blue-600 accent-blue-600"
                />
                <label htmlFor="is_extra" className="text-2xs font-bold text-slate-700">
                  Mark as Clinical Add-on Modality
                </label>
              </div>

              <div className="flex justify-end gap-2 pt-2">
                <button
                  type="button"
                  onClick={() => setShowPriceModal(false)}
                  className="px-4 py-2 bg-slate-100 text-slate-700 text-xs font-bold rounded-xl"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="px-4 py-2 bg-blue-600 text-white text-xs font-bold rounded-xl hover:bg-blue-700"
                >
                  Save Tariff
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* MODAL 4: LOG EXPENDITURE */}
      {/* ------------------------------------------------------------- */}
      {showExpenseModal && (
        <div className="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl space-y-4 animate-in zoom-in-95 duration-200">
            <div className="flex items-center justify-between border-b border-slate-100 pb-3">
              <h3 className="font-extrabold text-sm text-slate-900 flex items-center gap-2">
                <Wallet className="w-4 h-4 text-purple-600" />
                Record Clinic Operational Expenditure
              </h3>
              <button onClick={() => setShowExpenseModal(false)} className="text-slate-400 hover:text-slate-600">
                <X className="w-5 h-5" />
              </button>
            </div>

            <form onSubmit={handleAddExpense} className="space-y-3 text-xs">
              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Expense Category</label>
                <select
                  value={expenseForm.category}
                  onChange={(e) => setExpenseForm({ ...expenseForm, category: e.target.value as any })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl"
                >
                  <option value="Medical Consumables">Medical Consumables (Tapes, Needles)</option>
                  <option value="Gym Maintenance">Gym & Biomechanics Hardware</option>
                  <option value="Office Supplies">Office & Printing Supplies</option>
                  <option value="Travel & Camp">Travel & Athletic Camp Duty</option>
                  <option value="Refreshments & Utilities">Refreshments & Utilities</option>
                </select>
              </div>

              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Description</label>
                <input
                  type="text"
                  required
                  placeholder="e.g. 20 Rolls Kinesiology sports tape"
                  value={expenseForm.description}
                  onChange={(e) => setExpenseForm({ ...expenseForm, description: e.target.value })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl"
                />
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Vendor / Payee</label>
                  <input
                    type="text"
                    required
                    placeholder="Vendor Name"
                    value={expenseForm.vendor}
                    onChange={(e) => setExpenseForm({ ...expenseForm, vendor: e.target.value })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl"
                  />
                </div>
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Amount (₹)</label>
                  <input
                    type="number"
                    required
                    placeholder="Amount in INR"
                    value={expenseForm.amount}
                    onChange={(e) => setExpenseForm({ ...expenseForm, amount: e.target.value })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold text-rose-600"
                  />
                </div>
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Payment Mode</label>
                  <select
                    value={expenseForm.payment_mode}
                    onChange={(e) => setExpenseForm({ ...expenseForm, payment_mode: e.target.value })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl"
                  >
                    <option value="UPI">UPI</option>
                    <option value="Company Card">Company Card</option>
                    <option value="Bank Transfer">Bank Transfer</option>
                    <option value="Petty Cash">Petty Cash</option>
                  </select>
                </div>
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Authorized By</label>
                  <input
                    type="text"
                    value={expenseForm.authorized_by}
                    onChange={(e) => setExpenseForm({ ...expenseForm, authorized_by: e.target.value })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold"
                  />
                </div>
              </div>

              <div className="flex justify-end gap-2 pt-2">
                <button
                  type="button"
                  onClick={() => setShowExpenseModal(false)}
                  className="px-4 py-2 bg-slate-100 text-slate-700 text-xs font-bold rounded-xl"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="px-4 py-2 bg-purple-600 text-white text-xs font-bold rounded-xl hover:bg-purple-700 shadow-sm"
                >
                  Save Expenditure
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* MODAL 5: ASSIGN PACKAGE */}
      {/* ------------------------------------------------------------- */}
      {showAssignPkgModal && (
        <div className="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl space-y-4 animate-in zoom-in-95 duration-200">
            <div className="flex items-center justify-between border-b border-slate-100 pb-3">
              <h3 className="font-extrabold text-sm text-slate-900 flex items-center gap-2">
                <Package className="w-4 h-4 text-blue-600" />
                Assign Package to Patient
              </h3>
              <button onClick={() => setShowAssignPkgModal(false)} className="text-slate-400 hover:text-slate-600">
                <X className="w-5 h-5" />
              </button>
            </div>

            <form onSubmit={handleAssignPackage} className="space-y-3 text-xs">
              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Select Patient</label>
                <select
                  value={assignPkgForm.athlete_id}
                  onChange={(e) => setAssignPkgForm({ ...assignPkgForm, athlete_id: Number(e.target.value) })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl"
                >
                  {athletesList.length === 0 ? (
                    <option value="0">No registered athletes — register athlete first</option>
                  ) : (
                    athletesList.map(a => (
                      <option key={a.id} value={a.id}>{a.full_name} ({a.athlete_uid})</option>
                    ))
                  )}
                </select>
              </div>

              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Select Care Package</label>
                <select
                  value={assignPkgForm.package_id}
                  onChange={(e) => setAssignPkgForm({ ...assignPkgForm, package_id: Number(e.target.value) })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl"
                >
                  {DEMO_PACKAGES.map(p => (
                    <option key={p.id} value={p.id}>{p.display_name} - {p.total_sessions} Sessions (₹{p.price})</option>
                  ))}
                </select>
              </div>

              <div className="flex justify-end gap-2 pt-2">
                <button
                  type="button"
                  onClick={() => setShowAssignPkgModal(false)}
                  className="px-4 py-2 bg-slate-100 text-slate-700 text-xs font-bold rounded-xl"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="px-4 py-2 bg-blue-600 text-white text-xs font-bold rounded-xl hover:bg-blue-700"
                >
                  Confirm Allocation
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* MODAL 6: PAYSLIP VOUCHER (Legacy payroll_calc.php) */}
      {/* ------------------------------------------------------------- */}
      {selectedPayslip && (
        <div className="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-lg w-full p-8 shadow-2xl space-y-6 animate-in zoom-in-95 duration-200">
            {/* Header */}
            <div className="flex items-start justify-between border-b border-slate-100 pb-4">
              <div>
                <div className="flex items-center gap-2">
                  <span className="text-blue-600 text-lg">⚡</span>
                  <span className="font-black text-slate-900 text-base">Centre for Sports Science</span>
                </div>
                <p className="text-3xs font-black uppercase text-slate-400 tracking-widest mt-0.5">
                  Monthly Payslip Voucher — {payrollMonth}
                </p>
              </div>
              <button
                onClick={() => setSelectedPayslip(null)}
                className="text-slate-400 hover:text-slate-600 p-1"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            {/* Employee info */}
            <div className="grid grid-cols-2 gap-4 bg-slate-50 p-4 rounded-2xl text-xs">
              <div>
                <p className="text-3xs uppercase font-black text-slate-400">Employee Name</p>
                <p className="font-extrabold text-slate-800">{selectedPayslip.name}</p>
                <p className="text-3xs text-slate-500 font-mono mt-0.5">{selectedPayslip.staff_id}</p>
              </div>
              <div>
                <p className="text-3xs uppercase font-black text-slate-400">Designation & Dept</p>
                <p className="font-extrabold text-slate-800">{selectedPayslip.role}</p>
                <p className="text-3xs text-slate-500 mt-0.5">{selectedPayslip.department}</p>
              </div>
            </div>

            {/* Breakdown */}
            <div className="grid grid-cols-2 gap-6 text-xs">
              <div className="space-y-2">
                <p className="text-3xs uppercase font-black text-emerald-600 border-b border-emerald-100 pb-1">Earnings</p>
                <div className="flex justify-between py-1 border-b border-slate-50">
                  <span className="text-slate-600">Basic Pay:</span>
                  <span className="font-bold text-slate-800">₹{selectedPayslip.basePay.toLocaleString()}</span>
                </div>
                <div className="flex justify-between py-1 border-b border-slate-50">
                  <span className="text-slate-600">Special Allowance:</span>
                  <span className="font-bold text-slate-800">₹{selectedPayslip.allowances.toLocaleString()}</span>
                </div>
                <div className="flex justify-between pt-2 font-black text-slate-900">
                  <span>Gross Earnings:</span>
                  <span>₹{(selectedPayslip.basePay + selectedPayslip.allowances).toLocaleString()}</span>
                </div>
              </div>

              <div className="space-y-2">
                <p className="text-3xs uppercase font-black text-red-600 border-b border-red-100 pb-1">Deductions</p>
                <div className="flex justify-between py-1 border-b border-slate-50">
                  <span className="text-slate-600">Provident Fund (12%):</span>
                  <span className="font-bold text-slate-800">₹{selectedPayslip.pfDeduction.toLocaleString()}</span>
                </div>
                <div className="flex justify-between py-1 border-b border-slate-50">
                  <span className="text-slate-600">Professional Tax:</span>
                  <span className="font-bold text-slate-800">₹{selectedPayslip.professionalTax.toLocaleString()}</span>
                </div>
                <div className="flex justify-between pt-2 font-black text-slate-900">
                  <span>Total Deductions:</span>
                  <span className="text-red-600">-₹{selectedPayslip.totalDeductions.toLocaleString()}</span>
                </div>
              </div>
            </div>

            {/* Net pay card */}
            <div className="p-4 bg-gradient-to-r from-blue-600 to-indigo-600 rounded-2xl text-white flex items-center justify-between shadow-md">
              <div>
                <p className="text-3xs font-black uppercase tracking-wider text-blue-100">Net Take-Home Remuneration</p>
                <p className="text-2xl font-black mt-0.5">₹{selectedPayslip.netPay.toLocaleString()}</p>
              </div>
              <span className="px-3 py-1 bg-white/20 backdrop-blur-md rounded-xl text-3xs font-black uppercase tracking-widest">
                {selectedPayslip.paymentStatus}
              </span>
            </div>

            <div className="flex justify-between items-center pt-2">
              <span className="text-3xs text-slate-400 font-mono">Verified by IT Control Console</span>
              <button
                onClick={() => window.print()}
                className="px-4 py-2 bg-slate-900 hover:bg-slate-800 text-white rounded-xl text-xs font-bold transition flex items-center gap-2"
              >
                <Printer className="w-3.5 h-3.5" />
                Print Payslip
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
};
