import React, { useEffect, useMemo, useState } from 'react';
import {
  ChevronLeft,
  ChevronRight,
  Download,
  Plus,
  Printer,
  Trash2,
  X,
} from 'lucide-react';
import {
  amountToIndianWords,
  buildExpendituresCsv,
  CompletedBillRecord,
  computeGstBreakdown,
  ExpenditureBillItem,
  formatMoneyInr,
  LegacyExpenditureRecord,
  loadCompletedBills,
  loadLegacyExpenditures,
  saveCompletedBills,
  saveLegacyExpenditures,
} from '../lib/billingService';
import {
  formatCategoryLabel,
  getWalkinRowState,
  mergeRegistrationsWithOverrides,
  saveWalkinWorkflowOverride,
} from '../lib/walkinWorkflowService';
import { apiGetTableResult, apiInsertRecord, apiUpdateRecord } from '../lib/db';
import { BrandLogo } from './BrandLogo';

interface AdminBillingWorkspaceProps {
  onSwitchAdvancedTab?: (tab: 'prices' | 'packages' | 'expenses') => void;
}

const DEFAULT_BANK_DETAILS = `Bank: HDFC Bank\nAccount Name: Centre for Sports Science\nAccount No: 50200012345678\nIFSC: HDFC0000123`;

export const AdminBillingWorkspace: React.FC<AdminBillingWorkspaceProps> = () => {
  const now = new Date();
  const [viewMonth, setViewMonth] = useState<number>(now.getMonth() + 1);
  const [viewYear, setViewYear] = useState<number>(now.getFullYear());

  const [registrations, setRegistrations] = useState<any[]>([]);
  const [completedBills, setCompletedBills] = useState<CompletedBillRecord[]>([]);
  const [expenditures, setExpenditures] = useState<LegacyExpenditureRecord[]>([]);

  // Filters matching legacy-php/billing.php
  const [pendingSearch, setPendingSearch] = useState('');
  const [pendingFilter, setPendingFilter] = useState('');
  const [completedSearch, setCompletedSearch] = useState('');
  const [completedFilter, setCompletedFilter] = useState('');

  // Modal 1: Pay / Receipt Modal
  const [payTarget, setPayTarget] = useState<any | null>(null);
  const [receiptAmount, setReceiptAmount] = useState('500');
  const [receiptDate, setReceiptDate] = useState(new Date().toISOString().slice(0, 10));
  const [receiptMode, setReceiptMode] = useState('Cash');
  const [receiptUtr, setReceiptUtr] = useState('');
  const [receiptDescription, setReceiptDescription] = useState('Sports Science Consultation');
  const [completedReceipt, setCompletedReceipt] = useState<CompletedBillRecord | null>(null);

  // Modal 2: Create a Bill Modal
  const [showCreateBill, setShowCreateBill] = useState(false);
  const [cbName, setCbName] = useState('');
  const [cbPurpose, setCbPurpose] = useState('');
  const [cbAmount, setCbAmount] = useState('');
  const [cbIncludeGst, setCbIncludeGst] = useState(false);
  const [cbAddress, setCbAddress] = useState('');
  const [cbEmail, setCbEmail] = useState('');
  const [cbMode, setCbMode] = useState('Cash');
  const [cbDate, setCbDate] = useState(new Date().toISOString().slice(0, 10));
  const [cbTxnId, setCbTxnId] = useState('');
  const [cbError, setCbError] = useState('');
  const [showCbSuccess, setShowCbSuccess] = useState(false);

  // Modal 3: Tax Invoice Preview & Edit Modal
  const [taxInvoiceTarget, setTaxInvoiceTarget] = useState<CompletedBillRecord | null>(null);
  const [invNo, setInvNo] = useState('');
  const [invDate, setInvDate] = useState('');
  const [invName, setInvName] = useState('');
  const [invAddr, setInvAddr] = useState('');
  const [invCity, setInvCity] = useState('Bangalore');
  const [invRate, setInvRate] = useState(0);
  const [invDesc, setInvDesc] = useState('');
  const [invHsn, setInvHsn] = useState('9993');
  const [invMode, setInvMode] = useState('Cash');
  const [invCgst, setInvCgst] = useState(5);
  const [invSgst, setInvSgst] = useState(5);
  const [invRef, setInvRef] = useState('');
  const [invBank, setInvBank] = useState(DEFAULT_BANK_DETAILS);
  const [invRemarks, setInvRemarks] = useState('');

  // Modal 4: Payment History Modal
  const [historyTargetName, setHistoryTargetName] = useState<string | null>(null);
  const [historyRecords, setHistoryRecords] = useState<CompletedBillRecord[]>([]);

  // Modal 5: Add Expenditure Modal
  const [showAddExp, setShowAddExp] = useState(false);
  const [expBillName, setExpBillName] = useState('');
  const [expItems, setExpItems] = useState<Array<{ product_name: string; amount: string }>>([
    { product_name: '', amount: '' },
  ]);

  // Sync Registrations & Invoices/Expenditures from Supabase (authoritative DB state)
  useEffect(() => {
    let active = true;
    const loadData = async () => {
      try {
        const [regRes, invRes, expRes] = await Promise.all([
          apiGetTableResult<any>('registrations', { orderBy: 'created_at', ascending: false }),
          apiGetTableResult<any>('invoices', { orderBy: 'created_at', ascending: false }),
          apiGetTableResult<any>('expenditures', { orderBy: 'created_at', ascending: false }),
        ]);
        if (!active) return;

        if (regRes.success) {
          setRegistrations(mergeRegistrationsWithOverrides(regRes.data));
        } else {
          setRegistrations(mergeRegistrationsWithOverrides([]));
        }

        if (invRes.success) {
          const dbBills: CompletedBillRecord[] = invRes.data.map((i: any) => ({
            id: String(i.id),
            registration_id: i.registration_id || i.athlete_id || i.id,
            full_name: i.billed_to || i.athlete_name || 'Patient',
            phone: i.phone || '',
            category: i.category || 'athlete',
            amount_paid: Number(i.paid_amount ?? i.final_amount ?? i.total_amount ?? 0),
            payment_mode: i.payment_mode || 'Cash',
            payment_date:
              String(i.payment_date || i.created_at || '').slice(0, 10) ||
              new Date().toISOString().slice(0, 10),
            utr_no: i.utr_no || '',
            description: i.description || i.notes || 'Consultation / Assessment',
            address: i.address || '',
            city: i.city || 'Bangalore',
            state: i.state || '',
            postal_code: i.postal_code || '',
            is_invoice_generated: Boolean(i.is_invoice_generated ?? Boolean(i.invoice_id || i.invoice_number)),
            is_mail_sent: Boolean(i.is_mail_sent),
            invoice_id: i.invoice_id || i.invoice_number || undefined,
            cgst_rate: Number(i.cgst_rate || 0),
            sgst_rate: Number(i.sgst_rate || 0),
            hsn_sac: i.hsn_sac || '9993',
            bank_details: i.bank_details || DEFAULT_BANK_DETAILS,
            remarks: i.remarks || '',
          }));
          setCompletedBills(dbBills);
          saveCompletedBills(dbBills);
        } else {
          setCompletedBills(loadCompletedBills());
        }

        if (expRes.success) {
          const dbExps: LegacyExpenditureRecord[] = expRes.data.map((e: any) => ({
            id: String(e.id),
            bill_name: e.bill_name || e.title || 'Clinic Expense',
            total_amount: Number(e.total_amount ?? e.amount ?? 0),
            items:
              Array.isArray(e.items) && e.items.length > 0
                ? e.items
                : [{ product_name: e.category || e.description || 'General', amount: Number(e.amount ?? 0) }],
            created_at: String(e.created_at || e.expense_date || '').slice(0, 16),
          }));
          setExpenditures(dbExps);
          saveLegacyExpenditures(dbExps);
        } else {
          setExpenditures(loadLegacyExpenditures());
        }
      } catch (err) {
        console.warn('Billing load notice:', err);
      }
    };
    void loadData();
    return () => {
      active = false;
    };
  }, []);

  const reportPeriodLabel = useMemo(() => {
    const d = new Date(viewYear, viewMonth - 1, 1);
    return d.toLocaleDateString('en-US', { month: 'long', year: 'numeric' });
  }, [viewMonth, viewYear]);

  const changeRevenueMonth = (offset: number) => {
    const d = new Date(viewYear, viewMonth - 1 + offset, 1);
    setViewMonth(d.getMonth() + 1);
    setViewYear(d.getFullYear());
  };

  const monthKey = `${viewYear}-${String(viewMonth).padStart(2, '0')}`;

  // Filter Completed Bills & Expenditures by Report Period Month
  const monthCompletedBills = useMemo(
    () =>
      completedBills.filter((b) => {
        const d = String(b.payment_date || '').slice(0, 7);
        return !d || d === monthKey;
      }),
    [completedBills, monthKey]
  );

  const monthExpenditures = useMemo(
    () =>
      expenditures.filter((e) => {
        const d = String(e.created_at || '').slice(0, 7);
        return !d || d === monthKey;
      }),
    [expenditures, monthKey]
  );

  // Category Revenue KPIs matching legacy-php/billing.php lines 102-114 & 442-477
  const categoryRevenue = useMemo(() => {
    let internRev = 0;
    let athleteRev = 0;
    let visitorRev = 0;

    monthCompletedBills.forEach((b) => {
      const cat = String(b.category || '').toLowerCase();
      const amt = Number(b.amount_paid || 0);
      if (cat.includes('intern')) internRev += amt;
      else if (cat.includes('visitor')) visitorRev += amt;
      else athleteRev += amt;
    });

    const totalExp = monthExpenditures.reduce((sum, e) => sum + Number(e.total_amount || 0), 0);

    return {
      internRev,
      athleteRev,
      visitorRev,
      totalRevenue: internRev + athleteRev + visitorRev,
      totalExpenditure: totalExp,
    };
  }, [monthCompletedBills, monthExpenditures]);

  // Pending / Registered People for "Complete a Bill" (all registrations minus any project imports)
  const pendingBills = useMemo(() => {
    const q = pendingSearch.trim().toLowerCase();
    return registrations.filter((r) => {
      if (r.project_id) return false;
      const cat = String(r.category || 'athlete').toLowerCase().trim().replace(/\s+/g, '_');
      const filterCat = cat === 'special_athlete' ? 'athlete' : cat;
      if (pendingFilter) {
        if (pendingFilter === 'special_athlete' && cat !== 'special_athlete') return false;
        if (pendingFilter !== 'special_athlete' && filterCat !== pendingFilter) return false;
      }
      if (!q) return true;
      return (
        String(r.full_name || '').toLowerCase().includes(q) ||
        String(r.phone || '').toLowerCase().includes(q) ||
        cat.includes(q)
      );
    });
  }, [registrations, pendingSearch, pendingFilter]);

  const filteredCompletedBills = useMemo(() => {
    const q = completedSearch.trim().toLowerCase();
    return monthCompletedBills.filter((b) => {
      const cat = String(b.category || 'athlete').toLowerCase().trim().replace(/\s+/g, '_');
      const filterCat = cat === 'special_athlete' ? 'athlete' : cat;
      if (completedFilter) {
        if (completedFilter === 'special_athlete' && cat !== 'special_athlete') return false;
        if (completedFilter !== 'special_athlete' && filterCat !== completedFilter) return false;
      }
      if (!q) return true;
      return (
        b.full_name.toLowerCase().includes(q) ||
        cat.includes(q) ||
        String(b.amount_paid).includes(q)
      );
    });
  }, [monthCompletedBills, completedSearch, completedFilter]);

  const paymentCountByName = useMemo(() => {
    const counts = new Map<string, number>();
    completedBills.forEach((b) => {
      const k = `${b.full_name.toLowerCase()}|${b.phone || ''}`;
      counts.set(k, (counts.get(k) || 0) + 1);
    });
    return counts;
  }, [completedBills]);

  const handleOpenPayModal = (reg: any) => {
    setPayTarget(reg);
    setReceiptAmount('500');
    setReceiptDate(new Date().toISOString().slice(0, 10));
    setReceiptMode('Cash');
    setReceiptUtr('');
    setReceiptDescription(reg.referred_to_department || 'Sports Science Consultation');
    setCompletedReceipt(null);
  };

  const handleCompletePayment = async () => {
    if (!payTarget) return;
    const amt = Math.max(0, Number(receiptAmount) || 0);
    if (amt <= 0) return;

    const regIdNum = Number(payTarget.id) > 0 ? Number(payTarget.id) : null;
    const invCode = `RCP-${Date.now()}`;
    const dbRes = await apiInsertRecord<any>('invoices', {
      invoice_id: invCode,
      invoice_number: invCode,
      registration_id: regIdNum,
      athlete_id: regIdNum,
      billed_to: payTarget.full_name || 'Patient',
      athlete_name: payTarget.full_name || 'Patient',
      phone: payTarget.phone || '',
      category: String(payTarget.category || 'athlete'),
      total_amount: amt,
      discount_amount: 0,
      final_amount: amt,
      paid_amount: amt,
      payment_status: 'Paid',
      status: 'paid',
      payment_mode: receiptMode,
      payment_date: receiptDate,
      utr_no: receiptUtr,
      description: receiptDescription,
      address: payTarget.address || '',
      city: payTarget.city || 'Bangalore',
      is_invoice_generated: false,
      is_mail_sent: false,
    });

    if (regIdNum) {
      const nextPaid = Number(payTarget.amount_paid || 0) + amt;
      void apiUpdateRecord('registrations', regIdNum, { amount_paid: nextPaid });
    }

    const bill: CompletedBillRecord = {
      id: dbRes.data?.id ? String(dbRes.data.id) : `PAY-${Date.now()}`,
      registration_id: payTarget.id,
      full_name: payTarget.full_name || 'Patient',
      phone: payTarget.phone || '',
      category: String(payTarget.category || 'athlete'),
      amount_paid: amt,
      payment_mode: receiptMode,
      payment_date: receiptDate,
      utr_no: receiptUtr,
      description: receiptDescription,
      address: payTarget.address || '',
      city: payTarget.city || 'Bangalore',
      is_invoice_generated: false,
      is_mail_sent: false,
    };

    const next = [bill, ...completedBills];
    setCompletedBills(next);
    saveCompletedBills(next);

    // Update walk-in state so Front Desk Recent Walk-ins updates "Proceed to pay" -> "Payment completed"
    saveWalkinWorkflowOverride(payTarget.id, {
      amount_paid: Number(payTarget.amount_paid || 0) + amt,
    });
    setRegistrations((prev) =>
      prev.map((r) =>
        String(r.id) === String(payTarget.id)
          ? { ...r, amount_paid: Number(payTarget.amount_paid || 0) + amt }
          : r
      )
    );

    setCompletedReceipt(bill);
  };

  const handleCreateDirectBillSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setCbError('');
    const amtNum = Number(cbAmount) || 0;
    if (!cbName.trim() || !cbPurpose.trim() || amtNum <= 0) {
      setCbError('Please enter Name, Purpose, and a valid positive Amount.');
      return;
    }
    if ((cbMode === 'Online' || cbMode === 'Card') && !cbTxnId.trim()) {
      setCbError('Please enter Transaction ID / Reference for Online or Card payment.');
      return;
    }

    const breakdown = computeGstBreakdown(amtNum, cbIncludeGst);
    const invId = `CSS-${viewYear}-${String(completedBills.length + 101).padStart(4, '0')}`;

    const dbRes = await apiInsertRecord<any>('invoices', {
      invoice_id: invId,
      invoice_number: invId,
      billed_to: cbName.trim(),
      athlete_name: cbName.trim(),
      phone: cbEmail.trim() || '',
      category: 'visitor',
      total_amount: breakdown.totalAmount,
      discount_amount: 0,
      final_amount: breakdown.totalAmount,
      paid_amount: breakdown.totalAmount,
      payment_status: 'Paid',
      status: 'paid',
      payment_mode: cbMode,
      payment_date: cbDate,
      utr_no: cbTxnId.trim(),
      description: cbPurpose.trim(),
      address: cbAddress.trim(),
      city: 'Bangalore',
      cgst_rate: cbIncludeGst ? 9 : 0,
      sgst_rate: cbIncludeGst ? 9 : 0,
      is_invoice_generated: true,
      is_mail_sent: false,
    });

    const directBill: CompletedBillRecord = {
      id: dbRes.data?.id ? String(dbRes.data.id) : `CB-${Date.now()}`,
      registration_id: dbRes.data?.id ? String(dbRes.data.id) : `CB-${Date.now()}`,
      full_name: cbName.trim(),
      phone: cbEmail.trim() || '',
      category: 'visitor',
      amount_paid: breakdown.totalAmount,
      payment_mode: cbMode,
      payment_date: cbDate,
      utr_no: cbTxnId.trim(),
      description: cbPurpose.trim(),
      address: cbAddress.trim(),
      city: 'Bangalore',
      is_invoice_generated: true,
      is_mail_sent: false,
      invoice_id: invId,
      cgst_rate: cbIncludeGst ? 9 : 0,
      sgst_rate: cbIncludeGst ? 9 : 0,
    };

    const next = [directBill, ...completedBills];
    setCompletedBills(next);
    saveCompletedBills(next);

    setShowCreateBill(false);
    setShowCbSuccess(true);
    setCbName('');
    setCbPurpose('');
    setCbAmount('');
    setCbIncludeGst(false);
    setCbAddress('');
    setCbEmail('');
    setCbTxnId('');
  };

  const openTaxInvoiceModal = (bill: CompletedBillRecord) => {
    setTaxInvoiceTarget(bill);
    setInvNo(bill.invoice_id || `CSS-${viewYear}-${String(completedBills.length + 101).padStart(4, '0')}`);
    setInvDate(bill.payment_date || new Date().toISOString().slice(0, 10));
    setInvName(bill.full_name);
    setInvAddr(bill.address || '');
    setInvCity(bill.city || 'Bangalore');
    setInvRate(bill.amount_paid);
    setInvDesc(bill.description || 'Sports Science Consultation & Services');
    setInvHsn(bill.hsn_sac || '9993');
    setInvMode(bill.payment_mode || 'Cash');
    setInvCgst(bill.cgst_rate ?? 5);
    setInvSgst(bill.sgst_rate ?? 5);
    setInvRef(bill.utr_no || '');
    setInvBank(bill.bank_details || DEFAULT_BANK_DETAILS);
    setInvRemarks(bill.remarks || '');
  };

  const handleGenerateTaxInvoice = () => {
    if (!taxInvoiceTarget) return;
    const totalAmt = +(invRate * (1 + (invCgst + invSgst) / 100)).toFixed(2);
    const updated = completedBills.map((b) =>
      b.id === taxInvoiceTarget.id
        ? {
            ...b,
            is_invoice_generated: true,
            invoice_id: invNo,
            address: invAddr,
            city: invCity,
            description: invDesc,
            hsn_sac: invHsn,
            payment_mode: invMode,
            cgst_rate: invCgst,
            sgst_rate: invSgst,
            utr_no: invRef,
            bank_details: invBank,
            remarks: invRemarks,
            amount_paid: totalAmt || b.amount_paid,
          }
        : b
    );
    setCompletedBills(updated);
    saveCompletedBills(updated);
    if (!Number.isNaN(Number(taxInvoiceTarget.id))) {
      void apiUpdateRecord('invoices', Number(taxInvoiceTarget.id), {
        is_invoice_generated: true,
        invoice_id: invNo,
        invoice_number: invNo,
        address: invAddr,
        city: invCity,
        description: invDesc,
        hsn_sac: invHsn,
        payment_mode: invMode,
        cgst_rate: invCgst,
        sgst_rate: invSgst,
        utr_no: invRef,
        bank_details: invBank,
        remarks: invRemarks,
        final_amount: totalAmt || taxInvoiceTarget.amount_paid,
        paid_amount: totalAmt || taxInvoiceTarget.amount_paid,
      });
    }
    setTaxInvoiceTarget(null);
  };

  const handleMarkMailSent = (billId: string) => {
    const updated = completedBills.map((b) =>
      b.id === billId ? { ...b, is_mail_sent: true } : b
    );
    setCompletedBills(updated);
    saveCompletedBills(updated);
    if (!Number.isNaN(Number(billId))) {
      void apiUpdateRecord('invoices', Number(billId), { is_mail_sent: true });
    }
  };

  const handleSaveExpenditure = async (e: React.FormEvent) => {
    e.preventDefault();
    const validItems: ExpenditureBillItem[] = expItems
      .map((i) => ({ product_name: i.product_name.trim(), amount: Number(i.amount) || 0 }))
      .filter((i) => i.product_name && i.amount > 0);
    if (!expBillName.trim() || validItems.length === 0) return;

    const total = validItems.reduce((sum, i) => sum + i.amount, 0);
    const dbRes = await apiInsertRecord<any>('expenditures', {
      title: expBillName.trim(),
      bill_name: expBillName.trim(),
      category: validItems.map((i) => i.product_name).join(', '),
      amount: total,
      total_amount: total,
      items: validItems,
      expense_date: new Date().toISOString().slice(0, 10),
    });

    const record: LegacyExpenditureRecord = {
      id: dbRes.data?.id ? String(dbRes.data.id) : `EXP-${Date.now()}`,
      bill_name: expBillName.trim(),
      total_amount: total,
      items: validItems,
      created_at: `${monthKey}-${String(new Date().getDate()).padStart(2, '0')} ${new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })}`,
    };

    const next = [record, ...expenditures];
    setExpenditures(next);
    saveLegacyExpenditures(next);

    setShowAddExp(false);
    setExpBillName('');
    setExpItems([{ product_name: '', amount: '' }]);
  };

  const handleExportExpendituresCsv = () => {
    const csv = buildExpendituresCsv(monthExpenditures);
    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `expenditures_${monthKey}.csv`;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
  };

  const cbBreakdown = computeGstBreakdown(Number(cbAmount) || 0, cbIncludeGst);
  const invCgstAmt = +((invRate * invCgst) / 100).toFixed(2);
  const invSgstAmt = +((invRate * invSgst) / 100).toFixed(2);
  const invGrandTotal = +(invRate + invCgstAmt + invSgstAmt).toFixed(2);

  return (
    <div className="space-y-6 animate-in fade-in duration-300">
      {/* Header matching legacy-php/billing.php lines 413-438 */}
      <div className="bg-white/80 backdrop-blur-2xl border border-slate-200/80 rounded-2xl p-5 flex flex-wrap items-center justify-between gap-4 shadow-sm">
        <div>
          <h2 className="text-2xl font-bold text-[#0a192f]">Billing</h2>
          <p className="text-slate-500 text-sm mt-1">
            Revenue from Interns, Athletes, and Visitors (amount paid).
          </p>
        </div>

        <div className="flex items-center gap-3 bg-white/90 border border-slate-200 rounded-2xl px-4 py-2 shadow-sm">
          <button
            type="button"
            onClick={() => changeRevenueMonth(-1)}
            className="p-1.5 hover:bg-slate-100 rounded-xl transition text-slate-600 hover:text-[#005af5]"
          >
            <ChevronLeft size={20} />
          </button>
          <div className="text-center min-w-[130px]">
            <span className="block text-[10px] text-slate-400 uppercase font-bold tracking-widest">
              Report Period
            </span>
            <span className="text-sm font-bold text-[#0a192f]">{reportPeriodLabel}</span>
          </div>
          <button
            type="button"
            onClick={() => changeRevenueMonth(1)}
            className="p-1.5 hover:bg-slate-100 rounded-xl transition text-slate-600 hover:text-[#005af5]"
          >
            <ChevronRight size={20} />
          </button>
        </div>

        <button
          type="button"
          onClick={() => setShowCreateBill(true)}
          className="bg-[#005af5] hover:bg-blue-600 text-white font-semibold px-4 py-2.5 rounded-xl text-sm shadow-sm transition flex items-center gap-1.5"
        >
          <Plus size={16} />
          Create a Bill
        </button>
      </div>

      {/* 3 Category Revenue Cards matching legacy-php/billing.php lines 442-467 */}
      <div className="grid grid-cols-1 md:grid-cols-3 gap-6">
        <div className="bg-white/90 border border-slate-200/70 p-6 rounded-2xl shadow-sm flex items-center justify-between">
          <div>
            <p className="text-slate-500 text-sm font-medium uppercase tracking-wider">
              Revenue from Interns
            </p>
            <p className="text-3xl font-bold text-amber-500 mt-1">
              {formatMoneyInr(categoryRevenue.internRev)}
            </p>
            <p className="text-slate-500 text-xs mt-1">Amount paid by Interns</p>
          </div>
          <div className="w-12 h-12 rounded-full bg-amber-500/15 flex items-center justify-center text-2xl">
            🎓
          </div>
        </div>

        <div className="bg-white/90 border border-slate-200/70 p-6 rounded-2xl shadow-sm flex items-center justify-between">
          <div>
            <p className="text-slate-500 text-sm font-medium uppercase tracking-wider">
              Revenue from Athletes
            </p>
            <p className="text-3xl font-bold text-blue-500 mt-1">
              {formatMoneyInr(categoryRevenue.athleteRev)}
            </p>
            <p className="text-slate-500 text-xs mt-1">Amount paid by Athletes</p>
          </div>
          <div className="w-12 h-12 rounded-full bg-blue-500/15 flex items-center justify-center text-2xl">
            🏃
          </div>
        </div>

        <div className="bg-white/90 border border-slate-200/70 p-6 rounded-2xl shadow-sm flex items-center justify-between">
          <div>
            <p className="text-slate-500 text-sm font-medium uppercase tracking-wider">
              Revenue from Visitors
            </p>
            <p className="text-3xl font-bold text-emerald-500 mt-1">
              {formatMoneyInr(categoryRevenue.visitorRev)}
            </p>
            <p className="text-slate-500 text-xs mt-1">Amount paid by Visitors</p>
          </div>
          <div className="w-12 h-12 rounded-full bg-emerald-500/15 flex items-center justify-center text-2xl">
            👁️
          </div>
        </div>
      </div>

      {/* 2 Summary Cards: Total Revenue & Expenditures/Purchases matching lines 468-477 */}
      <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
        <div className="bg-white/90 border border-slate-200/70 p-6 rounded-2xl shadow-sm">
          <h3 className="text-lg font-bold border-b border-slate-100 pb-2 mb-3 text-[#0a192f]">
            Total Revenue
          </h3>
          <p className="text-2xl font-bold text-[#0a192f]">
            {formatMoneyInr(categoryRevenue.totalRevenue)}
          </p>
        </div>

        <div className="bg-white/90 border border-slate-200/70 p-6 rounded-2xl shadow-sm">
          <h3 className="text-lg font-bold border-b border-slate-100 pb-2 mb-3 text-[#0a192f]">
            Expenditures/Purchases
          </h3>
          <p className="text-2xl font-bold text-red-500">
            {formatMoneyInr(categoryRevenue.totalExpenditure)}
          </p>
        </div>
      </div>

      {/* SECTION 1 (order-1): Complete a Bill matching legacy-php/billing.php lines 559-625 */}
      <div className="bg-white/90 border border-slate-200/80 p-6 rounded-2xl shadow-sm">
        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-3 mb-4">
          <div className="flex items-center gap-3">
            <h3 className="text-lg font-bold text-[#0a192f]">Complete a Bill</h3>
            <button
              type="button"
              onClick={() => setShowCreateBill(true)}
              className="bg-[#005af5] hover:bg-blue-600 text-white font-semibold px-3.5 py-1.5 rounded-xl text-xs shadow-sm transition flex items-center gap-1.5"
            >
              <Plus size={14} />
              Create a Bill
            </button>
          </div>

          <div className="flex flex-wrap items-center gap-3">
            <label className="flex items-center gap-2 text-sm text-slate-500">
              <span>Search:</span>
              <input
                type="text"
                value={pendingSearch}
                onChange={(e) => setPendingSearch(e.target.value)}
                placeholder="Name, category, phone..."
                className="bg-slate-50 border border-slate-300 text-[#0a192f] rounded-lg px-3 py-1.5 text-sm w-48 focus:border-[#005af5] outline-none"
              />
            </label>
            <label className="flex items-center gap-2 text-sm text-slate-500">
              <span>Filter:</span>
              <select
                value={pendingFilter}
                onChange={(e) => setPendingFilter(e.target.value)}
                className="bg-slate-50 border border-slate-300 text-[#0a192f] rounded-lg px-3 py-1.5 text-sm focus:border-[#005af5] outline-none"
              >
                <option value="">All</option>
                <option value="intern">Interns</option>
                <option value="athlete">Athletes</option>
                <option value="visitor">Visitors</option>
                <option value="special_athlete">Special Athletes</option>
              </select>
            </label>
          </div>
        </div>

        <div className="overflow-x-auto max-h-[320px] border border-slate-100 rounded-lg">
          <table className="w-full text-left">
            <thead className="sticky top-0 bg-slate-50 z-10">
              <tr className="text-slate-500 text-sm border-b border-slate-100">
                <th className="py-3 px-4">Name</th>
                <th className="py-3 px-4">Category</th>
                <th className="py-3 px-4">Phone</th>
                <th className="py-3 px-4">Registration date</th>
                <th className="py-3 px-4">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {pendingBills.length === 0 ? (
                <tr>
                  <td colSpan={5} className="py-6 text-center text-slate-500 text-sm">
                    No registered people.
                  </td>
                </tr>
              ) : (
                pendingBills.map((b) => {
                  const rowState = getWalkinRowState(b);
                  return (
                    <tr key={String(b.id)} className="hover:bg-slate-50 transition-colors">
                      <td className="py-3 px-4 font-medium text-[#0a192f]">
                        <button
                          type="button"
                          onClick={() => handleOpenPayModal(b)}
                          className="text-blue-600 hover:underline font-semibold"
                        >
                          {b.full_name}
                        </button>
                        {rowState.isVip && (
                          <span className="inline-flex items-center ml-2 px-2 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-800 border border-amber-300">
                            👑 VIP
                          </span>
                        )}
                      </td>
                      <td className="py-3 px-4 text-sm text-[#0a192f]">
                        {formatCategoryLabel(b.category)}
                      </td>
                      <td className="py-3 px-4 text-sm text-slate-500">{b.phone || '—'}</td>
                      <td className="py-3 px-4 text-sm text-slate-500">
                        {String(b.reg_date || b.created_at || '—').slice(0, 10)}
                      </td>
                      <td className="py-3 px-4">
                        <button
                          type="button"
                          onClick={() => handleOpenPayModal(b)}
                          className="px-3 py-1.5 bg-green-600 hover:bg-green-500 text-white text-sm rounded-lg border border-green-600 transition font-medium"
                        >
                          Pay
                        </button>
                      </td>
                    </tr>
                  );
                })
              )}
            </tbody>
          </table>
        </div>
      </div>

      {/* SECTION 2 (order-2): Completed Bills matching legacy-php/billing.php lines 480-556 */}
      <div className="bg-white/90 border border-slate-200/80 p-6 rounded-2xl shadow-sm">
        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-3 mb-4">
          <h3 className="text-lg font-bold text-[#0a192f]">Completed Bills</h3>
          <div className="flex flex-wrap items-center gap-3">
            <label className="flex items-center gap-2 text-sm text-slate-500">
              <span>Search:</span>
              <input
                type="text"
                value={completedSearch}
                onChange={(e) => setCompletedSearch(e.target.value)}
                placeholder="Name, category, amount..."
                className="bg-slate-50 border border-slate-300 text-[#0a192f] rounded-lg px-3 py-1.5 text-sm w-48 focus:border-[#005af5] outline-none"
              />
            </label>
            <label className="flex items-center gap-2 text-sm text-slate-500">
              <span>Filter:</span>
              <select
                value={completedFilter}
                onChange={(e) => setCompletedFilter(e.target.value)}
                className="bg-slate-50 border border-slate-300 text-[#0a192f] rounded-lg px-3 py-1.5 text-sm focus:border-[#005af5] outline-none"
              >
                <option value="">All</option>
                <option value="intern">Interns</option>
                <option value="athlete">Athletes</option>
                <option value="visitor">Visitors</option>
                <option value="special_athlete">Special Athletes</option>
              </select>
            </label>
          </div>
        </div>

        <div className="overflow-x-auto max-h-[320px] border border-slate-100 rounded-lg">
          <table className="w-full text-left">
            <thead className="sticky top-0 bg-slate-50 z-10">
              <tr className="text-slate-500 text-sm border-b border-slate-100">
                <th className="py-3 px-4">Name</th>
                <th className="py-3 px-4">Category</th>
                <th className="py-3 px-4">Amount paid</th>
                <th className="py-3 px-4">Payment mode</th>
                <th className="py-3 px-4">Date</th>
                <th className="py-3 px-4">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {filteredCompletedBills.length === 0 ? (
                <tr>
                  <td colSpan={6} className="py-6 text-center text-slate-500 text-sm">
                    No completed bills yet.
                  </td>
                </tr>
              ) : (
                filteredCompletedBills.map((b) => {
                  const pCount = paymentCountByName.get(`${b.full_name.toLowerCase()}|${b.phone || ''}`) || 1;
                  return (
                    <tr key={b.id} className="hover:bg-slate-50 transition-colors">
                      <td className="py-3 px-4 font-medium text-[#0a192f]">
                        <button
                          type="button"
                          onClick={() => {
                            const list = completedBills.filter(
                              (x) => x.full_name.toLowerCase() === b.full_name.toLowerCase()
                            );
                            setHistoryTargetName(b.full_name);
                            setHistoryRecords(list);
                          }}
                          className="text-blue-700 hover:underline font-medium"
                        >
                          {b.full_name}
                        </button>
                        {pCount > 1 && (
                          <span className="ml-2 text-[10px] bg-blue-50 text-blue-600 px-1.5 py-0.5 rounded-full border border-blue-100 font-bold">
                            {pCount} sessions
                          </span>
                        )}
                      </td>
                      <td className="py-3 px-4 text-sm text-[#0a192f]">
                        {formatCategoryLabel(b.category)}
                      </td>
                      <td className="py-3 px-4 text-sm text-emerald-600 font-semibold">
                        {formatMoneyInr(b.amount_paid)}
                      </td>
                      <td className="py-3 px-4 text-sm text-slate-500">{b.payment_mode}</td>
                      <td className="py-3 px-4 text-sm text-slate-500">{b.payment_date}</td>
                      <td className="py-3 px-4">
                        {!b.is_invoice_generated ? (
                          <button
                            type="button"
                            onClick={() => openTaxInvoiceModal(b)}
                            className="px-3 py-1.5 bg-amber-600 hover:bg-amber-500 text-white text-sm rounded-lg border border-amber-600 transition"
                          >
                            Invoice
                          </button>
                        ) : b.is_mail_sent ? (
                          <div className="flex flex-wrap items-center gap-2">
                            <span className="inline-flex items-center px-3 py-1 rounded-lg bg-emerald-50 text-emerald-700 border border-emerald-200 text-xs font-medium">
                              Mail Sent
                            </span>
                            <button
                              type="button"
                              onClick={() => openTaxInvoiceModal(b)}
                              className="px-3 py-1 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs rounded-lg border border-slate-300 font-medium"
                            >
                              View
                            </button>
                          </div>
                        ) : (
                          <div className="flex flex-wrap items-center gap-2">
                            <span className="inline-flex items-center px-3 py-1 rounded-lg bg-slate-100 text-slate-700 border border-slate-200 text-xs font-medium">
                              Invoice Generated
                            </span>
                            <button
                              type="button"
                              onClick={() => handleMarkMailSent(b.id)}
                              className="px-3 py-1 bg-blue-600 hover:bg-blue-500 text-white text-xs rounded-lg border border-blue-600"
                            >
                              Send Mail
                            </button>
                            <button
                              type="button"
                              onClick={() => openTaxInvoiceModal(b)}
                              className="px-3 py-1 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs rounded-lg border border-slate-300 font-medium"
                            >
                              View
                            </button>
                          </div>
                        )}
                      </td>
                    </tr>
                  );
                })
              )}
            </tbody>
          </table>
        </div>
      </div>

      {/* SECTION 3 (order-3): Other Bills / Expenditures / Purchases matching lines 628-686 */}
      <div className="bg-white/90 border border-slate-200/80 p-6 rounded-2xl shadow-sm">
        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-3 mb-4">
          <h3 className="text-lg font-bold text-[#0a192f]">
            Other Bills / Expenditures / Purchases
          </h3>
          <div className="flex flex-wrap items-center gap-3">
            <button
              type="button"
              onClick={handleExportExpendituresCsv}
              className="bg-green-600 hover:bg-green-500 text-white px-4 py-2 rounded-xl text-xs font-bold shadow-sm transition inline-flex items-center gap-1.5"
            >
              <Download size={14} />
              Export Data
            </button>
            <button
              type="button"
              onClick={() => setShowAddExp(true)}
              className="bg-[#005af5] hover:bg-blue-600 text-white px-4 py-2 rounded-xl text-xs font-bold shadow-sm transition"
            >
              + Add New Bill
            </button>
          </div>
        </div>

        <div className="overflow-x-auto max-h-[320px] border border-slate-100 rounded-lg">
          <table className="w-full text-left">
            <thead className="bg-slate-50">
              <tr className="text-slate-500 text-sm border-b border-slate-100">
                <th className="py-3 px-4">Bill Name / Description</th>
                <th className="py-3 px-4">Items Breakdown</th>
                <th className="py-3 px-4">Total Amount</th>
                <th className="py-3 px-4">Date Added</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {monthExpenditures.length === 0 ? (
                <tr>
                  <td colSpan={4} className="py-6 text-center text-slate-500 text-sm font-semibold">
                    No expenditures recorded for this month.
                  </td>
                </tr>
              ) : (
                monthExpenditures.map((exp) => (
                  <tr key={exp.id} className="hover:bg-slate-50 transition-colors">
                    <td className="py-3 px-4 font-semibold text-[#0a192f]">{exp.bill_name}</td>
                    <td className="py-3 px-4 text-xs text-slate-600">
                      <div className="space-y-1">
                        {exp.items.map((item, idx) => (
                          <div key={idx}>
                            <span className="font-medium text-slate-800">{item.product_name}</span>:{' '}
                            <span>{formatMoneyInr(item.amount)}</span>
                          </div>
                        ))}
                      </div>
                    </td>
                    <td className="py-3 px-4 text-sm font-black text-red-500">
                      {formatMoneyInr(exp.total_amount)}
                    </td>
                    <td className="py-3 px-4 text-xs text-slate-500">{exp.created_at}</td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      </div>

      {/* =================================================================
          MODAL 1: PAYMENT RECEIPT / ACKNOWLEDGEMENT
         ================================================================= */}
      {payTarget && (
        <div
          className="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center p-4"
          onClick={() => setPayTarget(null)}
        >
          <div
            className="bg-white rounded-2xl shadow-xl border border-slate-200 w-full max-w-lg overflow-hidden"
            onClick={(e) => e.stopPropagation()}
          >
            <div className="p-4 border-b border-slate-100 flex justify-between items-center bg-slate-50">
              <h3 className="text-lg font-bold text-[#0a192f]">
                Payment Receipt / Acknowledgement
              </h3>
              <button
                type="button"
                onClick={() => setPayTarget(null)}
                className="text-slate-500 hover:text-slate-800 p-1"
              >
                <X size={18} />
              </button>
            </div>

            {!completedReceipt ? (
              <div className="p-6 space-y-4">
                <p className="text-slate-600 text-sm font-semibold">
                  Paying for: <span className="text-[#0a192f]">{payTarget.full_name}</span>
                </p>
                <div>
                  <label className="block text-sm font-medium text-slate-500 mb-1">
                    Amount (Rs.)
                  </label>
                  <input
                    type="number"
                    min={1}
                    step="0.01"
                    value={receiptAmount}
                    onChange={(e) => setReceiptAmount(e.target.value)}
                    className="w-full bg-slate-50 border border-slate-300 rounded-lg px-3 py-2 text-[#0a192f]"
                  />
                </div>
                <div>
                  <label className="block text-sm font-medium text-slate-500 mb-1">
                    Service / Description
                  </label>
                  <input
                    type="text"
                    value={receiptDescription}
                    onChange={(e) => setReceiptDescription(e.target.value)}
                    className="w-full bg-slate-50 border border-slate-300 rounded-lg px-3 py-2 text-[#0a192f]"
                  />
                </div>
                <div className="grid grid-cols-2 gap-3">
                  <div>
                    <label className="block text-sm font-medium text-slate-500 mb-1">
                      Payment Date
                    </label>
                    <input
                      type="date"
                      value={receiptDate}
                      onChange={(e) => setReceiptDate(e.target.value)}
                      className="w-full bg-slate-50 border border-slate-300 rounded-lg px-3 py-2 text-[#0a192f]"
                    />
                  </div>
                  <div>
                    <label className="block text-sm font-medium text-slate-500 mb-1">
                      Payment mode
                    </label>
                    <select
                      value={receiptMode}
                      onChange={(e) => setReceiptMode(e.target.value)}
                      className="w-full bg-slate-50 border border-slate-300 rounded-lg px-3 py-2 text-[#0a192f]"
                    >
                      <option value="Cash">Cash</option>
                      <option value="Online payment">Online payment</option>
                      <option value="Card">Card</option>
                      <option value="UPI">UPI</option>
                      <option value="Auto-Paid">Auto-Paid</option>
                      <option value="Other">Other</option>
                    </select>
                  </div>
                </div>
                <div>
                  <label className="block text-sm font-medium text-slate-500 mb-1">
                    UTR / Reference (optional)
                  </label>
                  <input
                    type="text"
                    value={receiptUtr}
                    onChange={(e) => setReceiptUtr(e.target.value)}
                    className="w-full bg-slate-50 border border-slate-300 rounded-lg px-3 py-2 text-[#0a192f]"
                  />
                </div>
                <div className="pt-2 flex justify-end gap-2">
                  <button
                    type="button"
                    onClick={() => setPayTarget(null)}
                    className="px-4 py-2 rounded-lg border border-slate-200 text-[#0a192f] hover:bg-slate-100"
                  >
                    Cancel
                  </button>
                  <button
                    type="button"
                    onClick={() => void handleCompletePayment()}
                    className="px-4 py-2 rounded-lg bg-green-600 text-white hover:bg-green-500 font-semibold"
                  >
                    Complete Payment
                  </button>
                </div>
              </div>
            ) : (
              <div className="p-6 space-y-4">
                <div className="bg-white text-black p-5 border border-slate-200 rounded-xl space-y-3">
                  <div className="flex justify-between items-start gap-4">
                    <div className="flex items-start gap-3">
                      <BrandLogo size="sm" />
                      <div>
                        <p className="font-bold text-base">Sports Science Engine</p>
                        <p className="text-xs text-slate-600">Sports &amp; Business Solutions Pvt. Ltd.</p>
                        <p className="text-xs text-slate-600">Sri Kanteerava Outdoor Stadium · Bangalore</p>
                        <p className="text-xs text-slate-600">+91 97311 28396</p>
                      </div>
                    </div>
                    <div className="text-right">
                      <p className="font-bold text-sm">RECEIPT</p>
                      <p className="text-xs text-slate-600">{completedReceipt.id}</p>
                      <p className="text-xs text-slate-600">{completedReceipt.payment_date}</p>
                    </div>
                  </div>
                  <div className="border-t border-b border-slate-200 py-2.5">
                    <p className="text-sm">
                      <span className="text-slate-500">Received from:</span>{' '}
                      <strong>{completedReceipt.full_name}</strong>
                    </p>
                    <p className="text-xs text-slate-500">
                      Amount: <strong className="text-black">{formatMoneyInr(completedReceipt.amount_paid)}</strong>
                    </p>
                    <p className="text-xs text-slate-500">
                      In words: {amountToIndianWords(completedReceipt.amount_paid)}
                    </p>
                  </div>
                  <div className="text-xs text-slate-600 space-y-0.5">
                    <p>For: {completedReceipt.description}</p>
                    <p>Mode: {completedReceipt.payment_mode}</p>
                    {completedReceipt.utr_no && <p>Reference: {completedReceipt.utr_no}</p>}
                  </div>
                </div>
                <div className="flex justify-end gap-2">
                  <button
                    type="button"
                    onClick={() => window.print()}
                    className="px-4 py-2 rounded-lg bg-blue-600 text-white hover:bg-blue-500 text-xs font-bold inline-flex items-center gap-1.5"
                  >
                    <Printer size={14} />
                    Download / Print
                  </button>
                  <button
                    type="button"
                    onClick={() => setPayTarget(null)}
                    className="px-4 py-2 rounded-lg border border-slate-200 text-slate-700 text-xs font-bold"
                  >
                    Close
                  </button>
                </div>
              </div>
            )}
          </div>
        </div>
      )}

      {/* =================================================================
          MODAL 2: CREATE A BILL (Direct / Custom Billing + GST)
         ================================================================= */}
      {showCreateBill && (
        <div
          className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4 overflow-y-auto"
          onClick={() => setShowCreateBill(false)}
        >
          <div
            className="w-full max-w-lg bg-white rounded-2xl shadow-2xl border border-slate-100 overflow-hidden my-6"
            onClick={(e) => e.stopPropagation()}
          >
            <div className="px-6 py-4 bg-gradient-to-r from-slate-900 via-[#0a192f] to-slate-900 text-white flex items-center justify-between">
              <div>
                <h3 className="text-lg font-bold text-white flex items-center gap-2">
                  <span>🧾</span> Create a Bill
                </h3>
                <p className="text-xs text-slate-300 mt-0.5">
                  Generate direct bill &amp; tax invoice (e.g. Industrial Visit, Workshops)
                </p>
              </div>
              <button
                type="button"
                onClick={() => setShowCreateBill(false)}
                className="p-1.5 rounded-lg text-slate-400 hover:text-white hover:bg-white/10"
              >
                <X size={18} />
              </button>
            </div>

            <form onSubmit={handleCreateDirectBillSubmit} className="p-6 space-y-4">
              {cbError && (
                <div className="p-3 rounded-xl bg-red-50 border border-red-200 text-red-600 text-xs font-semibold">
                  {cbError}
                </div>
              )}

              <div>
                <label className="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1">
                  Name <span className="text-red-500">*</span>
                </label>
                <input
                  type="text"
                  required
                  value={cbName}
                  onChange={(e) => setCbName(e.target.value)}
                  placeholder="e.g. St. Joseph's College / John Doe"
                  className="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm font-medium text-slate-800"
                />
              </div>

              <div>
                <label className="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1">
                  Purpose <span className="text-red-500">*</span>
                </label>
                <input
                  type="text"
                  required
                  value={cbPurpose}
                  onChange={(e) => setCbPurpose(e.target.value)}
                  placeholder="e.g. Industrial Visit / Sports Science Workshop"
                  className="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm font-medium text-slate-800"
                />
              </div>

              <div>
                <label className="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1">
                  Amount (₹) <span className="text-red-500">*</span>
                </label>
                <div className="relative">
                  <span className="absolute left-3.5 top-2.5 text-slate-500 font-bold">₹</span>
                  <input
                    type="number"
                    required
                    min="0"
                    step="0.01"
                    value={cbAmount}
                    onChange={(e) => setCbAmount(e.target.value)}
                    placeholder="0.00"
                    className="w-full pl-8 pr-3.5 py-2.5 rounded-xl border border-slate-300 text-base font-bold text-slate-800"
                  />
                </div>
              </div>

              <div className="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                <label className="flex items-center gap-3 cursor-pointer select-none">
                  <input
                    type="checkbox"
                    checked={cbIncludeGst}
                    onChange={(e) => setCbIncludeGst(e.target.checked)}
                    className="w-4 h-4 text-[#005af5] rounded border-slate-300"
                  />
                  <div>
                    <span className="text-sm font-bold text-slate-800 block">
                      Include GST (18%)
                    </span>
                    <span className="text-xs text-slate-500">
                      18% GST (9% CGST + 9% SGST) added automatically
                    </span>
                  </div>
                </label>
              </div>

              <div className="rounded-xl p-3.5 bg-blue-50/70 border border-blue-200/70 text-xs space-y-1.5">
                <div className="flex justify-between text-slate-600">
                  <span>Service / Base Amount:</span>
                  <span className="font-semibold text-slate-800">
                    {formatMoneyInr(cbBreakdown.baseAmount)}
                  </span>
                </div>
                <div className="flex justify-between text-slate-600">
                  <span>GST (18% - CGST 9% + SGST 9%):</span>
                  <span className="font-semibold text-slate-800">
                    {cbIncludeGst
                      ? formatMoneyInr(cbBreakdown.gstAmount)
                      : '₹0.00 (Nil / Exempt)'}
                  </span>
                </div>
                <div className="flex justify-between text-sm font-bold text-[#0a192f] border-t border-blue-200/70 pt-1.5">
                  <span>Total Payable Amount:</span>
                  <span className="text-base text-blue-700 font-extrabold">
                    {formatMoneyInr(cbBreakdown.totalAmount)}
                  </span>
                </div>
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1">
                    Payment Mode
                  </label>
                  <select
                    value={cbMode}
                    onChange={(e) => setCbMode(e.target.value)}
                    className="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white text-sm font-medium"
                  >
                    <option value="Cash">Cash</option>
                    <option value="Online">Online / UPI</option>
                    <option value="Card">Card</option>
                    <option value="Bank Transfer">Bank Transfer</option>
                    <option value="Cheque">Cheque</option>
                  </select>
                </div>
                <div>
                  <label className="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1">
                    Payment Date
                  </label>
                  <input
                    type="date"
                    value={cbDate}
                    onChange={(e) => setCbDate(e.target.value)}
                    className="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white text-sm font-medium"
                  />
                </div>
              </div>

              {(cbMode === 'Online' || cbMode === 'Card') && (
                <div>
                  <label className="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1">
                    Transaction ID / Reference <span className="text-red-500">*</span>
                  </label>
                  <input
                    type="text"
                    required
                    value={cbTxnId}
                    onChange={(e) => setCbTxnId(e.target.value)}
                    placeholder="e.g. UPI Ref / Txn ID"
                    className="w-full px-3.5 py-2 rounded-xl border border-slate-300 text-sm"
                  />
                </div>
              )}

              <div>
                <label className="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1">
                  Address (optional)
                </label>
                <textarea
                  rows={2}
                  value={cbAddress}
                  onChange={(e) => setCbAddress(e.target.value)}
                  className="w-full px-3.5 py-2 rounded-xl border border-slate-300 text-sm"
                />
              </div>

              <div className="pt-2 flex items-center gap-3">
                <button
                  type="button"
                  onClick={() => setShowCreateBill(false)}
                  className="flex-1 py-3 px-4 bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold rounded-xl text-sm"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="flex-[2] py-3 px-4 bg-emerald-600 hover:bg-emerald-500 text-white font-bold rounded-xl shadow-lg text-sm"
                >
                  ✓ Complete this bill
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Bill Completed Success Modal */}
      {showCbSuccess && (
        <div
          className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4"
          onClick={() => setShowCbSuccess(false)}
        >
          <div
            className="bg-white rounded-2xl border border-slate-100 w-full max-w-md p-6 text-center shadow-2xl"
            onClick={(e) => e.stopPropagation()}
          >
            <div className="w-16 h-16 bg-emerald-100 text-emerald-600 rounded-full flex items-center justify-center mx-auto mb-4 text-3xl font-bold">
              ✓
            </div>
            <h3 className="text-xl font-bold text-[#0a192f] mb-1">Bill Completed!</h3>
            <p className="text-xs text-slate-600 mb-5">
              Invoice has been generated and recorded in Completed Bills.
            </p>
            <button
              type="button"
              onClick={() => setShowCbSuccess(false)}
              className="w-full py-2.5 bg-[#005af5] text-white font-bold rounded-xl text-sm"
            >
              Done
            </button>
          </div>
        </div>
      )}

      {/* =================================================================
          MODAL 3: TAX INVOICE PREVIEW & EDIT (matching lines 816-905)
         ================================================================= */}
      {taxInvoiceTarget && (
        <div
          className="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center p-4"
          onClick={() => setTaxInvoiceTarget(null)}
        >
          <div
            className="bg-[#f8fafc] border border-slate-200 rounded-2xl shadow-xl w-full max-w-6xl max-h-[92vh] overflow-hidden flex flex-col"
            onClick={(e) => e.stopPropagation()}
          >
            <div className="p-4 border-b border-slate-200 flex justify-between items-center bg-white">
              <h3 className="text-lg font-bold text-[#0a192f]">Invoice Preview &amp; Edit</h3>
              <button
                type="button"
                onClick={() => setTaxInvoiceTarget(null)}
                className="text-slate-500 hover:text-slate-800 p-1"
              >
                <X size={18} />
              </button>
            </div>

            <div className="p-4 overflow-y-auto flex-1 grid grid-cols-1 lg:grid-cols-2 gap-4">
              <div className="bg-white border border-slate-200 rounded-xl p-4 space-y-3 text-xs">
                <h4 className="font-bold text-sm text-slate-800">Edit Invoice Details</h4>
                <div className="grid grid-cols-2 gap-3">
                  <div>
                    <label className="block text-slate-600 mb-1">Invoice Number</label>
                    <input
                      type="text"
                      value={invNo}
                      onChange={(e) => setInvNo(e.target.value)}
                      className="w-full border border-slate-300 rounded px-3 py-2"
                    />
                  </div>
                  <div>
                    <label className="block text-slate-600 mb-1">Invoice Date</label>
                    <input
                      type="date"
                      value={invDate}
                      onChange={(e) => setInvDate(e.target.value)}
                      className="w-full border border-slate-300 rounded px-3 py-2"
                    />
                  </div>
                </div>
                <div>
                  <label className="block text-slate-600 mb-1">Name</label>
                  <input
                    type="text"
                    value={invName}
                    onChange={(e) => setInvName(e.target.value)}
                    className="w-full border border-slate-300 rounded px-3 py-2"
                  />
                </div>
                <div>
                  <label className="block text-slate-600 mb-1">Address</label>
                  <textarea
                    rows={2}
                    value={invAddr}
                    onChange={(e) => setInvAddr(e.target.value)}
                    className="w-full border border-slate-300 rounded px-3 py-2"
                  />
                </div>
                <div className="grid grid-cols-2 gap-3">
                  <div>
                    <label className="block text-slate-600 mb-1">City</label>
                    <input
                      type="text"
                      value={invCity}
                      onChange={(e) => setInvCity(e.target.value)}
                      className="w-full border border-slate-300 rounded px-3 py-2"
                    />
                  </div>
                  <div>
                    <label className="block text-slate-600 mb-1">Amount (Taxable Value)</label>
                    <input
                      type="number"
                      min={0}
                      step="0.01"
                      value={invRate}
                      onChange={(e) => setInvRate(Number(e.target.value))}
                      className="w-full border border-slate-300 rounded px-3 py-2"
                    />
                  </div>
                </div>
                <div>
                  <label className="block text-slate-600 mb-1">Description</label>
                  <input
                    type="text"
                    value={invDesc}
                    onChange={(e) => setInvDesc(e.target.value)}
                    className="w-full border border-slate-300 rounded px-3 py-2"
                  />
                </div>
                <div className="grid grid-cols-2 gap-3">
                  <div>
                    <label className="block text-slate-600 mb-1">HSN/SAC</label>
                    <input
                      type="text"
                      value={invHsn}
                      onChange={(e) => setInvHsn(e.target.value)}
                      className="w-full border border-slate-300 rounded px-3 py-2"
                    />
                  </div>
                  <div>
                    <label className="block text-slate-600 mb-1">Payment Mode</label>
                    <select
                      value={invMode}
                      onChange={(e) => setInvMode(e.target.value)}
                      className="w-full border border-slate-300 rounded px-3 py-2"
                    >
                      <option>Cash</option>
                      <option>Online payment</option>
                      <option>Card</option>
                      <option>UPI</option>
                      <option>Auto-Paid</option>
                      <option>Other</option>
                    </select>
                  </div>
                </div>
                <div className="grid grid-cols-2 gap-3">
                  <div>
                    <label className="block text-slate-600 mb-1">CGST Tax Rate (%)</label>
                    <input
                      type="number"
                      min={0}
                      step="0.01"
                      value={invCgst}
                      onChange={(e) => setInvCgst(Number(e.target.value))}
                      className="w-full border border-slate-300 rounded px-3 py-2"
                    />
                  </div>
                  <div>
                    <label className="block text-slate-600 mb-1">SGST Tax Rate (%)</label>
                    <input
                      type="number"
                      min={0}
                      step="0.01"
                      value={invSgst}
                      onChange={(e) => setInvSgst(Number(e.target.value))}
                      className="w-full border border-slate-300 rounded px-3 py-2"
                    />
                  </div>
                </div>
                <div>
                  <label className="block text-slate-600 mb-1">Bank Details</label>
                  <textarea
                    rows={3}
                    value={invBank}
                    onChange={(e) => setInvBank(e.target.value)}
                    className="w-full border border-slate-300 rounded px-3 py-2"
                  />
                </div>
              </div>

              {/* Right Preview */}
              <div className="bg-white border border-slate-200 rounded-xl p-5 space-y-4">
                <div className="flex justify-between items-start border-b border-slate-200 pb-4 gap-4">
                  <div className="flex items-start gap-3">
                    <BrandLogo size="sm" />
                    <div>
                      <p className="font-black text-base text-[#0a192f]">CENTRE FOR SPORTS SCIENCE</p>
                      <p className="text-xs text-slate-500">Sri Kanteerava Outdoor Stadium, Bangalore</p>
                    </div>
                  </div>
                  <div className="text-right">
                    <p className="font-black text-sm text-[#005af5]">TAX INVOICE</p>
                    <p className="text-xs text-slate-600">No: {invNo}</p>
                    <p className="text-xs text-slate-600">Date: {invDate}</p>
                  </div>
                </div>

                <div className="text-xs space-y-1">
                  <p className="font-bold text-slate-500 uppercase">Billed To</p>
                  <p className="font-bold text-sm text-[#0a192f]">{invName}</p>
                  {invAddr && <p className="text-slate-600">{invAddr}</p>}
                  <p className="text-slate-600">{invCity}</p>
                </div>

                <table className="w-full text-xs border border-slate-200">
                  <thead className="bg-slate-100">
                    <tr>
                      <th className="p-2 text-left">Description</th>
                      <th className="p-2 text-center">HSN/SAC</th>
                      <th className="p-2 text-right">Amount</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr className="border-t border-slate-200">
                      <td className="p-2">{invDesc}</td>
                      <td className="p-2 text-center">{invHsn}</td>
                      <td className="p-2 text-right font-semibold">{formatMoneyInr(invRate)}</td>
                    </tr>
                  </tbody>
                </table>

                <div className="text-xs space-y-1 border-t border-slate-200 pt-3">
                  <div className="flex justify-between">
                    <span>Taxable Value</span>
                    <span>{formatMoneyInr(invRate)}</span>
                  </div>
                  <div className="flex justify-between">
                    <span>CGST ({invCgst}%)</span>
                    <span>{formatMoneyInr(invCgstAmt)}</span>
                  </div>
                  <div className="flex justify-between">
                    <span>SGST ({invSgst}%)</span>
                    <span>{formatMoneyInr(invSgstAmt)}</span>
                  </div>
                  <div className="flex justify-between font-black text-sm text-[#0a192f] border-t border-slate-200 pt-2">
                    <span>Total Invoice Value</span>
                    <span>{formatMoneyInr(invGrandTotal)}</span>
                  </div>
                  <p className="text-[11px] text-slate-500 pt-1">
                    In words: {amountToIndianWords(invGrandTotal)}
                  </p>
                </div>

                <div className="bg-slate-50 border border-slate-200 rounded-lg p-3 text-[11px] text-slate-600 whitespace-pre-line">
                  {invBank}
                </div>
                {invRef && <p className="text-xs text-slate-500">Ref: {invRef}</p>}
                {invRemarks && <p className="text-xs text-slate-500">Remarks: {invRemarks}</p>}
              </div>
            </div>

            <div className="p-3 border-t border-slate-200 flex justify-end gap-2 bg-white">
              <button
                type="button"
                onClick={() => window.print()}
                className="px-4 py-2 rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-100 text-sm inline-flex items-center gap-1.5"
              >
                <Printer size={15} />
                Print
              </button>
              <button
                type="button"
                onClick={() => setTaxInvoiceTarget(null)}
                className="px-4 py-2 rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-100 text-sm"
              >
                Cancel
              </button>
              <button
                type="button"
                onClick={handleGenerateTaxInvoice}
                className="px-4 py-2 rounded-lg bg-blue-600 text-white hover:bg-blue-500 text-sm font-semibold"
              >
                Generate Invoice
              </button>
            </div>
          </div>
        </div>
      )}

      {/* =================================================================
          MODAL 4: PAYMENT HISTORY MODAL (matching lines 780-814)
         ================================================================= */}
      {historyTargetName && (
        <div
          className="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center p-4"
          onClick={() => setHistoryTargetName(null)}
        >
          <div
            className="bg-white rounded-2xl shadow-2xl border border-slate-200 w-full max-w-3xl overflow-hidden"
            onClick={(e) => e.stopPropagation()}
          >
            <div className="px-6 py-4 border-b border-slate-100 flex justify-between items-center bg-slate-50">
              <div>
                <h3 className="text-xl font-bold text-[#0a192f]">
                  Payment History: {historyTargetName}
                </h3>
                <p className="text-xs text-slate-500 mt-0.5">
                  Full history of single-session payments
                </p>
              </div>
              <button
                type="button"
                onClick={() => setHistoryTargetName(null)}
                className="text-slate-400 hover:text-slate-700 p-1"
              >
                <X size={18} />
              </button>
            </div>
            <div className="px-6 py-6 max-h-[60vh] overflow-y-auto">
              <table className="w-full text-left border-collapse">
                <thead>
                  <tr className="text-slate-500 text-xs font-bold uppercase tracking-wider border-b border-slate-200">
                    <th className="pb-3 pr-4">Date</th>
                    <th className="pb-3 pr-4">Amount</th>
                    <th className="pb-3 pr-4">Mode</th>
                    <th className="pb-3 text-right">Actions</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {historyRecords.map((r) => (
                    <tr key={r.id}>
                      <td className="py-3 pr-4 text-xs font-medium text-slate-700">
                        {r.payment_date}
                      </td>
                      <td className="py-3 pr-4 text-xs text-emerald-600 font-bold">
                        {formatMoneyInr(r.amount_paid)}
                      </td>
                      <td className="py-3 pr-4 text-xs text-slate-500">{r.payment_mode}</td>
                      <td className="py-3 text-right">
                        <button
                          type="button"
                          onClick={() => {
                            setHistoryTargetName(null);
                            openTaxInvoiceModal(r);
                          }}
                          className="px-2.5 py-1 bg-amber-100 text-amber-700 text-xs rounded border border-amber-200 font-bold"
                        >
                          {r.is_invoice_generated ? 'View' : 'Invoice'}
                        </button>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <div className="px-6 py-4 bg-slate-50 border-t border-slate-100 flex justify-end">
              <button
                type="button"
                onClick={() => setHistoryTargetName(null)}
                className="bg-white hover:bg-slate-100 text-[#0a192f] px-5 py-2 rounded-xl text-sm font-semibold border border-slate-200"
              >
                Close
              </button>
            </div>
          </div>
        </div>
      )}

      {/* =================================================================
          MODAL 5: ADD EXPENDITURE MODAL (matching lines 2208-2275)
         ================================================================= */}
      {showAddExp && (
        <div
          className="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center p-4"
          onClick={() => setShowAddExp(false)}
        >
          <div
            className="bg-white rounded-2xl shadow-2xl border border-slate-200 w-full max-w-lg overflow-hidden"
            onClick={(e) => e.stopPropagation()}
          >
            <div className="p-4 border-b border-slate-100 flex justify-between items-center bg-slate-50">
              <h3 className="text-lg font-bold text-[#0a192f]">Add Expenditure / Purchase Bill</h3>
              <button
                type="button"
                onClick={() => setShowAddExp(false)}
                className="text-slate-500 hover:text-slate-800"
              >
                <X size={18} />
              </button>
            </div>

            <form onSubmit={handleSaveExpenditure} className="p-6 space-y-4">
              <div>
                <label className="block text-xs font-bold text-slate-600 uppercase mb-1">
                  Bill Name / Description
                </label>
                <input
                  type="text"
                  required
                  value={expBillName}
                  onChange={(e) => setExpBillName(e.target.value)}
                  placeholder="e.g. Physio Tape & Consumables Restock"
                  className="w-full bg-slate-50 border border-slate-300 rounded-lg px-3 py-2 text-sm text-[#0a192f]"
                />
              </div>

              <div className="space-y-2">
                <div className="flex justify-between items-center">
                  <label className="text-xs font-bold text-slate-600 uppercase">Items</label>
                  <button
                    type="button"
                    onClick={() =>
                      setExpItems((prev) => [...prev, { product_name: '', amount: '' }])
                    }
                    className="text-xs font-bold text-blue-600 hover:underline"
                  >
                    + Add Item
                  </button>
                </div>

                {expItems.map((item, idx) => (
                  <div key={idx} className="flex items-center gap-2">
                    <input
                      type="text"
                      required
                      value={item.product_name}
                      onChange={(e) =>
                        setExpItems((prev) =>
                          prev.map((row, i) =>
                            i === idx ? { ...row, product_name: e.target.value } : row
                          )
                        )
                      }
                      placeholder="Product name"
                      className="flex-1 bg-slate-50 border border-slate-300 rounded-lg px-3 py-2 text-xs"
                    />
                    <input
                      type="number"
                      required
                      min="0"
                      step="0.01"
                      value={item.amount}
                      onChange={(e) =>
                        setExpItems((prev) =>
                          prev.map((row, i) =>
                            i === idx ? { ...row, amount: e.target.value } : row
                          )
                        )
                      }
                      placeholder="Amount"
                      className="w-28 bg-slate-50 border border-slate-300 rounded-lg px-3 py-2 text-xs"
                    />
                    {expItems.length > 1 && (
                      <button
                        type="button"
                        onClick={() => setExpItems((prev) => prev.filter((_, i) => i !== idx))}
                        className="text-red-500 hover:text-red-700 p-1"
                      >
                        <Trash2 size={14} />
                      </button>
                    )}
                  </div>
                ))}
              </div>

              <div className="pt-2 flex justify-end gap-2">
                <button
                  type="button"
                  onClick={() => setShowAddExp(false)}
                  className="px-4 py-2 rounded-lg border border-slate-200 text-slate-700 text-sm font-semibold"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="px-4 py-2 rounded-lg bg-[#005af5] hover:bg-blue-600 text-white text-sm font-bold"
                >
                  Save Expenditure
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
};
