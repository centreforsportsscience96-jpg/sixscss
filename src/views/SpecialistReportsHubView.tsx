import React, { useEffect, useMemo, useState } from 'react';
import { ArrowLeft, FileText, Search, Layers, Lock } from 'lucide-react';
import { Department, DepartmentKind, ExtendedRegistration, ReportAccessGrant, SessionAllocation } from '../types';
import {
  DEPARTMENT_KIND_BADGES,
  DEPARTMENT_KIND_LABELS,
  readLocalRecords,
  resolveDepartmentKindFromName,
  STORAGE_KEYS
} from '../lib/departmentHelpers';
import { loadReportAccessGrants } from '../lib/reportAccessGrants';
import { resolveModuleDepartment } from '../lib/reportOwnership';
import { hydrateSessionAllocations } from '../lib/sessionHydration';
import { openPatientRecord } from '../lib/patientAccess';
import { findOwnStaff, ownReportKinds } from '../lib/specialistScope';
import { DEMO_DEPARTMENTS, isSupabaseConfigured, supabase } from '../lib/supabase';
import { useSpecialistStaff } from '../lib/useSpecialistStaff';
import { useAuth } from '../context/AuthContext';
import { PhysioClinicalModule } from '../components/clinical/PhysioClinicalModule';
import { SncClinicalModule } from '../components/clinical/SncClinicalModule';
import { BiomechClinicalModule } from '../components/clinical/BiomechClinicalModule';
import { PsychologyClinicalModule } from '../components/clinical/PsychologyClinicalModule';
import { NutritionClinicalModule } from '../components/clinical/NutritionClinicalModule';

const REPORT_KINDS: DepartmentKind[] = ['physio', 'snc', 'biomech', 'psych', 'nutrition'];
const REPORT_STORES: Record<string, string> = {
  physio: STORAGE_KEYS.PHYSIO_REPORTS,
  snc: STORAGE_KEYS.SNC_REPORTS,
  biomech: STORAGE_KEYS.BIOMECH_CASES,
  psych: STORAGE_KEYS.PSYCH_REPORTS,
  nutrition: STORAGE_KEYS.NUTRITION_REPORTS
};

const DEPT_FILTER_TABS: { id: 'all' | DepartmentKind; label: string }[] = [
  { id: 'all', label: 'All Departments' },
  { id: 'biomech', label: 'Biomechanics' },
  { id: 'physio', label: 'Physiotherapy' },
  { id: 'snc', label: 'S&C' },
  { id: 'psych', label: 'Psychology' },
  { id: 'nutrition', label: 'Nutrition' }
];

