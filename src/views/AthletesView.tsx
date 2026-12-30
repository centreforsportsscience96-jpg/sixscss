import React, { useEffect, useMemo, useState } from 'react';
import { Calendar, CheckCircle2, Copy, Search, UserPlus, X } from 'lucide-react';
import { useAuth } from '../context/AuthContext';
import { loadRegistrations } from '../lib/registrationService';
import { mergeRegistrationsWithOverrides } from '../lib/walkinWorkflowService';
import { DEMO_PACKAGES } from '../lib/supabase';
import type { PackageItem } from '../types';
import { apiGetTableResult, apiInsertRecord, apiUpdateRecord, authFetch } from '../lib/db';
import {
  AssignedPackageRecord,
  categorizeOnboardRows,
  mapPatientPackages,
  onboardTypeForTab,
  OnboardTabKey,
  parseCounsellingSummaryNote,
  resolveOnboardStatus,
} from '../lib/onboardingService';
import { FrontdeskBookAppointmentPanel } from '../components/FrontdeskBookAppointmentPanel';

interface AthletesViewProps {
  onNavigate?: (tab: string) => void;
  onSelectTab?: (tab: string) => void;
}

const ONBOARD_TABS: Array<{ key: OnboardTabKey; label: string; searchPlaceholder: string }> = [
  { key: 'athlete', label: 'Athlete', searchPlaceholder: 'Search athletes by name or email...' },
  { key: 'visitor', label: 'Visitor', searchPlaceholder: 'Search visitors by name or email...' },
  { key: 'college', label: 'College', searchPlaceholder: 'Search colleges by name or email...' },
  { key: 'company', label: 'Company', searchPlaceholder: 'Search companies by name or email...' },
  { key: 'coach', label: 'Coach', searchPlaceholder: 'Search coaches by name or email...' },
];

