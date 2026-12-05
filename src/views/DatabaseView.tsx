import React, { useState, useEffect } from 'react';
import { 
  Database, 
  Table, 
  CheckCircle, 
  Copy, 
  Check, 
  ExternalLink, 
  RefreshCw, 
  AlertTriangle, 
  FileCode, 
  Layers, 
  Search,
  Sparkles,
  X
} from 'lucide-react';
import { isSupabaseConfigured } from '../lib/supabase';
import { apiGetDbStatus, DbStatusResponse } from '../lib/db';
import { MISSING_TABLES_SQL } from '../lib/sqlScripts';

interface TableMeta {
  name: string;
  category: 'Core & Org' | 'Clinical & Science' | 'Athletes & Billing' | 'Operations & IT';
  desc: string;
}

const TABLE_METADATA: Record<string, { category: TableMeta['category']; desc: string }> = {
  departments: { category: 'Core & Org', desc: 'Physio, Biomechanics, SNC, Nutrition, Psych, Medical' },
  branches: { category: 'Core & Org', desc: 'Bengaluru, Chennai, Mysuru high performance facility hubs' },
  app_roles: { category: 'Core & Org', desc: 'Application role registry, UI access permissions, icons' },
  profiles: { category: 'Core & Org', desc: 'User profiles linked to Supabase Auth credentials' },
  staff: { category: 'Core & Org', desc: 'Specialist physicians, HODs, strength coaches roster' },
  user_department_mapping: { category: 'Core & Org', desc: 'Cross-department clinician & consultant allocations' },
  
  registrations: { category: 'Athletes & Billing', desc: 'Athletes, interns, visitors, and patient registrations' },
  packages: { category: 'Athletes & Billing', desc: 'Rehabilitation packs and athletic training programs' },
  patient_packages: { category: 'Athletes & Billing', desc: 'Purchased packages, remaining sessions & validity' },
  session_allocations: { category: 'Athletes & Billing', desc: 'Clinical consultations, therapy sessions & scheduler' },
  treatment_prices: { category: 'Athletes & Billing', desc: 'Tariff master, procedural fees and clinical add-ons' },
  invoices: { category: 'Athletes & Billing', desc: 'Billing receipts, DYES sponsorships, and installments' },
  invoice_lines: { category: 'Athletes & Billing', desc: 'Itemized procedural lines, tax, and package lines' },
  expenditures: { category: 'Athletes & Billing', desc: 'Clinic operational expenditure bills and vouchers' },
  group_sessions: { category: 'Athletes & Billing', desc: 'High performance group conditioning and squad sessions' },

  physio_cases: { category: 'Clinical & Science', desc: 'Master clinical rehabilitation records and diagnoses' },
  physio_session_reports: { category: 'Clinical & Science', desc: 'SOAP notes, ROM/MMT dynamometry, subjective tests' },
  snc_session_reports: { category: 'Clinical & Science', desc: 'Strength, power, velocity and RPE session reports' },
  biomech_cases: { category: 'Clinical & Science', desc: '3D motion capture, force plate and kinematic data' },

  leave_requests: { category: 'Operations & IT', desc: 'Staff leave applications, approvals and substitutions' },
  staff_attendance: { category: 'Operations & IT', desc: 'Duty clock-in / clock-out punches and duty logs' },
  office_locations: { category: 'Operations & IT', desc: 'In Office workstation locations and geo-fence coordinates' },
  app_settings: { category: 'Operations & IT', desc: 'Attendance deadlines, leave policy, rules, forms and profile settings' },
  staff_holidays: { category: 'Operations & IT', desc: 'National, festival, and centre mandatory holidays' },
  cross_department_meetings: { category: 'Operations & IT', desc: 'Interdisciplinary case conferences and clinical rounds' },
  it_tickets: { category: 'Operations & IT', desc: 'IT support requests, hardware faults & report unlocks' },
  inventory_items: { category: 'Operations & IT', desc: 'Medical consumables, clinical tape, and rehab supplies' },
  frontdesk_inventory_items: { category: 'Operations & IT', desc: 'Front desk clinical supply catalog & stock levels' },
  joining_submissions: { category: 'Operations & IT', desc: 'Public joining form submissions, KYC, and candidate onboarding' },
  messages: { category: 'Operations & IT', desc: 'Internal staff notices, clinic broadcasts, dispatch alerts' },
  promotions: { category: 'Operations & IT', desc: 'Staff performance appraisals, salary revisions, promotions' },
  transfers: { category: 'Operations & IT', desc: 'Patient and athlete inter-facility & inter-dept transfers' }
};

