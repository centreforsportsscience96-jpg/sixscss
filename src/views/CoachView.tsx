import React, { useEffect, useMemo, useState } from 'react';
import { useAuth } from '../context/AuthContext';
import { Target, Users, Search, Award, Building2, GraduationCap, Copy, CheckCircle2, ArrowLeft, Loader2 } from 'lucide-react';
import { apiGetTableResult } from '../lib/db';
import {
  buildCoachDirectory,
  buildCollegeDirectory,
  buildCompanyDirectory,
  computeGlobalCredits,
  internsForCoordinator,
  internsOfOrganization,
  squadForCoach,
} from '../lib/organizationDirectory';

/**
 * squad          Coach dashboard (legacy coach_dashboard.php): the coach's own athletes, plus the interns they
 *                coordinate. Row Level Security limits a Coach login to registrations linked to its email.
 * organizations  Organisation directory for Director / Super Admin (legacy super_admin_coach_colleges.php and
 *                director_coach_colleges.php): registered coaches, colleges and companies with drill-downs.
 */
export interface CoachViewProps {
  initialTab?: 'squad' | 'organizations';
}

const money = (n: number) => `Rs. ${n.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
const fmtDate = (v?: string) => (v ? String(v).slice(0, 10) : '—');

export const CoachView: React.FC<CoachViewProps> = ({ initialTab = 'squad' }) => {
  return initialTab === 'organizations' ? <OrganizationDirectory /> : <CoachDashboard />;
};

// ------------------------------------------------------------------ coach dashboard
const CoachDashboard: React.FC = () => {
  const { user } = useAuth();
  const [rows, setRows] = useState<any[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [search, setSearch] = useState('');
  const [selected, setSelected] = useState<any | null>(null);
  const email = String(user?.email || '').toLowerCase();

  useEffect(() => {
    let active = true;
    apiGetTableResult<any>('registrations', { orderBy: 'reg_date', ascending: false, limit: 2000 }).then((res) => {
      if (!active) return;
      if (res.success) setRows(res.data);
      else setError('Could not load your athletes.');
      setLoading(false);
    });
    return () => {
      active = false;
    };
  }, []);

  const squad = useMemo(() => squadForCoach(rows, email), [rows, email]);
  const interns = useMemo(() => internsForCoordinator(rows, email), [rows, email]);
  const q = search.trim().toLowerCase();
  const match = (r: any) => !q || `${r.full_name} ${r.sport_type} ${r.college} ${r.category}`.toLowerCase().includes(q);

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <div className="flex items-center gap-2">
            <Target className="w-6 h-6 text-sky-600" />
            <h2 className="text-xl font-extrabold text-slate-900 tracking-tight">Coach Dashboard</h2>
          </div>
          <p className="text-2xs text-slate-500 mt-0.5">Athletes and interns registered under {email || 'your account'}</p>
        </div>
        <div className="relative w-full sm:w-72">
          <Search className="w-4 h-4 text-slate-400 absolute left-3 top-2.5" />
          <input
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Search by name, sport or college…"
            className="w-full text-xs pl-9 pr-3 py-2 bg-white border border-slate-200 rounded-xl focus:ring-2 focus:ring-sky-500 outline-none"
          />
        </div>
      </div>

      {loading ? (
        <p className="text-sm text-slate-500 flex items-center gap-2"><Loader2 className="w-4 h-4 animate-spin" /> Loading…</p>
      ) : error ? (
        <p className="text-sm text-red-600">{error}</p>
      ) : (
        <>
          <section className="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
            <div className="p-4 border-b border-slate-100 flex items-center gap-2">
              <Users className="w-4 h-4 text-sky-600" />
              <h3 className="font-extrabold text-slate-900 text-sm">My athletes ({squad.length})</h3>
            </div>
            <div className="overflow-x-auto">
              <table className="w-full text-left text-xs">
                <thead className="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200">
                  <tr>
                    <th className="px-5 py-3">Name</th>
                    <th className="px-5 py-3">Category</th>
                    <th className="px-5 py-3">Sport</th>
                    <th className="px-5 py-3">College / Organisation</th>
                    <th className="px-5 py-3 text-right">Profile</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {squad.filter(match).length === 0 ? (
                    <tr><td colSpan={5} className="px-5 py-8 text-center text-slate-400">No athletes are registered under your email yet.</td></tr>
                  ) : (
                    squad.filter(match).map((r) => (
                      <tr key={r.id}>
                        <td className="px-5 py-3 font-bold text-slate-800">{r.full_name}</td>
                        <td className="px-5 py-3 capitalize">{String(r.category || '').replace(/_/g, ' ')}</td>
                        <td className="px-5 py-3">{r.sport_type || '—'}</td>
                        <td className="px-5 py-3">{r.college || '—'}</td>
                        <td className="px-5 py-3 text-right">
                          <button onClick={() => setSelected(r)} className="text-sky-700 font-bold hover:underline">View</button>
                        </td>
                      </tr>
                    ))
                  )}
                </tbody>
              </table>
            </div>
          </section>

          {interns.length > 0 && (
            <section className="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
              <div className="p-4 border-b border-slate-100 flex items-center gap-2">
                <GraduationCap className="w-4 h-4 text-sky-600" />
                <h3 className="font-extrabold text-slate-900 text-sm">Interns I coordinate ({interns.length})</h3>
              </div>
              <div className="overflow-x-auto">
                <table className="w-full text-left text-xs">
                  <thead className="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200">
                    <tr>
                      <th className="px-5 py-3">Name</th>
                      <th className="px-5 py-3">College</th>
                      <th className="px-5 py-3">Registered</th>
                      <th className="px-5 py-3 text-right">Profile</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {interns.filter(match).map((r) => (
                      <tr key={r.id}>
                        <td className="px-5 py-3 font-bold text-slate-800">{r.full_name}</td>
                        <td className="px-5 py-3">{r.college || '—'}</td>
                        <td className="px-5 py-3">{fmtDate(r.reg_date || r.created_at)}</td>
                        <td className="px-5 py-3 text-right">
                          <button onClick={() => setSelected(r)} className="text-sky-700 font-bold hover:underline">View</button>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </section>
          )}
        </>
      )}

      {selected && <ProfileModal row={selected} onClose={() => setSelected(null)} />}
    </div>
  );
};

const ProfileModal: React.FC<{ row: any; onClose: () => void }> = ({ row, onClose }) => (
  <div className="fixed inset-0 z-50 bg-slate-900/40 flex items-center justify-center p-4" onClick={onClose}>
    <div className="bg-white rounded-2xl max-w-md w-full p-6 space-y-3" onClick={(e) => e.stopPropagation()}>
      <h3 className="text-base font-black text-slate-800">{row.full_name}</h3>
      {[
        ['ID', row.athlete_uid],
        ['Category', String(row.category || '').replace(/_/g, ' ')],
        ['Sport', row.sport_type],
        ['College / Organisation', row.college],
        ['Gender', row.gender],
        ['Phone', row.phone],
        ['Email', row.email],
        ['Registered', fmtDate(row.reg_date || row.created_at)],
        ['Current status', row.appointment_status],
      ].map(([k, v]) => (
        <div key={String(k)} className="flex justify-between gap-4 text-xs border-b border-slate-100 pb-1.5">
          <span className="text-slate-400 font-bold uppercase text-3xs tracking-wider">{k}</span>
          <span className="text-slate-800 font-semibold text-right">{v || '—'}</span>
        </div>
      ))}
      <button onClick={onClose} className="w-full mt-2 py-2.5 rounded-xl bg-slate-900 text-white text-xs font-bold">Close</button>
    </div>
  </div>
);

// ------------------------------------------------------------------ organisation directory
type OrgTab = 'coach' | 'college' | 'company';

const OrganizationDirectory: React.FC = () => {
  const [tab, setTab] = useState<OrgTab>('coach');
  const [coachRegs, setCoachRegs] = useState<any[]>([]);
  const [regs, setRegs] = useState<any[]>([]);
  const [packages, setPackages] = useState<any[]>([]);
  const [allocations, setAllocations] = useState<any[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [detail, setDetail] = useState<{ kind: OrgTab; key: string; label: string } | null>(null);
  const [copied, setCopied] = useState(false);

  useEffect(() => {
    let active = true;
    Promise.all([
      apiGetTableResult<any>('coach_registrations', { orderBy: 'created_at', ascending: false, limit: 5000 }),
      apiGetTableResult<any>('registrations', { orderBy: 'reg_date', ascending: false, limit: 10000 }),
      apiGetTableResult<any>('patient_packages', { limit: 10000 }),
      apiGetTableResult<any>('session_allocations', { limit: 20000 }),
    ]).then(([c, r, p, a]) => {
      if (!active) return;
      if (!c.success || !r.success) setError('Could not load the organisation directory.');
      setCoachRegs(c.success ? c.data : []);
      setRegs(r.success ? r.data : []);
      setPackages(p.success ? p.data : []);
      setAllocations(a.success ? a.data : []);
      setLoading(false);
    });
    return () => {
      active = false;
    };
  }, []);

  const coaches = useMemo(() => buildCoachDirectory(coachRegs, regs), [coachRegs, regs]);
  const colleges = useMemo(() => buildCollegeDirectory(regs), [regs]);
  const companies = useMemo(() => buildCompanyDirectory(regs), [regs]);

  const coachLink = typeof window !== 'undefined' ? `${window.location.origin}/#coach-register` : '#coach-register';
  const copyLink = () => {
    void navigator.clipboard?.writeText(coachLink);
    setCopied(true);
    setTimeout(() => setCopied(false), 2000);
  };

  const tabs: Array<{ key: OrgTab; label: string; icon: React.ElementType; count: number }> = [
    { key: 'coach', label: 'Coaches', icon: Target, count: coaches.length },
    { key: 'college', label: 'Colleges', icon: GraduationCap, count: colleges.length },
    { key: 'company', label: 'Companies', icon: Building2, count: companies.length },
  ];

  const renderDetail = () => {
    if (!detail) return null;
    if (detail.kind === 'coach') {
      const members = squadForCoach(regs, detail.key);
      return (
        <DetailTable
          title={`Athletes under ${detail.label}`}
          onBack={() => setDetail(null)}
          columns={['Athlete Name', 'Package', 'Sessions Attempted', 'Sessions Left']}
          rows={members.map((m) => {
            const pk = packages.filter((p) => String(p.registration_id) === String(m.id));
            const credits = computeGlobalCredits(pk, allocations.filter((a) => String(a.registration_id) === String(m.id)));
            const pkgName = pk.filter((p) => !p.status || String(p.status).toLowerCase() === 'active').map((p) => p.package_name).filter(Boolean).join(', ');
            return [m.full_name, pkgName || 'Not Assigned', String(credits.used), String(Math.max(0, credits.total - credits.used))];
          })}
        />
      );
    }
    const members = internsOfOrganization(regs, detail.key);
    const total = members.reduce((s, m) => s + (Number.parseFloat(String(m.amount_paid || '').replace(/,/g, '')) || 0), 0);
    return (
      <DetailTable
        title={`Interns from ${detail.label} (${members.length}) · ${money(total)}`}
        onBack={() => setDetail(null)}
        columns={['Name', 'Email', 'Phone', 'Registered', 'Amount Paid']}
        rows={members.map((m) => [m.full_name, m.email || '—', m.phone || '—', fmtDate(m.reg_date || m.created_at), m.amount_paid || '—'])}
      />
    );
  };

  return (
    <div className="space-y-6">
      <div className="bg-white p-6 rounded-2xl border border-slate-200/80 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
          <h3 className="font-extrabold text-slate-900 text-sm flex items-center gap-2">
            <Award className="w-4 h-4 text-sky-600" /> Organisation &amp; Colleges
          </h3>
          <p className="text-3xs text-slate-500 mt-1">Registered coaches, internship colleges and companies, with collections from their registrations.</p>
        </div>
        <button onClick={copyLink} className="px-4 py-2 bg-sky-600 hover:bg-sky-700 text-white rounded-xl text-xs font-bold flex items-center gap-1.5">
          {copied ? <CheckCircle2 className="w-3.5 h-3.5" /> : <Copy className="w-3.5 h-3.5" />}
          {copied ? 'Link copied' : 'Copy coach registration link'}
        </button>
      </div>

      <div className="flex gap-2 overflow-x-auto">
        {tabs.map(({ key, label, icon: Icon, count }) => (
          <button
            key={key}
            onClick={() => { setTab(key); setDetail(null); }}
            className={`px-4 py-2 rounded-xl text-xs font-bold flex items-center gap-2 border whitespace-nowrap ${
              tab === key ? 'bg-slate-900 text-white border-slate-900' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50'
            }`}
          >
            <Icon className="w-4 h-4" /> {label} <span className="opacity-70">({count})</span>
          </button>
        ))}
      </div>

      {loading ? (
        <p className="text-sm text-slate-500 flex items-center gap-2"><Loader2 className="w-4 h-4 animate-spin" /> Loading…</p>
      ) : error ? (
        <p className="text-sm text-red-600">{error}</p>
      ) : detail ? (
        renderDetail()
      ) : tab === 'coach' ? (
        <SimpleTable
          columns={['Coach', 'Email', 'Institution', 'Registered Under', 'No. of Athletes', '']}
          empty="No coaches have registered yet."
          rows={coaches.map((c) => [
            c.coach_name || '—',
            c.coach_email,
            [c.institution_name, c.institution_type].filter(Boolean).join(' · ') || '—',
            `${c.people_count} · ${money(c.total_collection)}`,
            String(c.athlete_count),
            <button key="v" onClick={() => setDetail({ kind: 'coach', key: c.coach_email, label: c.coach_name || c.coach_email })} className="text-sky-700 font-bold hover:underline">View</button>,
          ])}
        />
      ) : (
        <SimpleTable
          columns={tab === 'college' ? ['College', 'Coordinator', 'Contact', 'Interns', 'Collection', ''] : ['Company', 'Coordinator Email', 'Last Registration', 'Interns', 'Collection', '']}
          empty={tab === 'college' ? 'No intern colleges yet.' : 'No companies yet.'}
          rows={(tab === 'college' ? colleges : companies).map((c) => [
            c.college_name,
            tab === 'college' ? c.coordinator_name || '—' : c.coordinator_email || '—',
            tab === 'college' ? [c.coordinator_phone, c.coordinator_email].filter(Boolean).join(' · ') || '—' : fmtDate(c.last_registered_at),
            String(c.intern_count),
            money(c.total_collection),
            <button key="v" onClick={() => setDetail({ kind: tab, key: c.college_name, label: c.college_name })} className="text-sky-700 font-bold hover:underline">View</button>,
          ])}
        />
      )}
    </div>
  );
};