export const AthletesView: React.FC<AthletesViewProps> = ({ onNavigate, onSelectTab }) => {
  const { role, usersList, refreshUsers } = useAuth();
  const navigate = onNavigate || onSelectTab || (() => {});
  const isFrontDesk =
    role === 'Admin' ||
    role === ('Admin/Frontdesk' as any) ||
    role === ('Frontdesk' as any) ||
    role === ('Front Desk' as any);

  const [frontdeskMode, setFrontdeskMode] = useState<'onboard' | 'book'>('onboard');
  const [activeTab, setActiveTab] = useState<OnboardTabKey>('athlete');
  const [globalSearch, setGlobalSearch] = useState('');
  const [tabSearches, setTabSearches] = useState<Record<OnboardTabKey, string>>({
    athlete: '',
    visitor: '',
    college: '',
    company: '',
    coach: '',
  });

  const [registrations, setRegistrations] = useState<any[]>([]);
  const [isLoading, setIsLoading] = useState(true);
  const [assignedPackages, setAssignedPackages] = useState<
    Record<string, AssignedPackageRecord & { db_id?: number }>
  >({});
  const [packageCatalog, setPackageCatalog] = useState<PackageItem[]>(DEMO_PACKAGES);
  const [busyRowId, setBusyRowId] = useState<string | null>(null);

  const [banner, setBanner] = useState<{ type: 'success' | 'info' | 'error'; text: string } | null>(
    null
  );
  const [copiedLink, setCopiedLink] = useState(false);

  // Slide-out Package Assignment Drawer State (matching legacy-php/it_athlete_visitors.php lines 1211-1266)
  const [pkgTarget, setPkgTarget] = useState<{ regId: string; name: string } | null>(null);
  const [selectedPkgId, setSelectedPkgId] = useState<string>('');
  const [pkgTotalSessions, setPkgTotalSessions] = useState<number>(0);
  const [pkgCompletedSessions, setPkgCompletedSessions] = useState<number>(0);
  const [pkgAlert, setPkgAlert] = useState<{ isError: boolean; msg: string } | null>(null);
  const [isSavingPkg, setIsSavingPkg] = useState(false);

  // Credential Modal State (lines 1563-1589)
  const [credModal, setCredModal] = useState<{
    name: string;
    username: string;
    password: string;
  } | null>(null);

  // Manual Add Company Modal State (lines 1591-1617)
  const [showAddCompany, setShowAddCompany] = useState(false);
  const [companyName, setCompanyName] = useState('');
  const [companyEmail, setCompanyEmail] = useState('');

  useEffect(() => {
    let mounted = true;
    const fetchAll = async () => {
      setIsLoading(true);
      try {
        const [rows, pkgRes, patientPkgRes] = await Promise.all([
          loadRegistrations(),
          apiGetTableResult<any>('packages', { orderBy: 'id', ascending: true }),
          apiGetTableResult<any>('patient_packages', { orderBy: 'id', ascending: false, limit: 5000 }),
        ]);
        if (mounted) {
          setRegistrations(mergeRegistrationsWithOverrides(rows));
          if (pkgRes.success && pkgRes.data.length > 0) {
            setPackageCatalog(
              pkgRes.data
                .filter((p) => p.is_active !== false)
                .map((p) => ({ ...p, price: Number(p.price) || 0, total_sessions: Number(p.total_sessions) || 0 }))
            );
          }
          if (patientPkgRes.success) setAssignedPackages(mapPatientPackages(patientPkgRes.data));
        }
      } catch (err) {
        console.warn('Error loading registrations:', err);
      } finally {
        if (mounted) setIsLoading(false);
      }
    };
    void fetchAll();
    return () => {
      mounted = false;
    };
  }, []);

  // Categorize registrations exactly as legacy-php/it_athlete_visitors.php groups its five tabs
  const categorizeTabRows = useMemo(() => categorizeOnboardRows(registrations), [registrations]);

  const currentTabConfig = ONBOARD_TABS.find((t) => t.key === activeTab) || ONBOARD_TABS[0];

  const visibleRows = useMemo(() => {
    const list = categorizeTabRows[activeTab] || [];
    const gQ = globalSearch.trim().toLowerCase();
    const tQ = (tabSearches[activeTab] || '').trim().toLowerCase();

    return list.filter((row) => {
      const name = String(
        row.full_name || row.company_name || row.coach_name || row.college || ''
      ).toLowerCase();
      const email = String(
        row.email || row.company_email || row.coach_email || row.athlete_uid || ''
      ).toLowerCase();
      const text = `${name} ${email}`;
      return (!gQ || text.includes(gQ)) && (!tQ || text.includes(tQ));
    });
  }, [categorizeTabRows, activeTab, globalSearch, tabSearches]);

  const resolveRowStatus = (row: any) => resolveOnboardStatus(activeTab, row, usersList as any[]);

  const reloadRegistrations = async () => {
    const rows = await loadRegistrations();
    setRegistrations(mergeRegistrationsWithOverrides(rows));
  };

  const callOnboardApi = async (row: any, action: 'onboard' | 'deactivate') => {
    const rid = String(row.id);
    if (!(Number(rid) > 0)) {
      setBanner({ type: 'error', text: 'This registration has not been saved to the database yet.' });
      return null;
    }
    setBusyRowId(rid);
    try {
      const res = await authFetch('/api/onboard', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ registration_id: Number(rid), type: onboardTypeForTab(activeTab), action }),
      });
      const data = await res.json().catch(() => null);
      if (!res.ok || !data?.success) {
        setBanner({ type: 'error', text: data?.message || 'The server could not update portal access.' });
        return null;
      }
      await Promise.all([refreshUsers(), reloadRegistrations()]);
      return data;
    } catch (err: any) {
      setBanner({ type: 'error', text: err?.message || 'Network error while updating portal access.' });
      return null;
    } finally {
      setBusyRowId(null);
    }
  };

  const handleOnboardAccess = async (row: any) => {
    const data = await callOnboardApi(row, 'onboard');
    if (!data) return;
    const name = String(row.full_name || row.company_name || row.coach_name || row.college || data.account?.username || '');
    setBanner({ type: data.status === 'already' ? 'info' : 'success', text: data.message });
    if (data.account?.password) {
      setCredModal({ name, username: data.account.username, password: data.account.password });
    }
  };

  const handleDeactivateAccess = async (row: any) => {
    const data = await callOnboardApi(row, 'deactivate');
    if (!data) return;
    setBanner({
      type: 'info',
      text: `${data.message} (${row.full_name || row.company_name || row.coach_name || row.college || row.email || ''})`,
    });
  };

  const handleOpenAssignPackage = (row: any) => {
    const rid = String(row.id);
    const existing = assignedPackages[rid];
    const name = String(row.full_name || row.coach_name || 'Patient');
    setPkgTarget({ regId: rid, name });
    setPkgAlert(null);
    if (existing) {
      setSelectedPkgId(String(existing.package_id));
      setPkgTotalSessions(existing.total_sessions);
      setPkgCompletedSessions(existing.completed_sessions);
    } else {
      setSelectedPkgId('');
      setPkgTotalSessions(0);
      setPkgCompletedSessions(0);
    }
  };

  const handlePkgSelectChange = (pkgIdVal: string) => {
    setSelectedPkgId(pkgIdVal);
    if (!pkgIdVal) {
      setPkgTotalSessions(0);
      setPkgCompletedSessions(0);
      return;
    }
    const pkg = packageCatalog.find((p) => String(p.id) === pkgIdVal);
    if (pkg) {
      setPkgTotalSessions(pkg.total_sessions || 0);
      setPkgCompletedSessions((prev) => Math.min(prev, pkg.total_sessions || 0));
    }
  };

  const isCustomPkgSelected = selectedPkgId === 'custom_package';
  const pkgRemainingSessions = Math.max(0, (Number(pkgTotalSessions) || 0) - (Number(pkgCompletedSessions) || 0));

  const handleApplyAndSyncPackage = async () => {
    if (!pkgTarget || !selectedPkgId) {
      setPkgAlert({ isError: true, msg: 'Please select a package.' });
      return;
    }
    setIsSavingPkg(true);
    const pkgObj = packageCatalog.find((p) => String(p.id) === selectedPkgId);
    const pkgName = isCustomPkgSelected
      ? 'Customizable Package'
      : pkgObj?.display_name || pkgObj?.name || 'Package';

    const record: AssignedPackageRecord = {
      registration_id: pkgTarget.regId,
      package_id: selectedPkgId,
      package_name: pkgName,
      total_sessions: Number(pkgTotalSessions) || 0,
      completed_sessions: Math.min(Number(pkgCompletedSessions) || 0, Number(pkgTotalSessions) || 0),
      remaining_sessions: pkgRemainingSessions,
      updated_at: new Date().toISOString().slice(0, 10),
    };

    if (!(Number(pkgTarget.regId) > 0)) {
      setIsSavingPkg(false);
      setPkgAlert({ isError: true, msg: 'This registration has not been saved to the database yet.' });
      return;
    }

    // One active package per registration: update it in place, otherwise create it (legacy patient_packages).
    const existing = assignedPackages[pkgTarget.regId];
    const payload = {
      registration_id: Number(pkgTarget.regId),
      athlete_name: pkgTarget.name,
      package_id: isCustomPkgSelected ? null : Number(selectedPkgId),
      package_name: pkgName,
      total_sessions: record.total_sessions,
      sessions_completed: record.completed_sessions,
      status: 'active',
      updated_at: new Date().toISOString(),
    };
    const res = existing?.db_id
      ? await apiUpdateRecord('patient_packages', existing.db_id, payload)
      : await apiInsertRecord<any>('patient_packages', { ...payload, start_date: new Date().toISOString().slice(0, 10) });

    setIsSavingPkg(false);
    if (!res.success) {
      setPkgAlert({ isError: true, msg: res.error || 'Could not save the package.' });
      return;
    }
    const dbId = existing?.db_id ?? Number((res as any).data?.id ?? (res as any).data?.[0]?.id ?? 0);
    setAssignedPackages((prev) => ({ ...prev, [pkgTarget.regId]: { ...record, db_id: dbId || undefined } }));
    setPkgAlert({ isError: false, msg: 'Package assigned and saved.' });
    setTimeout(() => setPkgTarget(null), 900);
  };

  const handleAddCompanySubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    const cname = companyName.trim();
    const cemail = companyEmail.trim().toLowerCase();
    if (!cname || !cemail) return;
    // Legacy it_athlete_visitors.php add_manual_company: a 'company' registration keyed by the contact email.
    const res = await apiInsertRecord<any>('registrations', {
      full_name: cname,
      email: cemail,
      category: 'company',
      college: cname,
      coach_name: cname,
      coach_email: cemail,
      reg_date: new Date().toISOString(),
    });
    if (!res.success) {
      setBanner({ type: 'error', text: res.error || 'Could not add the company.' });
      return;
    }
    await reloadRegistrations();
    setCompanyName('');
    setCompanyEmail('');
    setShowAddCompany(false);
    setBanner({
      type: 'success',
      text: 'Company added to registry successfully. You can now provision access.',
    });
  };

  const renderClassificationLabel = (row: any) => {
    if (activeTab === 'college') return 'COLLEGE';
    if (activeTab === 'company') return 'COMPANY';
    if (activeTab === 'coach') return 'COACH';
    return String(row.category || activeTab).toUpperCase().replace(/_/g, ' ');
  };

  return (
    <div className="space-y-6 animate-in fade-in duration-300">
      {/* Top Toolbar: For Front Desk includes Book Appointment / Registrations switch + New Registration */}
      <div className="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
          <h2 className="text-2xl font-black text-[#0a192f] tracking-tight">
            {isFrontDesk && frontdeskMode === 'book' ? 'Book appointment' : 'Onboard Hub'}
          </h2>
          <p className="text-xs font-semibold text-slate-500 mt-0.5">
            {isFrontDesk && frontdeskMode === 'book'
              ? 'Schedule single or group appointments for registered athletes and visitors.'
              : 'Lifecycle distribution, credentials and registry access.'}
          </p>
        </div>

        <div className="flex flex-wrap items-center gap-2.5">
          {isFrontDesk && (
            <div className="inline-flex bg-white border border-slate-200 rounded-2xl p-1 shadow-sm">
              <button
                type="button"
                onClick={() => setFrontdeskMode('onboard')}
                className={`px-3.5 py-1.5 rounded-xl text-xs font-black uppercase tracking-wider transition ${
                  frontdeskMode === 'onboard'
                    ? 'bg-blue-600 text-white shadow-sm'
                    : 'text-slate-600 hover:bg-slate-50'
                }`}
              >
                Registrations &amp; Onboard
              </button>
              <button
                type="button"
                onClick={() => setFrontdeskMode('book')}
                className={`px-3.5 py-1.5 rounded-xl text-xs font-black uppercase tracking-wider transition inline-flex items-center gap-1.5 ${
                  frontdeskMode === 'book'
                    ? 'bg-blue-600 text-white shadow-sm'
                    : 'text-slate-600 hover:bg-slate-50'
                }`}
              >
                <Calendar size={13} />
                Book Appointment
              </button>
            </div>
          )}

          {(!isFrontDesk || frontdeskMode === 'onboard') && (
            <div className="relative">
              <input
                type="text"
                value={globalSearch}
                onChange={(e) => setGlobalSearch(e.target.value)}
                placeholder="Filter identities..."
                className="w-56 md:w-64 bg-white/90 border border-slate-200 rounded-xl py-2 px-4 text-xs font-semibold outline-none focus:ring-2 focus:ring-blue-500/20 shadow-sm"
              />
            </div>
          )}

          <button
            type="button"
            onClick={() => {
              const url =
                typeof window !== 'undefined'
                  ? `${window.location.origin}${window.location.pathname}#register`
                  : '#register';
              void navigator.clipboard.writeText(url);
              setCopiedLink(true);
              setTimeout(() => setCopiedLink(false), 2000);
            }}
            className="px-3.5 py-2 bg-white hover:bg-slate-50 border border-slate-200 text-slate-700 rounded-xl text-xs font-bold transition flex items-center gap-1.5 shadow-sm"
          >
            <Copy size={13} />
            {copiedLink ? 'Copied Link!' : 'Copy Shareable Link'}
          </button>

          <button
            type="button"
            onClick={() => navigate('register')}
            className="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold shadow-sm transition flex items-center gap-1.5"
          >
            <UserPlus size={14} />
            + New Registration
          </button>
        </div>
      </div>

      {isFrontDesk && frontdeskMode === 'book' ? (
        <FrontdeskBookAppointmentPanel athletesList={registrations} />
      ) : (
        <>
          {banner && (
            <div
              className={`p-4 rounded-2xl border text-xs font-bold flex items-center justify-between ${
                banner.type === 'success'
                  ? 'bg-emerald-50 border-emerald-200 text-emerald-700'
                  : banner.type === 'error'
                  ? 'bg-red-50 border-red-200 text-red-700'
                  : 'bg-blue-50 border-blue-200 text-blue-700'
              }`}
            >
              <span>{banner.text}</span>
              <button type="button" onClick={() => setBanner(null)} className="opacity-70 hover:opacity-100">
                <X size={15} />
              </button>
            </div>
          )}

          {/* 5 Category Tabs matching legacy-php/it_athlete_visitors.php lines 682-688 */}
          <div className="flex flex-wrap gap-2 bg-white/90 backdrop-blur-2xl border border-slate-200/80 rounded-3xl shadow-sm p-2 w-fit">
            {ONBOARD_TABS.map((t) => (
              <button
                key={t.key}
                type="button"
                onClick={() => setActiveTab(t.key)}
                className={`px-4 py-2 rounded-2xl text-xs font-black tracking-widest transition-all ${
                  activeTab === t.key
                    ? 'bg-blue-600 text-white shadow-sm'
                    : 'bg-white text-slate-600 hover:bg-blue-50'
                }`}
              >
                {t.label}
              </button>
            ))}
          </div>

          {/* Registry Table Card matching legacy-php/it_athlete_visitors.php lines 690-1207 */}
          <div className="bg-white/95 backdrop-blur-2xl border border-slate-200/80 rounded-3xl shadow-sm overflow-hidden">
            {/* Tab Search Bar (+ Add Company when in Company tab) */}
            <div className="p-4 border-b border-slate-100 bg-slate-50/40 flex flex-wrap items-center justify-between gap-4">
              <div className="relative flex-1 max-w-md">
                <Search
                  size={15}
                  className="absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"
                />
                <input
                  type="text"
                  value={tabSearches[activeTab]}
                  onChange={(e) =>
                    setTabSearches((prev) => ({ ...prev, [activeTab]: e.target.value }))
                  }
                  placeholder={currentTabConfig.searchPlaceholder}
                  className="w-full bg-white border border-slate-200 rounded-xl py-2.5 pl-10 pr-3 text-sm font-semibold outline-none focus:ring-2 focus:ring-blue-500/20 shadow-sm"
                />
              </div>

              {activeTab === 'company' && (
                <button
                  type="button"
                  onClick={() => setShowAddCompany(true)}
                  className="px-4 py-2.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-black uppercase tracking-widest transition-all shadow-sm flex items-center gap-1.5"
                >
                  <span>+</span>
                  <span>Add Company</span>
                </button>
              )}
            </div>

            <div className="overflow-x-auto">
              <table className="w-full text-left">
                <thead>
                  <tr className="bg-slate-50/50 border-b border-slate-100 text-[10px] font-black text-slate-400 uppercase tracking-widest">
                    <th className="p-5">Registry Identity</th>
                    <th className="p-5">Classification</th>
                    <th className="p-5 text-center">Dispatch Status</th>
                    <th className="p-5 text-right">Access Control</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {isLoading ? (
                    <tr>
                      <td colSpan={4} className="p-16 text-center text-slate-400 font-bold text-sm">
                        Loading registry identities...
                      </td>
                    </tr>
                  ) : visibleRows.length === 0 ? (
                    <tr>
                      <td colSpan={4} className="p-16 text-center text-slate-400 font-bold text-sm">
                        No {currentTabConfig.label.toLowerCase()} identities found.
                      </td>
                    </tr>
                  ) : (
                    visibleRows.map((row) => {
                      const dispName = String(
                        row.full_name ||
                          row.company_name ||
                          row.coach_name ||
                          row.college ||
                          `Unnamed #${row.id}`
                      ).trim();
                      const dispEmail = String(
                        row.email || row.company_email || row.coach_email || '[No Email]'
                      ).trim();
                      const status = resolveRowStatus(row);
                      const parsedNote = parseCounsellingSummaryNote(row.counselling_notes_summary);
                      const assignedPkg = assignedPackages[String(row.id)];

                      return (
                        <tr
                          key={`${activeTab}-${row.id}`}
                          className="hover:bg-slate-50/60 transition-colors"
                        >
                          <td className="p-5">
                            <div className="flex items-center gap-4">
                              <div className="w-12 h-12 rounded-2xl bg-slate-100 border border-slate-200 flex items-center justify-center text-slate-500 text-xs font-black shrink-0">
                                {dispName.slice(0, 1).toUpperCase()}
                              </div>
                              <div className="flex flex-col">
                                <button
                                  type="button"
                                  onClick={() =>
                                    setCredModal({
                                      name: dispName,
                                      username: status.username,
                                      password: status.password_display,
                                    })
                                  }
                                  className="text-left text-sm font-black text-[#0a192f] hover:text-blue-600 transition-colors"
                                >
                                  {dispName}
                                </button>
                                <span className="text-[10px] text-slate-400 font-bold uppercase tracking-widest mt-0.5">
                                  {dispEmail}
                                </span>
                                {assignedPkg && (
                                  <span className="mt-1 inline-block w-fit px-2 py-0.5 rounded bg-indigo-50 text-indigo-700 border border-indigo-100 text-[9px] font-bold">
                                    {assignedPkg.package_name} ({assignedPkg.remaining_sessions}/
                                    {assignedPkg.total_sessions} left)
                                  </span>
                                )}
                                {(parsedNote.breakdown.length > 0 || parsedNote.remarks) && (
                                  <div className="mt-1.5 flex flex-col gap-1 max-w-[220px]">
                                    {parsedNote.breakdown.length > 0 && (
                                      <div className="flex flex-wrap gap-1">
                                        {parsedNote.breakdown.map((b, idx) => (
                                          <span
                                            key={idx}
                                            className="px-1.5 py-0.5 rounded text-[8px] font-black uppercase bg-blue-50 text-blue-600 border border-blue-100"
                                          >
                                            {b}
                                          </span>
                                        ))}
                                      </div>
                                    )}
                                    {parsedNote.remarks && (
                                      <p className="text-[9px] text-slate-400 italic border-l-2 border-slate-200 pl-2">
                                        {parsedNote.remarks}
                                      </p>
                                    )}
                                  </div>
                                )}
                              </div>
                            </div>
                          </td>

                          <td className="p-5">
                            <span className="px-3 py-1 bg-white border border-slate-200 rounded-lg text-[9px] font-black uppercase tracking-widest text-slate-500">
                              {renderClassificationLabel(row)}
                            </span>
                          </td>

                          <td className="p-5 text-center">
                            {status.onboarded && status.is_active ? (
                              <div className="flex flex-col items-center">
                                <span className="px-3 py-1 bg-emerald-50 text-emerald-600 border border-emerald-100 rounded-lg text-[9px] font-black uppercase tracking-widest">
                                  Access Active
                                </span>
                                <span className="text-[9px] text-slate-400 font-bold mt-1">
                                  Logged: {status.logged_date}
                                </span>
                              </div>
                            ) : status.onboarded && !status.is_active ? (
                              <span className="px-3 py-1 bg-red-50 text-red-600 border border-red-100 rounded-lg text-[9px] font-black uppercase tracking-widest">
                                Deactivated
                              </span>
                            ) : (
                              <span className="px-3 py-1 bg-slate-100 text-slate-400 border border-slate-200 rounded-lg text-[9px] font-black uppercase tracking-widest">
                                Pending Onboard
                              </span>
                            )}
                          </td>

                          <td className="p-5 text-right">
                            <div className="flex items-center justify-end gap-2 flex-wrap">
                              {(activeTab === 'athlete' || activeTab === 'visitor') && (
                                <button
                                  type="button"
                                  onClick={() => handleOpenAssignPackage(row)}
                                  className="px-3.5 py-2 bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 rounded-xl text-[10px] font-black uppercase tracking-widest transition-all"
                                >
                                  Assign Package
                                </button>
                              )}

                              <button
                                type="button"
                                onClick={() => handleOnboardAccess(row)}
                                disabled={busyRowId === String(row.id)}
                                className={
                                  !status.onboarded
                                    ? 'px-5 py-2 bg-[#0a192f] hover:bg-slate-800 text-white rounded-xl text-[10px] font-black uppercase tracking-widest transition-all shadow-sm'
                                    : 'px-4 py-2 bg-white hover:bg-blue-50 text-blue-600 border border-slate-200 rounded-xl text-[10px] font-black uppercase tracking-widest transition-all'
                                }
                              >
                                {busyRowId === String(row.id) ? 'Working…' : 'Onboard Access'}
                              </button>

                              {status.onboarded && status.is_active && (
                                <button
                                  type="button"
                                  onClick={() => handleDeactivateAccess(row)}
                                  disabled={busyRowId === String(row.id)}
                                  className="px-4 py-2 bg-red-50 hover:bg-red-100 text-red-700 border border-red-200 rounded-xl text-[10px] font-black uppercase tracking-widest transition-all"
                                >
                                  Deactivate
                                </button>
                              )}
                            </div>
                          </td>
                        </tr>
                      );
                    })
                  )}
                </tbody>
              </table>
            </div>
          </div>
        </>
      )}

      {/* Package Assignment Slide-Out Drawer (matching legacy-php/it_athlete_visitors.php lines 1211-1266) */}
      {pkgTarget && (
        <div
          className="fixed inset-0 z-50 bg-slate-900/40 backdrop-blur-sm flex justify-end"
          onClick={() => setPkgTarget(null)}
        >
          <div
            className="h-full w-full sm:w-[440px] bg-white shadow-2xl flex flex-col border-l border-slate-200"
            onClick={(e) => e.stopPropagation()}
          >
            <div className="p-6 border-b border-slate-100 flex items-center justify-between bg-slate-50">
              <div>
                <h3 className="text-xl font-black text-[#0a192f]">Assign Package</h3>
                <p className="text-sm font-semibold text-slate-500 mt-0.5">
                  For: {pkgTarget.name}
                </p>
              </div>
              <button
                type="button"
                onClick={() => setPkgTarget(null)}
                className="w-8 h-8 flex items-center justify-center rounded-xl bg-slate-200 hover:bg-slate-300 text-slate-600"
              >
                <X size={16} />
              </button>
            </div>

            <div className="p-6 flex-1 overflow-y-auto space-y-5">
              {pkgAlert && (
                <div
                  className={`p-3.5 rounded-xl border text-xs font-bold flex items-center gap-2 ${
                    pkgAlert.isError
                      ? 'border-red-200 bg-red-50 text-red-700'
                      : 'border-emerald-200 bg-emerald-50 text-emerald-700'
                  }`}
                >
                  <CheckCircle2 size={14} />
                  <span>{pkgAlert.msg}</span>
                </div>
              )}

              <div>
                <label className="block text-xs font-bold text-slate-500 uppercase tracking-widest mb-2">
                  Package Selection
                </label>
                <select
                  value={selectedPkgId}
                  onChange={(e) => handlePkgSelectChange(e.target.value)}
                  className="w-full bg-white border border-slate-300 rounded-xl px-4 py-3 text-sm font-bold text-slate-700 outline-none focus:ring-2 focus:ring-blue-500/20"
                >
                  <option value="">-- Select a Package --</option>
                  {packageCatalog.map((pkg) => (
                    <option key={pkg.id} value={String(pkg.id)}>
                      {pkg.display_name || pkg.name} — ₹{pkg.price} ({pkg.total_sessions} sessions · {pkg.validity_days}d)
                    </option>
                  ))}
                  <option value="custom_package">Customizable Package — Custom sessions</option>
                </select>
              </div>

              <div className="grid grid-cols-2 gap-4">
                <div>
                  <label className="block text-xs font-bold text-slate-500 uppercase tracking-widest mb-2">
                    Total Pack Sessions
                  </label>
                  <input
                    type="number"
                    min={0}
                    readOnly={!isCustomPkgSelected}
                    value={pkgTotalSessions}
                    onChange={(e) => setPkgTotalSessions(Math.max(0, Number(e.target.value)))}
                    className={`w-full border rounded-xl px-4 py-3 text-sm font-black outline-none ${
                      isCustomPkgSelected
                        ? 'bg-white border-slate-300 text-slate-800'
                        : 'bg-slate-50 border-slate-200 text-slate-500'
                    }`}
                  />
                </div>
                <div>
                  <label className="block text-xs font-bold text-slate-500 uppercase tracking-widest mb-2">
                    Completed Sessions
                  </label>
                  <input
                    type="number"
                    min={0}
                    max={pkgTotalSessions || undefined}
                    value={pkgCompletedSessions}
                    onChange={(e) => {
                      const val = Math.max(0, Number(e.target.value));
                      setPkgCompletedSessions(
                        pkgTotalSessions > 0 ? Math.min(val, pkgTotalSessions) : val
                      );
                    }}
                    className="w-full bg-white border border-slate-300 rounded-xl px-4 py-3 text-sm font-black text-slate-800 outline-none"
                  />
                </div>
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-500 uppercase tracking-widest mb-2">
                  Remaining Sessions
                </label>
                <input
                  type="number"
                  readOnly
                  value={pkgRemainingSessions}
                  className="w-full bg-blue-50 border border-blue-200 rounded-xl px-4 py-3 text-2xl font-black text-blue-700 text-center outline-none"
                />
              </div>
            </div>

            <div className="p-6 border-t border-slate-100 bg-white">
              <button
                type="button"
                disabled={isSavingPkg}
                onClick={() => void handleApplyAndSyncPackage()}
                className="w-full py-3.5 bg-[#0a192f] hover:bg-blue-800 text-white rounded-xl text-sm font-black uppercase tracking-widest shadow-lg transition-all disabled:opacity-60"
              >
                {isSavingPkg ? 'Saving...' : 'Apply & Sync'}
              </button>
            </div>
          </div>
        </div>
      )}

      {/* User Credentials Modal (matching legacy-php/it_athlete_visitors.php lines 1563-1589) */}
      {credModal && (
        <div
          className="fixed inset-0 z-50 bg-slate-900/40 backdrop-blur-sm flex items-center justify-center p-4"
          onClick={() => setCredModal(null)}
        >
          <div
            className="bg-white w-full max-w-sm rounded-3xl shadow-2xl overflow-hidden"
            onClick={(e) => e.stopPropagation()}
          >
            <div className="p-6 border-b border-slate-100 bg-slate-50 flex items-center justify-between">
              <h3 className="text-lg font-black text-[#0a192f]">User Credentials</h3>
              <button
                type="button"
                onClick={() => setCredModal(null)}
                className="w-8 h-8 flex items-center justify-center rounded-xl bg-slate-200 hover:bg-slate-300 text-slate-600"
              >
                <X size={16} />
              </button>
            </div>
            <div className="p-6 space-y-4">
              <p className="text-center text-xs font-black text-slate-400 uppercase tracking-widest">
                {credModal.name}
              </p>
              <div className="bg-slate-50 p-4 rounded-2xl border border-slate-100">
                <p className="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-1">
                  Username / Email
                </p>
                <p className="text-sm font-bold text-[#0a192f] break-all">{credModal.username}</p>
              </div>
              <div className="bg-blue-50 p-4 rounded-2xl border border-blue-100">
                <p className="text-[10px] font-black text-blue-400 uppercase tracking-widest mb-1">
                  Current Password
                </p>
                <p className="text-sm font-black text-blue-700">{credModal.password}</p>
              </div>
            </div>
            <div className="p-5 border-t border-slate-100 bg-slate-50 flex justify-center">
              <button
                type="button"
                onClick={() => setCredModal(null)}
                className="px-8 py-2.5 bg-[#0a192f] text-white rounded-xl text-[10px] font-black uppercase tracking-widest"
              >
                Done
              </button>
            </div>
          </div>
        </div>
      )}

      {/* Manual Add Company Modal (matching legacy-php/it_athlete_visitors.php lines 1591-1617) */}
      {showAddCompany && (
        <div
          className="fixed inset-0 z-50 bg-slate-900/40 backdrop-blur-sm flex items-center justify-center p-4"
          onClick={() => setShowAddCompany(false)}
        >
          <div
            className="bg-white w-full max-w-md rounded-3xl shadow-2xl overflow-hidden"
            onClick={(e) => e.stopPropagation()}
          >
            <div className="p-6 border-b border-slate-100 bg-slate-50 flex items-center justify-between">
              <h3 className="text-lg font-black text-[#0a192f]">Add Manual Company</h3>
              <button
                type="button"
                onClick={() => setShowAddCompany(false)}
                className="w-8 h-8 flex items-center justify-center rounded-xl bg-slate-200 hover:bg-slate-300 text-slate-600"
              >
                <X size={16} />
              </button>
            </div>
            <form onSubmit={handleAddCompanySubmit}>
              <div className="p-6 space-y-4">
                <div>
                  <label className="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-1">
                    Company Name
                  </label>
                  <input
                    required
                    type="text"
                    value={companyName}
                    onChange={(e) => setCompanyName(e.target.value)}
                    placeholder="e.g. Acme Corporation"
                    className="w-full bg-slate-50 border border-slate-200 rounded-2xl p-3.5 text-sm font-bold text-[#0a192f] outline-none"
                  />
                </div>
                <div>
                  <label className="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-1">
                    Company Email
                  </label>
                  <input
                    required
                    type="email"
                    value={companyEmail}
                    onChange={(e) => setCompanyEmail(e.target.value)}
                    placeholder="contact@acme.com"
                    className="w-full bg-slate-50 border border-slate-200 rounded-2xl p-3.5 text-sm font-bold text-[#0a192f] outline-none"
                  />
                </div>
                <p className="text-[11px] text-slate-400 font-semibold italic">
                  Identity will be added to the registry. You must still &quot;Onboard Access&quot;
                  to provide portal credentials.
                </p>
              </div>
              <div className="p-5 border-t border-slate-100 bg-slate-50 flex gap-3">
                <button
                  type="button"
                  onClick={() => setShowAddCompany(false)}
                  className="flex-1 px-5 py-3 bg-white border border-slate-200 text-slate-500 rounded-2xl text-[10px] font-black uppercase tracking-widest"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="flex-1 px-5 py-3 bg-blue-600 hover:bg-blue-700 text-white rounded-2xl text-[10px] font-black uppercase tracking-widest"
                >
                  Add Company
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
};
