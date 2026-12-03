import React, { useEffect, useMemo, useState } from 'react';
import { Download, X } from 'lucide-react';
import { useAuth } from '../context/AuthContext';
import { DEMO_ATHLETES, isSupabaseConfigured, supabase } from '../lib/supabase';
import { mergeRegistrationsWithOverrides } from '../lib/walkinWorkflowService';

const CAP_PER_BATCH = 50;
const PAST_LOGIN_STATUS_KEY = 'sixs_intern_past_login_status_v1';

function loadPastLoginMap(): Record<string, boolean> {
  try {
    const raw = localStorage.getItem(PAST_LOGIN_STATUS_KEY);
    return raw ? JSON.parse(raw) : {};
  } catch {
    return {};
  }
}

function savePastLoginMap(map: Record<string, boolean>): void {
  try {
    localStorage.setItem(PAST_LOGIN_STATUS_KEY, JSON.stringify(map));
  } catch (err) {
    console.warn('Could not persist intern login state:', err);
  }
}

function formatAadhaarMasked(val?: string | null): string {
  const digits = String(val || '').replace(/\D/g, '');
  if (digits.length === 12) {
    return `XXXX XXXX ${digits.slice(-4)}`;
  }
  return '—';
}

function formatRegDateTime(raw?: string | null): string {
  if (!raw) return '—';
  const normalized = raw.length === 10 ? `${raw}T09:00:00` : raw;
  const d = new Date(normalized);
  if (Number.isNaN(d.getTime())) return String(raw);
  return d.toLocaleDateString('en-US', {
    month: 'short',
    day: 'numeric',
    year: 'numeric',
    hour: 'numeric',
    minute: '2-digit',
  });
}

function formatMonthLabel(ym: string): string {
  if (!/^\d{4}-\d{2}$/.test(ym)) return ym;
  const [y, m] = ym.split('-').map(Number);
  const d = new Date(y, m - 1, 1);
  return d.toLocaleDateString('en-US', { month: 'short', year: 'numeric' });
}

