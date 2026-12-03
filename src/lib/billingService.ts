export interface CompletedBillRecord {
  id: string;
  registration_id: number | string;
  full_name: string;
  phone: string;
  category: string;
  amount_paid: number;
  payment_mode: string;
  payment_date: string;
  utr_no?: string;
  description?: string;
  address?: string;
  city?: string;
  state?: string;
  postal_code?: string;
  is_invoice_generated: boolean;
  is_mail_sent: boolean;
  invoice_id?: string;
  cgst_rate?: number;
  sgst_rate?: number;
  hsn_sac?: string;
  bank_details?: string;
  remarks?: string;
}

export interface ExpenditureBillItem {
  product_name: string;
  amount: number;
}

export interface LegacyExpenditureRecord {
  id: string;
  bill_name: string;
  total_amount: number;
  items: ExpenditureBillItem[];
  created_at: string;
}

const KEYS = {
  completedBills: 'sixs_legacy_completed_bills_v1',
  expenditures: 'sixs_legacy_expenditures_v1',
};

function readJson<T>(key: string, fallback: T): T {
  try {
    const raw = localStorage.getItem(key);
    if (!raw) return fallback;
    return JSON.parse(raw) as T;
  } catch {
    return fallback;
  }
}

function writeJson<T>(key: string, value: T): void {
  try {
    localStorage.setItem(key, JSON.stringify(value));
  } catch (err) {
    console.warn('Could not persist billing state:', err);
  }
}

export function loadCompletedBills(): CompletedBillRecord[] {
  return readJson<CompletedBillRecord[]>(KEYS.completedBills, []);
}

export function saveCompletedBills(rows: CompletedBillRecord[]): void {
  writeJson(KEYS.completedBills, rows);
}

export function loadLegacyExpenditures(): LegacyExpenditureRecord[] {
  return readJson<LegacyExpenditureRecord[]>(KEYS.expenditures, []);
}

export function saveLegacyExpenditures(rows: LegacyExpenditureRecord[]): void {
  writeJson(KEYS.expenditures, rows);
}

export function formatMoneyInr(val: number): string {
  const n = Number.isFinite(val) ? val : 0;
  return `₹${n.toLocaleString('en-IN', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  })}`;
}

export function computeGstBreakdown(amount: number, includeGst: boolean) {
  const safe = Number.isFinite(amount) && amount > 0 ? amount : 0;
  if (!includeGst) {
    return {
      baseAmount: safe,
      cgstAmount: 0,
      sgstAmount: 0,
      gstAmount: 0,
      totalAmount: safe,
    };
  }
  const gstAmount = +(safe * 0.18).toFixed(2);
  const cgstAmount = +(gstAmount / 2).toFixed(2);
  const sgstAmount = +(gstAmount / 2).toFixed(2);
  return {
    baseAmount: safe,
    cgstAmount,
    sgstAmount,
    gstAmount,
    totalAmount: +(safe + gstAmount).toFixed(2),
  };
}

export function amountToIndianWords(amount: number): string {
  const num = Math.floor(Math.max(0, amount));
  if (num === 0) return 'Zero Rupees Only';

  const ones = [
    '',
    'One',
    'Two',
    'Three',
    'Four',
    'Five',
    'Six',
    'Seven',
    'Eight',
    'Nine',
    'Ten',
    'Eleven',
    'Twelve',
    'Thirteen',
    'Fourteen',
    'Fifteen',
    'Sixteen',
    'Seventeen',
    'Eighteen',
    'Nineteen',
  ];
  const tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

  const twoDigit = (n: number) =>
    n < 20 ? ones[n] : `${tens[Math.floor(n / 10)]}${n % 10 ? ` ${ones[n % 10]}` : ''}`;

  const parts: string[] = [];
  const crore = Math.floor(num / 10_000_000);
  const lakh = Math.floor((num % 10_000_000) / 100_000);
  const thousand = Math.floor((num % 100_000) / 1000);
  const hundred = Math.floor((num % 1000) / 100);
  const rem = num % 100;

  if (crore) parts.push(`${twoDigit(crore)} Crore`);
  if (lakh) parts.push(`${twoDigit(lakh)} Lakh`);
  if (thousand) parts.push(`${twoDigit(thousand)} Thousand`);
  if (hundred) parts.push(`${ones[hundred]} Hundred`);
  if (rem) parts.push(`${parts.length > 0 ? 'and ' : ''}${twoDigit(rem)}`);

  return `${parts.join(' ').trim()} Rupees Only`;
}

export function buildExpendituresCsv(rows: LegacyExpenditureRecord[]): string {
  const headers = ['Bill Name', 'Items Breakdown', 'Total Amount (INR)', 'Date Added'];
  const escape = (v: unknown) => {
    const s = String(v ?? '');
    return s.includes(',') || s.includes('"') || s.includes('\n')
      ? `"${s.replace(/"/g, '""')}"`
      : s;
  };
  const body = rows.map((r) => [
    r.bill_name,
    r.items.map((i) => `${i.product_name}: ${i.amount.toFixed(2)}`).join(' | '),
    r.total_amount.toFixed(2),
    r.created_at,
  ]);
  return [headers.join(','), ...body.map((row) => row.map(escape).join(','))].join('\n');
}
