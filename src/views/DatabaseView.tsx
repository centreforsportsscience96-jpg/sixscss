import React, { useState } from 'react';
import { Database, Table, Key, CheckCircle, Copy, Check, Terminal, ExternalLink } from 'lucide-react';
import { isSupabaseConfigured } from '../lib/supabase';

export const DatabaseView: React.FC = () => {
  const [copied, setCopied] = useState(false);

  const copySqlSchemaPath = () => {
    navigator.clipboard.writeText('supabase/schema.sql');
    setCopied(true);
    setTimeout(() => setCopied(false), 2000);
  };

  const tables = [
    { name: 'users', count: '10+', desc: 'System authentication, roles, password hashes' },
    { name: 'departments', count: '6', desc: 'Physio, Biomechanics, SNC, Nutrition, Psych, Medical' },
    { name: 'staff', count: '5+', desc: 'Specialist physicians, HODs, strength coaches' },
    { name: 'registrations', count: '500+', desc: 'Athletes, interns, visitors, billing categories' },
    { name: 'appointments', count: '120+', desc: 'Clinical consultations, therapy sessions' },
    { name: 'attendance', count: '1,200+', desc: 'Daily athlete & intern session attendance' },
    { name: 'staff_attendance', count: '850+', desc: 'Biometric daily duty clock-in / clock-out' },
    { name: 'invoices', count: '240+', desc: 'Billing receipts, DYES sponsorships, installments' },
    { name: 'packages', count: '12', desc: 'Rehab packs, athletic conditioning bundles' },
    { name: 'physio_cases', count: '80+', desc: 'Master clinical rehabilitation records' },
    { name: 'physio_session_reports', count: '310+', desc: 'SOAP notes, ROM/MMT dynamometry tables' }
  ];

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
        <div>
          <h2 className="text-xl font-bold text-slate-900">Supabase Cloud Database Hub</h2>
          <p className="text-xs text-slate-500">Monitor PostgreSQL database tables, inspect schema definitions, and verify connectivity.</p>
        </div>
        <a
          href="https://supabase.com/dashboard"
          target="_blank"
          rel="noreferrer"
          className="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-2 shadow-sm"
        >
          <ExternalLink className="w-4 h-4" /> Open Supabase Dashboard
        </a>
      </div>

      {/* Supabase Status Card */}
      <div className={`p-6 rounded-2xl border ${isSupabaseConfigured ? 'bg-emerald-50/50 border-emerald-200' : 'bg-amber-50/50 border-amber-200'}`}>
        <div className="flex items-start gap-4">
          <div className={`w-12 h-12 rounded-xl flex items-center justify-center font-bold text-xl ${
            isSupabaseConfigured ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700'
          }`}>
            <Database className="w-6 h-6" />
          </div>
          <div className="space-y-2 flex-1">
            <h3 className="font-bold text-slate-900 text-base">
              {isSupabaseConfigured ? 'Connected to Supabase PostgreSQL' : 'Supabase Credentials Setup Required'}
            </h3>
            <p className="text-xs text-slate-600">
              {isSupabaseConfigured
                ? 'Your platform is directly executing queries against your Supabase cloud PostgreSQL database.'
                : 'All table schemas, models, and queries have been prepared for Supabase. Open your .env file and paste your SUPABASE_URL, SUPABASE_ANON_KEY, and DATABASE_URL.'}
            </p>
            <div className="flex flex-wrap gap-2 pt-2">
              <button
                onClick={copySqlSchemaPath}
                className="px-3 py-1.5 bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 rounded-lg text-xs font-semibold flex items-center gap-1.5 shadow-2xs"
              >
                {copied ? <Check className="w-3.5 h-3.5 text-emerald-600" /> : <Copy className="w-3.5 h-3.5 text-slate-400" />}
                <span>Copy Schema File: <code className="text-blue-600">supabase/schema.sql</code></span>
              </button>
            </div>
          </div>
        </div>
      </div>

      {/* Database Tables Overview */}
      <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div className="p-4 border-b border-slate-100 flex items-center justify-between">
          <div className="flex items-center gap-2">
            <Table className="w-4 h-4 text-blue-600" />
            <h3 className="font-bold text-slate-900 text-sm">PostgreSQL Schema Tables</h3>
          </div>
          <span className="text-2xs font-bold text-slate-400 uppercase tracking-wider">{tables.length} Total Tables</span>
        </div>
        <table className="w-full text-left text-xs">
          <thead className="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200">
            <tr>
              <th className="px-5 py-3">Table Name</th>
              <th className="px-5 py-3">Est. Rows</th>
              <th className="px-5 py-3">Description</th>
              <th className="px-5 py-3">Engine</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100">
            {tables.map((t) => (
              <tr key={t.name} className="hover:bg-slate-50/80 transition">
                <td className="px-5 py-3.5 font-mono font-bold text-blue-700">{t.name}</td>
                <td className="px-5 py-3.5 font-semibold text-slate-700">{t.count}</td>
                <td className="px-5 py-3.5 text-slate-600">{t.desc}</td>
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
  );
};