export const SpecialistReportsHubView: React.FC = () => {
  const { user, departmentsList } = useAuth();
  const { staffList } = useSpecialistStaff();
  const departments: Department[] = departmentsList?.length ? departmentsList : DEMO_DEPARTMENTS;

  const [deptFilter, setDeptFilter] = useState<'all' | DepartmentKind>('all');
  const [searchQuery, setSearchQuery] = useState('');
  const [registrations, setRegistrations] = useState<ExtendedRegistration[]>([]);
  const [sessions, setSessions] = useState<SessionAllocation[]>([]);
  const [loadError, setLoadError] = useState<string | null>(null);
  const [selectedClient, setSelectedClient] = useState<{
    athlete: ExtendedRegistration;
    kind: DepartmentKind;
    departmentId: number;
    reportId?: number | null;
    kinds: DepartmentKind[];
  } | null>(null);
  const openClient = async (client: NonNullable<typeof selectedClient>) => {
    const access = await openPatientRecord(client.athlete.id, client.kind);
    if (access.allowed) setSelectedClient(client);
    else setLoadError(access.message);
  };
  const [accessGrants, setAccessGrants] = useState<ReportAccessGrant[]>([]);

  const currentStaff = useMemo(() => {
    // Their own staff record only: this id becomes the author of the reports they save
    return (
      findOwnStaff(staffList, user) || {
        id: Number(user?.id) || 0,
        staff_id: `USR-${user?.id || '0'}`,
        full_name: user?.full_name || 'Attending Specialist',
        email: user?.email || '',
        phone: '',
        designation: user?.role || 'Specialist',
        primary_department_id: 1,
        department_name: departments[0]?.name || 'Physiotherapy & Rehabilitation',
        mapped_department_ids: [],
        is_active: true
      }
    );
  }, [user, staffList, departments]);

  useEffect(() => {
    if (!currentStaff?.id) {
      setAccessGrants([]);
      return;
    }
    loadReportAccessGrants(currentStaff.id).then(setAccessGrants);
  }, [currentStaff?.id]);

  // Only this specialist's patients: booked with them, or with a report they wrote
  useEffect(() => {
    let mounted = true;
    const loadOwnPatients = async () => {
      const staffId = Number(currentStaff.id);
      if (!isSupabaseConfigured || !(staffId > 0)) return;
      const { data: rows, error } = await supabase
        .from('session_allocations')
        .select('id, registration_id, staff_id, department_id, status')
        .eq('staff_id', staffId);
      const own = hydrateSessionAllocations(rows || [], { departments });
      const authored = REPORT_KINDS.flatMap((k) => readLocalRecords<any>(REPORT_STORES[k], []))
        .filter((r) => Number(r.specialist_id) === staffId)
        .map((r) => Number(r.athlete_id));
      const patientIds = [
        ...new Set([...own.filter((s) => s.status !== 'cancelled').map((s) => Number(s.registration_id)), ...authored])
      ].filter((id) => id > 0);
      const { data: regs, error: regError } = patientIds.length
        ? await supabase.from('registrations').select('*').in('id', patientIds).order('full_name')
        : { data: [], error: null };
      if (!mounted) return;
      setLoadError(error || regError ? 'Your patients could not be loaded. Refresh to try again.' : null);
      setSessions(own);
      setRegistrations((regs || []) as ExtendedRegistration[]);
    };
    void loadOwnPatients();
    return () => {
      mounted = false;
    };
  }, [currentStaff.id, departments]);

  // Build client report cards across all 5 department report stores + assigned allocations
  const clientCards = useMemo(() => {
    const staffId = Number(currentStaff.id);
    const stores = REPORT_KINDS.map((k) => ({ kind: k, rows: readLocalRecords<any>(REPORT_STORES[k], []) }));

    return registrations
      .map((reg) => {
        const bookedKinds = ownReportKinds(sessions, staffId, reg.id);
        const counts = {} as Record<DepartmentKind, any[]>;
        for (const { kind, rows } of stores) {
          // Booked in that department: its reports for this patient. Otherwise only the ones they wrote.
          counts[kind] = rows.filter(
            (r) =>
              Number(r.athlete_id) === Number(reg.id) &&
              (bookedKinds.includes(kind) || Number(r.specialist_id) === staffId)
          );
        }
        const presentKinds = REPORT_KINDS.filter((k) => bookedKinds.includes(k) || counts[k].length > 0);
        const primaryKind = bookedKinds[0] || presentKinds[0] || 'physio';
        const primaryDept =
          departments.find((d) => resolveDepartmentKindFromName(d.name) === primaryKind) || departments[0];
        return { reg, primaryDept, primaryKind, presentKinds, counts };
      })
      .filter((card) => {
        if (deptFilter !== 'all' && !card.presentKinds.includes(deptFilter)) return false;
        if (searchQuery.trim()) {
          const q = searchQuery.toLowerCase();
          return (
            card.reg.full_name.toLowerCase().includes(q) ||
            (card.reg.athlete_uid || '').toLowerCase().includes(q) ||
            (card.reg.sport_type || '').toLowerCase().includes(q)
          );
        }
        return true;
      });
  }, [registrations, sessions, currentStaff.id, departments, deptFilter, searchQuery]);

  if (selectedClient) {
    const { departmentId: moduleDepartmentId } = resolveModuleDepartment(
      departments,
      selectedClient.departmentId,
      selectedClient.kind
    );
    const isReplacement = accessGrants.some(
      (g) =>
        g.is_active &&
        Number(g.athlete_id) === Number(selectedClient.athlete.id) &&
        (!g.department_id || Number(g.department_id) === Number(moduleDepartmentId))
    );

    const props = {
      athlete: selectedClient.athlete,
      specialistId: currentStaff.id,
      specialistName: user?.full_name || currentStaff.full_name,
      departmentId: moduleDepartmentId,
      initialReportId: selectedClient.reportId,
      defaultView: 'report' as const
    };
    return (
      <div className="space-y-4">
        {isReplacement && (
          <div className="p-4 rounded-2xl bg-slate-900 text-white flex items-center justify-between shadow-md">
            <div className="flex items-center gap-3">
              <div className="w-9 h-9 rounded-xl bg-amber-500/20 text-amber-400 flex items-center justify-center font-bold">
                <Lock className="w-5 h-5" />
              </div>
              <div>
                <p className="text-xs font-black">
                  You are the replacement specialist
                </p>
                <p className="text-3xs text-slate-300">
                  You can read this department's earlier reports for this athlete. Reports written by another specialist cannot be changed.
                </p>
              </div>
            </div>
            <span className="px-3 py-1 rounded-full bg-amber-400 text-slate-950 text-[10px] font-black uppercase tracking-wider">
              Read-Only
            </span>
          </div>
        )}

        <div className="bg-white/95 border border-slate-200 rounded-2xl p-3 shadow-sm flex flex-wrap items-center justify-between gap-3 no-print">
          <button
            type="button"
            onClick={() => setSelectedClient(null)}
            className="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 text-xs font-black flex items-center gap-1.5"
          >
            <ArrowLeft className="w-4 h-4" />
            Back to Reports Hub
          </button>
          <div className="flex flex-wrap gap-1.5">
            {selectedClient.kinds.map((k) => {
              const badge = DEPARTMENT_KIND_BADGES[k];
              return (
                <button
                  key={k}
                  type="button"
                  onClick={() => setSelectedClient({ ...selectedClient, kind: k, reportId: null })}
                  className={`px-3 py-1.5 rounded-xl text-xs font-black border ${
                    selectedClient.kind === k
                      ? 'bg-[#0a192f] text-white border-[#0a192f]'
                      : `${badge.bg} ${badge.text} ${badge.border}`
                  }`}
                >
                  {DEPARTMENT_KIND_LABELS[k]}
                </button>
              );
            })}
          </div>
        </div>
        {selectedClient.kind === 'physio' && <PhysioClinicalModule {...props} />}
        {selectedClient.kind === 'snc' && <SncClinicalModule {...props} />}
        {selectedClient.kind === 'biomech' && <BiomechClinicalModule {...props} />}
        {selectedClient.kind === 'psych' && <PsychologyClinicalModule {...props} />}
        {selectedClient.kind === 'nutrition' && <NutritionClinicalModule {...props} />}
      </div>
    );
  }

  return (
    <div className="space-y-6">
      {/* Header matching specialist_reports.php */}
      <div className="bg-gradient-to-r from-[#0a192f] to-[#005af5] rounded-3xl p-6 text-white shadow-xl flex flex-wrap items-center justify-between gap-4">
        <div>
          <p className="text-[10px] font-black uppercase tracking-widest text-blue-200">
            Legacy specialist_reports.php · Multi-Department Launcher
          </p>
          <h2 className="text-2xl font-black tracking-tight mt-0.5">Clients Assigned to You — Reports Hub</h2>
          <p className="text-xs text-blue-100 mt-1">
            Patients booked with you, and the reports for the departments you saw them in.
          </p>
        </div>
        <div className="relative min-w-[240px]">
          <Search className="w-4 h-4 text-blue-200 absolute left-3 top-2.5" />
          <input
            type="text"
            placeholder="Search athlete name or ID..."
            value={searchQuery}
            onChange={(e) => setSearchQuery(e.target.value)}
            className="w-full pl-9 pr-3 py-2 rounded-xl bg-white/15 border border-white/25 text-xs text-white placeholder-blue-200 outline-none"
          />
        </div>
      </div>

      {/* Multi-Department Filter Pills */}
      <div className="bg-white/95 border border-slate-200 rounded-2xl p-2.5 flex flex-wrap gap-2 shadow-sm">
        {DEPT_FILTER_TABS.map((tab) => (
          <button
            key={tab.id}
            type="button"
            onClick={() => setDeptFilter(tab.id)}
            className={`px-3.5 py-1.5 rounded-xl text-xs font-black transition ${
              deptFilter === tab.id ? 'bg-[#005af5] text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100'
            }`}
          >
            {tab.label}
          </button>
        ))}
      </div>

      {loadError && <p className="text-xs font-bold text-rose-600">{loadError}</p>}
      {!loadError && clientCards.length === 0 && (
        <p className="text-xs text-slate-400 py-8 text-center">No patients to show.</p>
      )}

      {/* Client Cards Grid */}
      <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
        {clientCards.map(({ reg, primaryDept, primaryKind, presentKinds, counts }) => {
          const totalReports =
            counts.physio.length +
            counts.snc.length +
            counts.biomech.length +
            counts.psych.length +
            counts.nutrition.length;
          return (
            <div key={reg.id} className="bg-white/95 border border-slate-200 rounded-2xl p-5 shadow-sm flex flex-col justify-between gap-4">
              <div className="space-y-2">
                <div className="flex items-start justify-between gap-2">
                  <div>
                    <h4 className="text-sm font-black text-slate-900">{reg.full_name}</h4>
                    <p className="text-[11px] font-semibold text-slate-500">
                      {reg.athlete_uid} · {reg.sport_type}
                    </p>
                  </div>
                  <span className="px-2.5 py-1 rounded-full bg-slate-100 text-slate-700 text-[10px] font-black flex items-center gap-1">
                    <Layers className="w-3 h-3" /> {totalReports} Reports
                  </span>
                </div>

                <div className="flex flex-wrap gap-1.5 pt-1">
                  {presentKinds.map((k) => {
                    const badge = DEPARTMENT_KIND_BADGES[k];
                    return (
                      <button
                        key={k}
                        type="button"
                        onClick={() =>
                          openClient({
                            athlete: reg,
                            kind: k,
                            departmentId: primaryDept.id,
                            reportId: counts[k][0]?.id || null,
                            kinds: presentKinds
                          })
                        }
                        className={`px-2 py-0.5 rounded-full text-[10px] font-black border ${badge.bg} ${badge.text} ${badge.border} hover:opacity-80`}
                      >
                        {DEPARTMENT_KIND_LABELS[k]} ({counts[k].length})
                      </button>
                    );
                  })}
                </div>
              </div>

              <button
                type="button"
                onClick={() =>
                  openClient({
                    athlete: reg,
                    kind: deptFilter === 'all' ? primaryKind : deptFilter,
                    departmentId: primaryDept.id,
                    kinds: presentKinds
                  })
                }
                className="w-full py-2.5 rounded-xl bg-slate-900 hover:bg-[#005af5] text-white text-xs font-black flex items-center justify-center gap-1.5 transition"
              >
                <FileText className="w-3.5 h-3.5" /> View Clinical Reports
              </button>
            </div>
          );
        })}
      </div>
    </div>
  );
};

