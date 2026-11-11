import React, { useState } from 'react';
import { Database, CheckCircle, AlertTriangle, Key, ExternalLink, X, Copy, Check } from 'lucide-react';
import { isSupabaseConfigured } from '../lib/supabase';

export const SupabaseBanner: React.FC = () => {
  const [isOpen, setIsOpen] = useState(false);
  const [copied, setCopied] = useState(false);
  const [dismissed, setDismissed] = useState(false);

  if (dismissed && !isOpen) return null;

  const copyPath = () => {
    navigator.clipboard.writeText('supabase/schema.sql');
    setCopied(true);
    setTimeout(() => setCopied(false), 2000);
  };

  return (
    <>
      <div className={`px-4 py-2.5 text-xs border-b transition-colors flex items-center justify-between ${
        isSupabaseConfigured 
          ? 'bg-emerald-50 text-emerald-900 border-emerald-200' 
          : 'bg-amber-50 text-amber-900 border-amber-200'
      }`}>
        <div className="flex items-center gap-2 max-w-5xl">
          {isSupabaseConfigured ? (
            <CheckCircle className="w-4 h-4 text-emerald-600 flex-shrink-0" />
          ) : (
            <Database className="w-4 h-4 text-amber-600 flex-shrink-0" />
          )}
          <span>
            {isSupabaseConfigured ? (
              <span className="font-medium">
                <strong>Supabase Live Connected:</strong> Authenticated with Supabase PostgreSQL cloud backend.
              </span>
            ) : (
              <span>
                <strong>Supabase Variables Ready in .env:</strong> Currently using local active state. Add your Supabase project keys in <code className="bg-amber-100 px-1 py-0.5 rounded font-mono text-amber-900">.env</code> to connect live database.
              </span>
            )}
          </span>
        </div>

        <div className="flex items-center gap-2">
          <button
            onClick={() => setIsOpen(true)}
            className="px-2.5 py-1 bg-white border border-amber-300 hover:bg-amber-100 rounded-md font-semibold text-amber-900 transition flex items-center gap-1 shadow-2xs"
          >
            <Key className="w-3 h-3" />
            Supabase Setup Guide
          </button>
          {!isSupabaseConfigured && (
            <button
              onClick={() => setDismissed(true)}
              className="text-amber-700 hover:text-amber-950 p-1"
              title="Dismiss"
            >
              <X className="w-3.5 h-3.5" />
            </button>
          )}
        </div>
      </div>

      {/* Setup Instructions Modal */}
      {isOpen && (
        <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl max-w-2xl w-full p-6 shadow-2xl border border-slate-200 overflow-hidden max-h-[90vh] flex flex-col">
            <div className="flex items-center justify-between pb-4 border-b border-slate-100">
              <div className="flex items-center gap-2.5">
                <div className="w-9 h-9 rounded-xl bg-emerald-500/10 flex items-center justify-center text-emerald-600">
                  <Database className="w-5 h-5" />
                </div>
                <div>
                  <h3 className="text-lg font-bold text-slate-900">Supabase Cloud Database Connection</h3>
                  <p className="text-xs text-slate-500">Step-by-step instructions to link this platform to your Supabase project</p>
                </div>
              </div>
              <button
                onClick={() => setIsOpen(false)}
                className="w-8 h-8 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 flex items-center justify-center"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            <div className="py-4 space-y-4 text-xs text-slate-700 overflow-y-auto">
              <div className="p-3.5 bg-blue-50/80 rounded-xl border border-blue-100">
                <h4 className="font-semibold text-blue-900 mb-1 flex items-center gap-1.5">
                  <span>Step 1: Obtain your credentials from Supabase</span>
                  <a
                    href="https://supabase.com/dashboard"
                    target="_blank"
                    rel="noreferrer"
                    className="inline-flex items-center gap-0.5 text-blue-600 hover:underline text-2xs ml-auto"
                  >
                    Open Supabase Dashboard <ExternalLink className="w-3 h-3" />
                  </a>
                </h4>
                <p className="text-blue-800 text-2xs leading-relaxed">
                  Go to <strong>Project Settings → API</strong>. Copy your <strong>Project URL</strong> and <strong>anon (public)</strong> API Key.
                </p>
              </div>

              <div className="p-3.5 bg-slate-50 rounded-xl border border-slate-200">
                <h4 className="font-semibold text-slate-900 mb-1">Step 2: Add credentials into your .env file</h4>
                <p className="text-2xs text-slate-600 mb-2">
                  Open the <code className="bg-slate-200 px-1 py-0.5 rounded font-mono">.env</code> file in the project root and fill in the values:
                </p>
                <pre className="bg-slate-900 text-slate-100 p-3 rounded-lg font-mono text-2xs overflow-x-auto">
{`VITE_SUPABASE_URL=https://your-project-ref.supabase.co
VITE_SUPABASE_ANON_KEY=eyJhbGciOi...your-anon-key`}
                </pre>
              </div>

              <div className="p-3.5 bg-emerald-50/80 rounded-xl border border-emerald-200">
                <h4 className="font-semibold text-emerald-900 mb-1 flex items-center justify-between">
                  <span>Step 3: Run Database Schema Migrations</span>
                  <button
                    onClick={copyPath}
                    className="flex items-center gap-1 text-2xs text-emerald-700 hover:text-emerald-950 font-semibold"
                  >
                    {copied ? <Check className="w-3 h-3" /> : <Copy className="w-3 h-3" />}
                    {copied ? 'Copied Path!' : 'Copy schema.sql path'}
                  </button>
                </h4>
                <p className="text-emerald-800 text-2xs leading-relaxed">
                  In Supabase, navigate to <strong>SQL Editor → New Query</strong>, copy the contents of <code className="bg-emerald-100 px-1 py-0.5 rounded font-mono">supabase/schema.sql</code>, and click <strong>Run</strong>. This creates all tables (Departments, Athletes, Staff, Invoices, Clinical Reports, Appointments, etc.) and pre-populates seed data.
                </p>
              </div>

              <div className="p-3.5 bg-purple-50/80 rounded-xl border border-purple-200">
                <h4 className="font-semibold text-purple-900 mb-1">Step 4: Restart Development Server</h4>
                <p className="text-purple-800 text-2xs leading-relaxed">
                  Restart your server by running <code className="bg-purple-100 px-1 py-0.5 rounded font-mono">npm run dev</code>. The indicator above will turn green (<strong className="text-emerald-700">Supabase Live Connected</strong>)!
                </p>
              </div>
            </div>

            <div className="pt-3 border-t border-slate-100 flex justify-end">
              <button
                onClick={() => setIsOpen(false)}
                className="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-semibold shadow-sm transition"
              >
                Close Guide
              </button>
            </div>
          </div>
        </div>
      )}
    </>
  );
};