export const DatabaseView: React.FC = () => {
  const [copiedMissing, setCopiedMissing] = useState(false);
  const [copiedSchema, setCopiedSchema] = useState(false);
  const [showSqlModal, setShowSqlModal] = useState(false);
  const [search, setSearch] = useState('');
  const [filterCategory, setFilterCategory] = useState<string>('All');
  const [isLoading, setIsLoading] = useState(false);
  const [dbStatus, setDbStatus] = useState<DbStatusResponse | null>(null);

  const fetchStatus = async () => {
    setIsLoading(true);
    try {
      const res = await apiGetDbStatus();
      setDbStatus(res);
    } catch (e) {
      console.warn('Error fetching DB status:', e);
    } finally {
      setIsLoading(false);
    }
  };

  useEffect(() => {
    fetchStatus();
  }, []);

  const copyMissingSql = () => {
    navigator.clipboard.writeText(MISSING_TABLES_SQL);
    setCopiedMissing(true);
    setTimeout(() => setCopiedMissing(false), 2500);
  };

  const copySchemaPath = () => {
    navigator.clipboard.writeText('supabase/schema.sql');
    setCopiedSchema(true);
    setTimeout(() => setCopiedSchema(false), 2000);
  };

  // Compile list of tables with metadata
  const tablesList = (dbStatus?.tables || Object.keys(TABLE_METADATA).map(name => ({
    name,
    status: 'live' as const,
    count: 0,
    error: null
  }))).map(t => {
    const meta = TABLE_METADATA[t.name] || { category: 'Operations & IT' as const, desc: 'Application table' };
    return {
      ...t,
      category: meta.category,
      desc: meta.desc
    };
  });

  const filteredTables = tablesList.filter(t => {
    const matchesSearch = t.name.toLowerCase().includes(search.toLowerCase()) ||
      t.desc.toLowerCase().includes(search.toLowerCase()) ||
      t.category.toLowerCase().includes(search.toLowerCase());
    const matchesCategory = filterCategory === 'All' || t.category === filterCategory;
    return matchesSearch && matchesCategory;
  });

  const liveCount = dbStatus?.liveCount ?? tablesList.filter(t => t.status === 'live').length;
  const missingCount = dbStatus?.missingCount ?? tablesList.filter(t => t.status === 'missing').length;

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
        <div>
          <div className="flex items-center gap-2">
            <span className="p-2 bg-blue-50 text-blue-600 rounded-xl">
              <Database className="w-5 h-5" />
            </span>
            <div>
              <h2 className="text-xl font-bold text-slate-900">Supabase Cloud Database Hub</h2>
              <p className="text-xs text-slate-500">Live PostgreSQL schema tables, row counts, and real-time cloud data synchronization</p>
            </div>
          </div>
        </div>
        <div className="flex items-center gap-2">
          <button
            onClick={fetchStatus}
            disabled={isLoading}
            className="px-3.5 py-2 bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 rounded-xl text-xs font-bold transition flex items-center gap-2 shadow-2xs"
          >
            <RefreshCw className={`w-3.5 h-3.5 text-slate-500 ${isLoading ? 'animate-spin' : ''}`} />
            Refresh
          </button>
          <a
            href="https://supabase.com/dashboard/project/tzeafsnbrlsdqgmvcybk/sql"
            target="_blank"
            rel="noreferrer"
            className="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-2 shadow-sm"
          >
            <ExternalLink className="w-4 h-4" /> Open Supabase SQL Editor
          </a>
        </div>
      </div>

      {/* Supabase Status Summary Banner */}
      <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div className="p-5 rounded-2xl bg-white border border-slate-200 shadow-xs flex items-center gap-4">
          <div className="w-12 h-12 rounded-xl bg-emerald-100 text-emerald-700 flex items-center center justify-center shrink-0">
            <CheckCircle className="w-6 h-6" />
          </div>
          <div>
            <p className="text-2xs uppercase font-bold text-slate-400 tracking-wider">Live & Synced Tables</p>
            <h3 className="text-2xl font-black text-slate-800">{liveCount} <span className="text-xs font-semibold text-slate-400">/ 27 Total</span></h3>
            <p className="text-3xs text-emerald-600 font-semibold mt-0.5">Actively saving to cloud PostgreSQL</p>
          </div>
        </div>

        <div className="p-5 rounded-2xl bg-white border border-slate-200 shadow-xs flex items-center gap-4">
          <div className={`w-12 h-12 rounded-xl flex items-center center justify-center shrink-0 ${
            missingCount === 0 ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700'
          }`}>
            {missingCount === 0 ? <Sparkles className="w-6 h-6" /> : <AlertTriangle className="w-6 h-6" />}
          </div>
          <div>
            <p className="text-2xs uppercase font-bold text-slate-400 tracking-wider">Pending Migrations</p>
            <h3 className="text-2xl font-black text-slate-800">{missingCount}</h3>
            <p className="text-3xs text-slate-500 font-medium mt-0.5">
              {missingCount === 0 ? 'All 27 tables live in Supabase!' : 'Run migration script in SQL editor'}
            </p>
          </div>
        </div>

        <div className="p-5 rounded-2xl bg-white border border-slate-200 shadow-xs flex flex-col justify-between">
          <div>
            <p className="text-2xs uppercase font-bold text-slate-400 tracking-wider">One-Click Actions</p>
            <p className="text-xs text-slate-600 font-medium mt-1">Copy ready-to-run SQL for Supabase SQL Editor</p>
          </div>
          <div className="flex gap-2 mt-3">
            <button
              onClick={copyMissingSql}
              className="flex-1 px-3 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-xs font-bold transition flex items-center justify-center gap-1.5 shadow-2xs"
            >
              {copiedMissing ? <Check className="w-3.5 h-3.5 text-white" /> : <Copy className="w-3.5 h-3.5" />}
              <span>{copiedMissing ? 'Copied SQL!' : 'Copy Migration SQL'}</span>
            </button>
            <button
              onClick={() => setShowSqlModal(true)}
              className="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg text-xs font-bold transition flex items-center gap-1.5"
            >
              <FileCode className="w-3.5 h-3.5 text-slate-600" />
              <span>View SQL</span>
            </button>
          </div>
        </div>
      </div>

      {/* Migration Alert Banner if missing tables exist */}
      {missingCount > 0 && (
        <div className="p-4 rounded-xl bg-amber-50/80 border border-amber-200 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
          <div className="flex items-center gap-3">
            <AlertTriangle className="w-5 h-5 text-amber-600 shrink-0" />
            <div>
              <h4 className="text-xs font-bold text-amber-900">
                {missingCount} tables need SQL creation in your Supabase Dashboard
              </h4>
              <p className="text-3xs text-amber-700 mt-0.5">
                The software is ready to save to them. Simply click "Copy Migration SQL", paste into Supabase SQL Editor, and hit Run.
              </p>
            </div>
          </div>
          <button
            onClick={copyMissingSql}
            className="px-3 py-1.5 bg-amber-600 hover:bg-amber-700 text-white rounded-lg text-xs font-bold transition flex items-center gap-1.5 shrink-0 shadow-2xs"
          >
            {copiedMissing ? <Check className="w-3.5 h-3.5 text-white" /> : <Copy className="w-3.5 h-3.5" />}
            <span>{copiedMissing ? 'Copied SQL!' : 'Copy SQL Script'}</span>
          </button>
        </div>
      )}

      {/* Search & Category Filter */}
      <div className="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3 bg-white p-3 rounded-xl border border-slate-200">
        <div className="relative flex-1">
          <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
          <input
            type="text"
            placeholder="Search database tables..."
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            className="w-full pl-9 pr-3 py-1.5 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:outline-hidden focus:ring-1 focus:ring-blue-500"
          />
        </div>
        <div className="flex items-center gap-1.5 overflow-x-auto">
          {['All', 'Core & Org', 'Athletes & Billing', 'Clinical & Science', 'Operations & IT'].map(cat => (
            <button
              key={cat}
              onClick={() => setFilterCategory(cat)}
              className={`px-3 py-1.5 rounded-lg text-2xs font-bold transition whitespace-nowrap ${
                filterCategory === cat
                  ? 'bg-blue-600 text-white'
                  : 'bg-slate-100 text-slate-600 hover:bg-slate-200'
              }`}
            >
              {cat}
            </button>
          ))}
        </div>
      </div>

      {/* Database Tables Table */}
      <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div className="p-4 border-b border-slate-100 flex items-center justify-between">
          <div className="flex items-center gap-2">
            <Table className="w-4 h-4 text-blue-600" />
            <h3 className="font-bold text-slate-900 text-sm">PostgreSQL Schema Tables Directory</h3>
          </div>
          <span className="text-2xs font-bold text-slate-400 uppercase tracking-wider">{filteredTables.length} Tables Shown</span>
        </div>
        <div className="overflow-x-auto">
          <table className="w-full text-left text-xs">
            <thead className="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200">
              <tr>
                <th className="px-5 py-3">Table Name</th>
                <th className="px-5 py-3">Category</th>
                <th className="px-5 py-3">Live Status</th>
                <th className="px-5 py-3">Rows</th>
                <th className="px-5 py-3">Software Entity / Purpose</th>
                <th className="px-5 py-3">Database Engine</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {filteredTables.map((t) => (
                <tr key={t.name} className="hover:bg-slate-50/80 transition">
                  <td className="px-5 py-3.5 font-mono font-bold text-blue-700">{t.name}</td>
                  <td className="px-5 py-3.5">
                    <span className="px-2 py-0.5 rounded-md text-3xs font-bold bg-slate-100 text-slate-700">
                      {t.category}
                    </span>
                  </td>
                  <td className="px-5 py-3.5">
                    {t.status === 'live' ? (
                      <span className="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-3xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                        <span className="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse" />
                        Live & Synced
                      </span>
                    ) : (
                      <span className="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-3xs font-bold bg-amber-50 text-amber-700 border border-amber-200">
                        <span className="w-1.5 h-1.5 rounded-full bg-amber-500" />
                        Pending SQL Migration
                      </span>
                    )}
                  </td>
                  <td className="px-5 py-3.5 font-bold text-slate-700">
                    {t.status === 'live' ? `${t.count} rows` : '-'}
                  </td>
                  <td className="px-5 py-3.5 text-slate-600 max-w-md">{t.desc}</td>
                  <td className="px-5 py-3.5">
                    <span className="px-2 py-0.5 rounded-full text-3xs font-bold bg-slate-100 text-slate-600 font-mono">
                      PostgreSQL
                    </span>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>

      {/* SQL Migration Script Modal */}
      {showSqlModal && (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
          <div className="bg-white rounded-2xl max-w-3xl w-full max-h-[85vh] flex flex-col shadow-2xl border border-slate-200 overflow-hidden animate-in fade-in zoom-in-95 duration-150">
            <div className="p-4 border-b border-slate-200 flex items-center justify-between bg-slate-50">
              <div className="flex items-center gap-2">
                <FileCode className="w-5 h-5 text-blue-600" />
                <div>
                  <h3 className="font-bold text-slate-900 text-sm">Supabase PostgreSQL Migration SQL</h3>
                  <p className="text-3xs text-slate-500">Run this script in the Supabase Dashboard SQL Editor</p>
                </div>
              </div>
              <button
                onClick={() => setShowSqlModal(false)}
                className="p-1 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-200 transition"
              >
                <X className="w-5 h-5" />
              </button>
            </div>
            <div className="p-4 overflow-y-auto flex-1 bg-slate-900 text-slate-100 font-mono text-xs leading-relaxed">
              <pre>{MISSING_TABLES_SQL}</pre>
            </div>
            <div className="p-4 border-t border-slate-200 flex items-center justify-between bg-slate-50">
              <span className="text-xs text-slate-500 font-medium">9 tables with RLS and default seeds</span>
              <div className="flex gap-2">
                <button
                  onClick={() => setShowSqlModal(false)}
                  className="px-4 py-2 border border-slate-200 hover:bg-slate-100 text-slate-700 rounded-xl text-xs font-bold transition"
                >
                  Close
                </button>
                <button
                  onClick={copyMissingSql}
                  className="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-1.5 shadow-sm"
                >
                  {copiedMissing ? <Check className="w-4 h-4" /> : <Copy className="w-4 h-4" />}
                  <span>{copiedMissing ? 'Copied to Clipboard!' : 'Copy SQL Script'}</span>
                </button>
              </div>
            </div>
          </div>
        </div>
      )}
    </div>
  );
};