const SimpleTable: React.FC<{ columns: string[]; rows: React.ReactNode[][]; empty: string }> = ({ columns, rows, empty }) => (
  <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-x-auto">
    <table className="w-full text-left text-xs">
      <thead className="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200">
        <tr>{columns.map((c, i) => <th key={i} className="px-4 py-3 whitespace-nowrap">{c}</th>)}</tr>
      </thead>
      <tbody className="divide-y divide-slate-100">
        {rows.length === 0 ? (
          <tr><td colSpan={columns.length} className="px-4 py-8 text-center text-slate-400">{empty}</td></tr>
        ) : (
          rows.map((r, i) => (
            <tr key={i}>{r.map((cell, j) => <td key={j} className={`px-4 py-3 ${j === 0 ? 'font-bold text-slate-800' : 'text-slate-600'}`}>{cell}</td>)}</tr>
          ))
        )}
      </tbody>
    </table>
  </div>
);

const DetailTable: React.FC<{ title: string; columns: string[]; rows: React.ReactNode[][]; onBack: () => void }> = ({ title, columns, rows, onBack }) => (
  <div className="space-y-3">
    <button onClick={onBack} className="text-xs font-bold text-slate-600 flex items-center gap-1 hover:text-slate-900">
      <ArrowLeft className="w-3.5 h-3.5" /> Back
    </button>
    <h3 className="text-sm font-black text-slate-800">{title}</h3>
    <SimpleTable columns={columns} rows={rows} empty="No records." />
  </div>
);
