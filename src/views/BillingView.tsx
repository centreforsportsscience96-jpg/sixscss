import React, { useState } from 'react';
import { Invoice } from '../types';
import { DEMO_INVOICES, DEMO_ATHLETES, DEMO_PACKAGES, supabase, isSupabaseConfigured } from '../lib/supabase';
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
  FileCheck
} from 'lucide-react';

export const BillingView: React.FC = () => {
  const [invoices, setInvoices] = useState<Invoice[]>(DEMO_INVOICES);
  const [statusFilter, setStatusFilter] = useState('All');
  const [search, setSearch] = useState('');
  const [showModal, setShowModal] = useState(false);
  const [viewInvoice, setViewInvoice] = useState<Invoice | null>(null);

  // New Invoice Form
  const [formData, setFormData] = useState({
    athlete_id: DEMO_ATHLETES[0].id,
    billed_to: DEMO_ATHLETES[0].full_name,
    treatment_desc: DEMO_PACKAGES[0].display_name,
    amount: DEMO_PACKAGES[0].price,
    discount: 0,
    payment_mode: 'UPI',
    payment_status: 'Paid' as 'Paid' | 'Pending',
    installment_plan: false
  });

  const handleCreateInvoice = async (e: React.FormEvent) => {
    e.preventDefault();
    const athlete = DEMO_ATHLETES.find(a => a.id === Number(formData.athlete_id)) || DEMO_ATHLETES[0];
    const total = Number(formData.amount);
    const disc = Number(formData.discount);
    const finalAmt = Math.max(0, total - disc);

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
      created_at: new Date().toISOString().split('T')[0],
      lines: [
        {
          description: formData.treatment_desc,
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
    setShowModal(false);
  };

  const filtered = invoices.filter(inv => {
    const matchSearch = inv.athlete_name.toLowerCase().includes(search.toLowerCase()) || inv.invoice_id.toLowerCase().includes(search.toLowerCase());
    const matchStatus = statusFilter === 'All' || inv.payment_status === statusFilter;
    return matchSearch && matchStatus;
  });

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h1 className="text-xl font-extrabold text-slate-900 tracking-tight flex items-center gap-2">
            <ReceiptText className="w-5 h-5 text-blue-600" />
            Billing, Invoices & Package Finance
          </h1>
          <p className="text-2xs text-slate-500 mt-0.5">
            Manage treatment fees, multi-session packages, DYES sponsorships, and tax invoices
          </p>
        </div>

        <button
          onClick={() => setShowModal(true)}
          className="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold shadow-sm transition flex items-center gap-1.5"
        >
          <Plus className="w-4 h-4" />
          Generate Invoice
        </button>
      </div>

      {/* Search & Filter */}
      <div className="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-2xs flex flex-col sm:flex-row gap-3 items-center justify-between">
        <div className="relative w-full sm:w-80">
          <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
          <input
            type="text"
            placeholder="Search invoice number or athlete..."
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            className="w-full pl-9 pr-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs text-slate-800 focus:outline-none focus:ring-2 focus:ring-blue-500"
          />
        </div>

        <div className="flex items-center gap-2">
          <Filter className="w-3.5 h-3.5 text-slate-400" />
          <span className="text-2xs font-semibold text-slate-500">Status:</span>
          <select
            value={statusFilter}
            onChange={(e) => setStatusFilter(e.target.value)}
            className="bg-slate-50 border border-slate-200 rounded-xl px-3 py-1.5 text-xs text-slate-800 font-medium focus:ring-2 focus:ring-blue-500"
          >
            <option value="All">All Statuses</option>
            <option value="Paid">Paid</option>
            <option value="Pending">Pending</option>
            <option value="Partially Paid">Partially Paid</option>
          </select>
        </div>
      </div>

      {/* Invoices Table */}
      <div className="bg-white rounded-2xl border border-slate-200/80 overflow-hidden shadow-2xs">
        <div className="overflow-x-auto">
          <table className="w-full text-left border-collapse">
            <thead>
              <tr className="bg-slate-50/80 border-b border-slate-200/80 text-3xs font-bold text-slate-500 uppercase tracking-wider">
                <th className="px-4 py-3">Invoice No</th>
                <th className="px-4 py-3">Athlete / Payer</th>
                <th className="px-4 py-3">Date</th>
                <th className="px-4 py-3">Amount</th>
                <th className="px-4 py-3">Payment Mode</th>
                <th className="px-4 py-3">Status</th>
                <th className="px-4 py-3 text-right">Receipt</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100 text-xs">
              {filtered.map((inv) => (
                <tr key={inv.id} className="hover:bg-slate-50/60 transition">
                  <td className="px-4 py-3 font-mono font-bold text-blue-600 text-2xs">
                    {inv.invoice_id}
                  </td>
                  <td className="px-4 py-3 font-bold text-slate-900">
                    {inv.athlete_name}
                    {inv.billed_to !== inv.athlete_name && (
                      <span className="block text-3xs font-normal text-slate-400">Billed to: {inv.billed_to}</span>
                    )}
                  </td>
                  <td className="px-4 py-3 text-slate-600 text-2xs">
                    {inv.created_at}
                  </td>
                  <td className="px-4 py-3 font-bold text-slate-900">
                    ₹{inv.final_amount.toLocaleString()}
                    {inv.discount_amount > 0 && (
                      <span className="block text-3xs text-emerald-600 font-normal">Disc: ₹{inv.discount_amount}</span>
                    )}
                  </td>
                  <td className="px-4 py-3 text-slate-700">
                    {inv.payment_mode}
                  </td>
                  <td className="px-4 py-3">
                    <span className={`px-2.5 py-0.5 rounded-full text-3xs font-bold ${
                      inv.payment_status === 'Paid'
                        ? 'bg-emerald-100 text-emerald-800'
                        : inv.payment_status === 'Pending'
                        ? 'bg-amber-100 text-amber-800'
                        : 'bg-blue-100 text-blue-800'
                    }`}>
                      {inv.payment_status}
                    </span>
                  </td>
                  <td className="px-4 py-3 text-right">
                    <button
                      onClick={() => setViewInvoice(inv)}
                      className="px-2.5 py-1 text-2xs font-semibold text-blue-600 hover:bg-blue-50 rounded-lg transition inline-flex items-center gap-1"
                    >
                      <Printer className="w-3 h-3" /> Print Receipt
                    </button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>

      {/* Invoice Generator Modal */}
      {showModal && (
        <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl border border-slate-200">
            <div className="flex items-center justify-between pb-3 border-b border-slate-100 mb-4">
              <h3 className="text-base font-bold text-slate-900 flex items-center gap-2">
                <ReceiptText className="w-4 h-4 text-blue-600" />
                Generate New Tax Invoice
              </h3>
              <button onClick={() => setShowModal(false)} className="text-slate-400 hover:text-slate-600">
                <X className="w-5 h-5" />
              </button>
            </div>

            <form onSubmit={handleCreateInvoice} className="space-y-4 text-xs">
              <div>
                <label className="block text-slate-600 font-semibold mb-1">Select Athlete *</label>
                <select
                  value={formData.athlete_id}
                  onChange={(e) => {
                    const aid = Number(e.target.value);
                    const ath = DEMO_ATHLETES.find(a => a.id === aid);
                    setFormData({ ...formData, athlete_id: aid, billed_to: ath?.full_name || '' });
                  }}
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:outline-none"
                >
                  {DEMO_ATHLETES.map(a => (
                    <option key={a.id} value={a.id}>{a.full_name} ({a.athlete_uid})</option>
                  ))}
                </select>
              </div>

              <div>
                <label className="block text-slate-600 font-semibold mb-1">Billed To (Organization / Name)</label>
                <input
                  type="text"
                  value={formData.billed_to}
                  onChange={(e) => setFormData({ ...formData, billed_to: e.target.value })}
                  placeholder="Athlete Name, DYES, or Corporate Sponsor"
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:outline-none"
                />
              </div>

              <div>
                <label className="block text-slate-600 font-semibold mb-1">Treatment / Package Description *</label>
                <input
                  type="text"
                  required
                  value={formData.treatment_desc}
                  onChange={(e) => setFormData({ ...formData, treatment_desc: e.target.value })}
                  placeholder="e.g. 10-Session Physio Rehab Package"
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:outline-none"
                />
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-slate-600 font-semibold mb-1">Total Fee (₹) *</label>
                  <input
                    type="number"
                    required
                    value={formData.amount}
                    onChange={(e) => setFormData({ ...formData, amount: Number(e.target.value) })}
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:outline-none font-bold"
                  />
                </div>

                <div>
                  <label className="block text-slate-600 font-semibold mb-1">Discount (₹)</label>
                  <input
                    type="number"
                    value={formData.discount}
                    onChange={(e) => setFormData({ ...formData, discount: Number(e.target.value) })}
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:outline-none"
                  />
                </div>
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-slate-600 font-semibold mb-1">Payment Method</label>
                  <select
                    value={formData.payment_mode}
                    onChange={(e) => setFormData({ ...formData, payment_mode: e.target.value })}
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:outline-none"
                  >
                    <option value="UPI">UPI / GPay / PhonePe</option>
                    <option value="Credit Card">Credit / Debit Card</option>
                    <option value="Net Banking">Net Banking</option>
                    <option value="Cash">Cash</option>
                    <option value="Government Sponsored">Government Sponsored (DYES)</option>
                  </select>
                </div>

                <div>
                  <label className="block text-slate-600 font-semibold mb-1">Payment Status</label>
                  <select
                    value={formData.payment_status}
                    onChange={(e) => setFormData({ ...formData, payment_status: e.target.value as any })}
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:outline-none"
                  >
                    <option value="Paid">Paid in Full</option>
                    <option value="Pending">Payment Pending</option>
                  </select>
                </div>
              </div>

              <div className="p-3 bg-slate-50 rounded-xl flex items-center justify-between text-xs">
                <span className="font-semibold text-slate-600">Net Payable Amount:</span>
                <span className="text-base font-extrabold text-blue-600">
                  ₹{Math.max(0, formData.amount - formData.discount).toLocaleString()}
                </span>
              </div>

              <div className="pt-3 border-t border-slate-100 flex items-center justify-end gap-2">
                <button
                  type="button"
                  onClick={() => setShowModal(false)}
                  className="px-4 py-2 border border-slate-200 text-slate-600 rounded-xl hover:bg-slate-50 font-semibold"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="px-5 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl font-bold shadow-sm"
                >
                  Create Invoice
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Invoice Printable Receipt Modal */}
      {viewInvoice && (
        <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-lg w-full p-8 shadow-2xl border border-slate-200">
            <div className="flex justify-between items-start border-b border-slate-100 pb-4">
              <div>
                <div className="flex items-center gap-2">
                  <div className="w-8 h-8 rounded-lg bg-blue-600 text-white flex items-center justify-center font-black text-sm">
                    CSS
                  </div>
                  <div>
                    <h3 className="font-extrabold text-slate-900 text-sm">Centre for Sports Science</h3>
                    <p className="text-3xs text-slate-400">SIXS High Performance Network</p>
                  </div>
                </div>
              </div>
              <div className="text-right">
                <span className="text-xs font-mono font-bold text-blue-600">{viewInvoice.invoice_id}</span>
                <p className="text-3xs text-slate-400">Date: {viewInvoice.created_at}</p>
              </div>
            </div>

            <div className="py-4 space-y-4 text-xs">
              <div className="bg-slate-50 p-3.5 rounded-xl">
                <span className="text-3xs uppercase tracking-wider font-bold text-slate-400">Billed Athlete</span>
                <p className="font-bold text-slate-900 text-sm mt-0.5">{viewInvoice.athlete_name}</p>
                <p className="text-2xs text-slate-500">Payer: {viewInvoice.billed_to}</p>
              </div>

              <div className="border border-slate-100 rounded-xl overflow-hidden">
                <div className="bg-slate-50/80 px-3 py-2 text-3xs font-bold text-slate-500 uppercase flex justify-between">
                  <span>Description</span>
                  <span>Amount</span>
                </div>
                <div className="p-3 flex justify-between text-xs font-medium text-slate-800">
                  <span>{viewInvoice.lines?.[0]?.description || 'Sports Science Package / Consultation'}</span>
                  <span>₹{viewInvoice.total_amount.toLocaleString()}</span>
                </div>
                {viewInvoice.discount_amount > 0 && (
                  <div className="px-3 pb-2 flex justify-between text-2xs text-emerald-600">
                    <span>Discount</span>
                    <span>- ₹{viewInvoice.discount_amount.toLocaleString()}</span>
                  </div>
                )}
                <div className="bg-blue-50/50 p-3 border-t border-slate-100 flex justify-between font-bold text-slate-900">
                  <span>Total Amount Paid</span>
                  <span className="text-blue-600 text-sm">₹{viewInvoice.final_amount.toLocaleString()}</span>
                </div>
              </div>

              <div className="flex justify-between items-center text-2xs text-slate-500 pt-2">
                <span>Payment Mode: <strong>{viewInvoice.payment_mode}</strong></span>
                <span className="px-2 py-0.5 bg-emerald-100 text-emerald-800 rounded-full font-bold">
                  {viewInvoice.payment_status}
                </span>
              </div>
            </div>

            <div className="pt-4 border-t border-slate-100 flex justify-end gap-2">
              <button
                onClick={() => setViewInvoice(null)}
                className="px-4 py-2 border border-slate-200 text-slate-600 rounded-xl text-xs font-semibold hover:bg-slate-50"
              >
                Close
              </button>
              <button
                onClick={() => window.print()}
                className="px-4 py-2 bg-blue-600 text-white rounded-xl text-xs font-bold flex items-center gap-1.5 shadow-sm"
              >
                <Printer className="w-3.5 h-3.5" /> Print
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
};