export const AdminInternsRegistry: React.FC = () => {
  const { usersList } = useAuth();
  const [view, setView] = useState<'registrations' | 'past'>('registrations');
  const [selectedCollege, setSelectedCollege] = useState<string>('');
  const [selectedBatch, setSelectedBatch] = useState<number | null>(null);
  const [selectedMonth, setSelectedMonth] = useState<string>(new Date().toISOString().slice(0, 7));
  const [searchQuery, setSearchQuery] = useState<string>('');
  const [allInterns, setAllInterns] = useState<any[]>([]);
  const [isLoading, setIsLoading] = useState<boolean>(true);
  const [pastLoginOverrides, setPastLoginOverrides] = useState<Record<string, boolean>>(() =>
    loadPastLoginMap()
  );
  const [profileIntern, setProfileIntern] = useState<any | null>(null);

  useEffect(() => {
    let active = true;
    const loadInternRegistrations = async () => {
      setIsLoading(true);
      try {
        let rows: any[] = mergeRegistrationsWithOverrides(DEMO_ATHLETES);
        if (isSupabaseConfigured) {
          const { data } = await supabase
            .from('registrations')
            .select('*')
            .order('reg_date', { ascending: false });
          if (data) {
            rows = mergeRegistrationsWithOverrides(data);
          }
        }
        if (!active) return;

        const internRows = rows.filter((r) => {
          if (r.project_id) return false;
          const cat = String(r.category || '').toLowerCase().trim();
          return cat === 'intern' || cat === 'interns';
        });
        setAllInterns(internRows);
      } catch (err) {
        console.warn('Could not load intern registrations:', err);
      } finally {
        if (active) setIsLoading(false);
      }
    };

    void loadInternRegistrations();
    return () => {
      active = false;
    };
  }, []);

  const colleges = useMemo(() => {
    const set = new Set<string>();
    allInterns.forEach((r) => {
      const c = String(r.college || '').trim();
      if (c) set.add(c);
    });
    return Array.from(set).sort();
  }, [allInterns]);

  const months = useMemo(() => {
    const set = new Set<string>([new Date().toISOString().slice(0, 7)]);
    allInterns.forEach((r) => {
      const ym = String(r.reg_date || r.created_at || '').slice(0, 7);
      if (/^\d{4}-\d{2}$/.test(ym)) set.add(ym);
    });
    return Array.from(set).sort((a, b) => b.localeCompare(a));
  }, [allInterns]);

  // Base filtered list for active tab + month + college
  const tabBaseList = useMemo(() => {
    return allInterns.filter((r) => {
      const isCertIssued = Boolean(r.certificate_issued);
      if (view === 'registrations' && isCertIssued) return false;
      if (view === 'past' && !isCertIssued) return false;

      if (selectedCollege) {
        if (String(r.college || '').trim().toLowerCase() !== selectedCollege.toLowerCase()) {
          return false;
        }
      }
      if (selectedMonth) {
        const ym = String(r.reg_date || r.created_at || '').slice(0, 7);
        if (ym && ym !== selectedMonth) return false;
      }
      return true;
    });
  }, [allInterns, view, selectedCollege, selectedMonth]);

  // Batch counts for KPI chips
  const batchStats = useMemo(() => {
    const counts = new Map<number, number>();
    let maxBatch = 0;
    tabBaseList.forEach((r) => {
      const b = Number(r.batch_number || 0);
      if (b > 0) {
        counts.set(b, (counts.get(b) || 0) + 1);
        if (b > maxBatch) maxBatch = b;
      }
    });
    return {
      entries: Array.from(counts.entries()).sort((a, b) => a[0] - b[0]),
      currentBatch: maxBatch > 0 ? maxBatch : null,
    };
  }, [tabBaseList]);

  const visibleRows = useMemo(() => {
    const q = searchQuery.trim().toLowerCase();
    return tabBaseList.filter((r) => {
      if (selectedBatch !== null && Number(r.batch_number || 0) !== selectedBatch) {
        return false;
      }
      if (!q) return true;
      const regDisp = formatRegDateTime(r.reg_date || r.created_at).toLowerCase();
      const rawDate = String(r.reg_date || r.created_at || '').slice(0, 10).toLowerCase();
      const name = String(r.full_name || '').toLowerCase();
      return name.includes(q) || regDisp.includes(q) || rawDate.includes(q);
    });
  }, [tabBaseList, selectedBatch, searchQuery]);

  const handleExportNamesCsv = () => {
    const headers = ['Sl.No', 'Batch', 'Batch Code', 'Name', 'College', 'Phone', 'Email', 'Date Registered'];
    const escape = (v: unknown) => {
      const s = String(v ?? '');
      return s.includes(',') || s.includes('"') || s.includes('\n')
        ? `"${s.replace(/"/g, '""')}"`
        : s;
    };
    const rows = visibleRows.map((r, idx) => [
      idx + 1,
      r.batch_number ? `Batch ${r.batch_number}` : '',
      r.batch_code || '',
      r.full_name || '',
      r.college || '',
      r.phone || '',
      r.email || '',
      String(r.reg_date || r.created_at || '').slice(0, 10),
    ]);
    const csv = [headers.join(','), ...rows.map((r) => r.map(escape).join(','))].join('\n');
    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `interns_registrations_${selectedMonth}.csv`;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
  };

  const handleTogglePastActive = (rid: string | number, currentActive: boolean) => {
    const next = { ...pastLoginOverrides, [String(rid)]: !currentActive };
    setPastLoginOverrides(next);
    savePastLoginMap(next);
  };

  return (
    <div className="space-y-6 animate-in fade-in duration-300">
      {/* Header matching legacy-php/interns.php lines 281-290 */}
      <div>
        <h2 className="text-2xl font-bold text-[#0a192f]">Interns</h2>
        <p className="text-slate-500 text-sm mt-1">
          <strong>Intern Registrations</strong> lists active interns (certificate not yet issued).{' '}
          <strong>Past Interns</strong> lists those with an issued certificate.
        </p>
      </div>

      {/* KPI Strip & Batch Chips matching legacy-php/interns.php lines 293-324 */}
      <div className="flex flex-wrap items-center gap-4">
        <div className="bg-white/90 border border-slate-200/80 px-6 py-3 rounded-xl shadow-sm">
          <span className="text-slate-500 text-sm">
            {view === 'past' ? 'Past interns' : 'Active interns'}
          </span>
          <span className="text-2xl font-bold text-amber-500 ml-2">{visibleRows.length}</span>
        </div>

        {view === 'registrations' && (
          <>
            <div className="bg-white/90 border border-slate-200/80 px-6 py-3 rounded-xl shadow-sm">
              <span className="text-slate-500 text-sm">Current batch</span>
              <span className="text-2xl font-bold text-[#0a192f] ml-2">
                {batchStats.currentBatch ? `Batch ${batchStats.currentBatch}` : '—'}
              </span>
            </div>

            <div className="text-slate-500 text-sm">Cap: {CAP_PER_BATCH} per batch</div>

            {batchStats.entries.length > 0 && (
              <div className="flex flex-wrap gap-2 items-center">
                {selectedBatch !== null && (
                  <button
                    type="button"
                    onClick={() => setSelectedBatch(null)}
                    className="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-[#0a192f] rounded-lg text-xs font-medium border border-slate-200"
                  >
                    All batches
                  </button>
                )}
                {batchStats.entries.map(([bn, cnt]) => {
                  const isActive = selectedBatch === bn;
                  return (
                    <button
                      key={bn}
                      type="button"
                      onClick={() => setSelectedBatch(isActive ? null : bn)}
                      className={`px-3 py-1.5 rounded-lg text-xs font-medium transition ${
                        isActive
                          ? 'bg-[#005af5] text-white border border-blue-500'
                          : 'bg-slate-100 hover:bg-slate-200 text-[#0a192f] border border-slate-200'
                      }`}
                    >
                      Batch {bn}: {cnt}/{CAP_PER_BATCH}
                    </button>
                  );
                })}
              </div>
            )}
          </>
        )}
      </div>

      {/* Tabs + Table Card matching legacy-php/interns.php lines 326-531 */}
      <div>
        <div className="border-b border-slate-200 bg-white/80 px-3 flex gap-1 rounded-t-2xl">
          <button
            type="button"
            onClick={() => setView('registrations')}
            className={`px-4 py-3 text-sm font-semibold transition rounded-t-lg ${
              view === 'registrations'
                ? 'bg-blue-50 text-blue-600 border-b-2 border-blue-500 -mb-px'
                : 'text-slate-500 hover:text-slate-700 hover:bg-slate-50'
            }`}
          >
            Intern Registrations
          </button>
          <button
            type="button"
            onClick={() => setView('past')}
            className={`px-4 py-3 text-sm font-semibold transition rounded-t-lg ${
              view === 'past'
                ? 'bg-blue-50 text-blue-600 border-b-2 border-blue-500 -mb-px'
                : 'text-slate-500 hover:text-slate-700 hover:bg-slate-50'
            }`}
          >
            Past Interns
          </button>
        </div>

        <div className="bg-white/95 border border-slate-200/80 border-t-0 rounded-b-2xl shadow-sm overflow-hidden">
          <div className="p-6 border-b border-slate-100 flex flex-wrap items-center justify-between gap-4">
            <h3 className="text-lg font-bold text-[#0a192f]">
              {view === 'past' ? 'Past interns' : 'Intern Registrations'}
              {selectedBatch !== null && (
                <span className="text-amber-500 font-normal ml-1.5">(Batch {selectedBatch})</span>
              )}
            </h3>

            <div className="flex items-center gap-3 flex-wrap">
              <input
                type="text"
                value={searchQuery}
                onChange={(e) => setSearchQuery(e.target.value)}
                placeholder="Search by name or date registered..."
                className="bg-slate-50 border border-slate-300 text-[#0a192f] px-4 py-2 rounded-lg text-sm min-w-[220px] focus:border-[#005af5] outline-none placeholder-slate-400"
              />

              {view === 'registrations' && (
                <button
                  type="button"
                  onClick={handleExportNamesCsv}
                  className="inline-flex items-center gap-2 bg-green-600 hover:bg-green-500 text-white px-4 py-2 rounded-lg font-medium transition text-sm"
                >
                  <Download size={15} />
                  Export Excel (Names)
                </button>
              )}

              <label className="text-slate-500 text-sm">College</label>
              <select
                value={selectedCollege}
                onChange={(e) => setSelectedCollege(e.target.value)}
                className="bg-slate-50 border border-slate-300 text-[#0a192f] px-3 py-2 rounded-lg text-sm min-w-[180px] focus:border-[#005af5] outline-none"
              >
                <option value="">All colleges</option>
                {colleges.map((c) => (
                  <option key={c} value={c}>
                    {c}
                  </option>
                ))}
              </select>

              <label className="text-slate-500 text-sm">Month</label>
              <select
                value={selectedMonth}
                onChange={(e) => {
                  setSelectedMonth(e.target.value);
                  setSelectedBatch(null);
                }}
                className="bg-slate-50 border border-slate-300 text-[#0a192f] px-3 py-2 rounded-lg text-sm min-w-[130px] focus:border-[#005af5] outline-none"
              >
                {months.map((m) => (
                  <option key={m} value={m}>
                    {formatMonthLabel(m)}
                  </option>
                ))}
              </select>
            </div>
          </div>

          {view === 'registrations' ? (
            <div className="overflow-auto max-h-[calc(100vh-22rem)] border border-slate-100 rounded-xl mx-4 mb-4">
              <table className="w-full text-left border-collapse min-w-[960px]">
                <thead className="sticky top-0 bg-slate-50 z-10 shadow-2xs">
                  <tr className="text-slate-500 text-xs border-b border-slate-200 uppercase tracking-wider">
                    <th className="p-4 font-medium whitespace-nowrap">Sl.No</th>
                    <th className="p-4 font-medium whitespace-nowrap">Batch</th>
                    <th className="p-4 font-medium whitespace-nowrap">Batch code</th>
                    <th className="p-4 font-medium whitespace-nowrap">Name</th>
                    <th className="p-4 font-medium whitespace-nowrap">Aadhaar</th>
                    <th className="p-4 font-medium whitespace-nowrap">College / Course</th>
                    <th className="p-4 font-medium whitespace-nowrap">Contact</th>
                    <th className="p-4 font-medium whitespace-nowrap">Amount paid</th>
                    <th className="p-4 font-medium whitespace-nowrap">Payment</th>
                    <th className="p-4 font-medium whitespace-nowrap">Photo</th>
                    <th className="p-4 font-medium whitespace-nowrap">NOC</th>
                    <th className="p-4 font-medium whitespace-nowrap">Date Registered</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100 text-sm">
                  {isLoading ? (
                    <tr>
                      <td colSpan={12} className="p-8 text-center text-slate-400">
                        Loading intern registrations...
                      </td>
                    </tr>
                  ) : visibleRows.length === 0 ? (
                    <tr>
                      <td colSpan={12} className="p-8 text-center text-slate-500">
                        No intern registrations yet.
                      </td>
                    </tr>
                  ) : (
                    visibleRows.map((row, idx) => {
                      const fullName = String(row.full_name || 'Intern').trim();
                      const initial = fullName.slice(0, 1).toUpperCase() || '?';
                      const course = [row.course_type, row.degree_year].filter(Boolean).join(' / ');
                      const paymentLabel =
                        row.payment_mode === 'Online payment' && row.utr_no
                          ? `Online (UTR: ${row.utr_no})`
                          : row.payment_mode || '—';

                      return (
                        <tr key={String(row.id)} className="hover:bg-slate-50 transition">
                          <td className="p-4 text-slate-500">{idx + 1}</td>
                          <td className="p-4 font-medium text-slate-800 whitespace-nowrap">
                            {row.batch_number ? `Batch ${row.batch_number}` : '—'}
                          </td>
                          <td className="p-4 font-mono font-semibold text-amber-600 whitespace-nowrap">
                            {row.batch_code || '—'}
                          </td>
                          <td className="p-4 font-bold">
                            <button
                              type="button"
                              onClick={() => setProfileIntern(row)}
                              className="inline-flex items-center gap-2.5 text-[#0a192f] hover:text-[#005af5] transition text-left"
                            >
                              <span className="w-9 h-9 rounded-full bg-slate-100 border border-slate-200 flex items-center justify-center text-xs font-bold text-slate-600 shrink-0 overflow-hidden">
                                {row.photo_path ? (
                                  <img
                                    src={row.photo_path}
                                    alt=""
                                    className="w-full h-full object-cover"
                                  />
                                ) : (
                                  initial
                                )}
                              </span>
                              <span>{fullName}</span>
                            </button>
                          </td>
                          <td className="p-4 text-slate-500 whitespace-nowrap">
                            {formatAadhaarMasked(row.aadhaar_number)}
                          </td>
                          <td className="p-4 text-slate-600">
                            <div>{row.college || '—'}</div>
                            {course && <div className="text-xs text-slate-400">{course}</div>}
                          </td>
                          <td className="p-4 text-slate-500">
                            <div>{row.phone || '—'}</div>
                            {row.email && <div className="text-xs">{row.email}</div>}
                          </td>
                          <td className="p-4 text-slate-500 whitespace-nowrap">
                            {row.amount_paid ? `₹${row.amount_paid}` : '—'}
                          </td>
                          <td className="p-4 text-slate-500">{paymentLabel}</td>
                          <td className="p-4 whitespace-nowrap">
                            {row.photo_path ? (
                              <a
                                href={row.photo_path}
                                target="_blank"
                                rel="noreferrer"
                                className="text-[#005af5] hover:underline font-medium"
                              >
                                View
                              </a>
                            ) : (
                              '—'
                            )}
                            {row.photo_verified && (
                              <span className="text-emerald-600 font-semibold text-xs ml-1">
                                Verified
                              </span>
                            )}
                          </td>
                          <td className="p-4 whitespace-nowrap">
                            {row.noc_path ? (
                              <a
                                href={row.noc_path}
                                target="_blank"
                                rel="noreferrer"
                                className="text-[#005af5] hover:underline font-medium"
                              >
                                View
                              </a>
                            ) : row.noc_brought ? (
                              'Brought along'
                            ) : (
                              '—'
                            )}
                            {row.noc_verified && (
                              <span className="text-emerald-600 font-semibold text-xs ml-1">
                                Received
                              </span>
                            )}
                          </td>
                          <td className="p-4 text-slate-500 whitespace-nowrap">
                            {formatRegDateTime(row.reg_date || row.created_at)}
                          </td>
                        </tr>
                      );
                    })
                  )}
                </tbody>
              </table>
            </div>
          ) : (
            <div className="overflow-auto max-h-[calc(100vh-22rem)] border border-slate-100 rounded-xl mx-4 mb-4">
              <table className="w-full text-left border-collapse min-w-[1000px]">
                <thead className="sticky top-0 bg-slate-50 z-10 shadow-2xs">
                  <tr className="text-slate-500 text-xs border-b border-slate-200 uppercase tracking-wider">
                    <th className="p-4 font-medium whitespace-nowrap">Sl.No</th>
                    <th className="p-4 font-medium whitespace-nowrap">Batch</th>
                    <th className="p-4 font-medium whitespace-nowrap">Batch code</th>
                    <th className="p-4 font-medium whitespace-nowrap">Name</th>
                    <th className="p-4 font-medium whitespace-nowrap">College / Course</th>
                    <th className="p-4 font-medium whitespace-nowrap">Contact</th>
                    <th className="p-4 font-medium whitespace-nowrap">Certificate issued</th>
                    <th className="p-4 font-medium whitespace-nowrap">Username</th>
                    <th className="p-4 font-medium whitespace-nowrap">Login</th>
                    <th className="p-4 font-medium whitespace-nowrap">Action</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100 text-sm">
                  {visibleRows.length === 0 ? (
                    <tr>
                      <td colSpan={10} className="p-8 text-center text-slate-500">
                        No past interns yet (no issued certificates).
                      </td>
                    </tr>
                  ) : (
                    visibleRows.map((row, idx) => {
                      const matchedUser = usersList.find(
                        (u) =>
                          row.email &&
                          u.email &&
                          u.email.toLowerCase() === String(row.email).toLowerCase()
                      );
                      const username = matchedUser?.username || '';
                      const hasLogin = Boolean(username);
                      const isActive =
                        pastLoginOverrides[String(row.id)] ??
                        (matchedUser ? matchedUser.is_active !== false : true);
                      const course = [row.course_type, row.degree_year].filter(Boolean).join(' / ');

                      return (
                        <tr key={String(row.id)} className="hover:bg-slate-50 transition">
                          <td className="p-4 text-slate-500">{idx + 1}</td>
                          <td className="p-4 font-medium text-slate-800 whitespace-nowrap">
                            {row.batch_number ? `Batch ${row.batch_number}` : '—'}
                          </td>
                          <td className="p-4 font-mono font-semibold text-amber-600 whitespace-nowrap">
                            {row.batch_code || '—'}
                          </td>
                          <td className="p-4 font-bold text-[#0a192f]">{row.full_name}</td>
                          <td className="p-4 text-slate-600">
                            <div>{row.college || '—'}</div>
                            {course && <div className="text-xs text-slate-400">{course}</div>}
                          </td>
                          <td className="p-4 text-slate-500">
                            <div>{row.phone || '—'}</div>
                            {row.email && <div className="text-xs">{row.email}</div>}
                          </td>
                          <td className="p-4 text-slate-700 whitespace-nowrap">
                            {String(row.certificate_issued_at || row.reg_date || '—').slice(0, 10)}
                          </td>
                          <td className="p-4 font-mono text-amber-600 font-semibold">
                            {hasLogin ? username : '—'}
                          </td>
                          <td className="p-4">
                            {!hasLogin ? (
                              <span className="text-slate-400 text-xs">No account</span>
                            ) : isActive ? (
                              <span className="inline-flex items-center gap-1.5 text-emerald-700 font-semibold text-xs">
                                <span className="w-2 h-2 rounded-full bg-emerald-500" />
                                Active
                              </span>
                            ) : (
                              <span className="inline-flex items-center gap-1.5 text-rose-700 font-semibold text-xs">
                                <span className="w-2 h-2 rounded-full bg-rose-500" />
                                Deactivated
                              </span>
                            )}
                          </td>
                          <td className="p-4">
                            {!hasLogin ? (
                              <span className="text-slate-400 text-xs">—</span>
                            ) : (
                              <button
                                type="button"
                                onClick={() => handleTogglePastActive(row.id, isActive)}
                                className={`px-3 py-1.5 rounded-lg text-xs font-medium text-white transition ${
                                  isActive
                                    ? 'bg-rose-600 hover:bg-rose-500'
                                    : 'bg-emerald-600 hover:bg-emerald-500'
                                }`}
                              >
                                {isActive ? 'Deactivate' : 'Activate'}
                              </button>
                            )}
                          </td>
                        </tr>
                      );
                    })
                  )}
                </tbody>
              </table>
            </div>
          )}
        </div>
      </div>

      {/* Quick Intern Profile Modal (replaces view_profile.php link) */}
      {profileIntern && (
        <div
          className="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-sm flex items-center justify-center p-4"
          onClick={() => setProfileIntern(null)}
        >
          <div
            className="bg-white rounded-2xl border border-slate-200 max-w-md w-full p-6 shadow-2xl space-y-4"
            onClick={(e) => e.stopPropagation()}
          >
            <div className="flex items-center justify-between border-b border-slate-100 pb-3">
              <h3 className="text-lg font-bold text-[#0a192f]">{profileIntern.full_name}</h3>
              <button
                type="button"
                onClick={() => setProfileIntern(null)}
                className="text-slate-400 hover:text-slate-700 p-1"
              >
                <X size={18} />
              </button>
            </div>
            <div className="grid grid-cols-2 gap-3 text-xs">
              <div>
                <p className="text-slate-400 font-bold uppercase">Batch</p>
                <p className="font-semibold text-slate-800">
                  {profileIntern.batch_number ? `Batch ${profileIntern.batch_number}` : '—'}{' '}
                  {profileIntern.batch_code ? `(${profileIntern.batch_code})` : ''}
                </p>
              </div>
              <div>
                <p className="text-slate-400 font-bold uppercase">College</p>
                <p className="font-semibold text-slate-800">{profileIntern.college || '—'}</p>
              </div>
              <div>
                <p className="text-slate-400 font-bold uppercase">Phone</p>
                <p className="font-semibold text-slate-800">{profileIntern.phone || '—'}</p>
              </div>
              <div>
                <p className="text-slate-400 font-bold uppercase">Email</p>
                <p className="font-semibold text-slate-800 break-all">{profileIntern.email || '—'}</p>
              </div>
              <div>
                <p className="text-slate-400 font-bold uppercase">Payment</p>
                <p className="font-semibold text-slate-800">
                  {profileIntern.amount_paid ? `₹${profileIntern.amount_paid}` : '—'}{' '}
                  {profileIntern.payment_mode ? `(${profileIntern.payment_mode})` : ''}
                </p>
              </div>
              <div>
                <p className="text-slate-400 font-bold uppercase">Aadhaar</p>
                <p className="font-semibold text-slate-800">
                  {formatAadhaarMasked(profileIntern.aadhaar_number)}
                </p>
              </div>
            </div>
            <div className="pt-2 flex justify-end">
              <button
                type="button"
                onClick={() => setProfileIntern(null)}
                className="px-4 py-2 bg-[#005af5] text-white rounded-xl text-xs font-bold"
              >
                Close
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
};
