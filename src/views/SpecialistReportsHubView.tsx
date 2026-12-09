import React, { useEffect, useMemo, useState } from 'react';
import { ArrowLeft, FileText, Search, Layers, Lock } from 'lucide-react';
import { Department, DepartmentKind, ExtendedRegistration, ReportAccessGrant } from '../types';
import {
  DEPARTMENT_KIND_BADGES,
  DEPARTMENT_KIND_LABELS,
  readLocalRecords,
  resolveDepartmentKindFromName,
  STORAGE_KEYS
} from '../lib/departmentHelpers';
import { loadReportAccessGrants } from '../lib/reportAccessGrants';
import { DEMO_DEPARTMENTS, isSupabaseConfigured, supabase, usersToStaffList } from '../lib/supabase';
import { useAuth } from '../context/AuthContext';
import { PhysioClinicalModule } from '../components/clinical/PhysioClinicalModule';
import { SncClinicalModule } from '../components/clinical/SncClinicalModule';
import { BiomechClinicalModule } from '../components/clinical/BiomechClinicalModule';
import { PsychologyClinicalModule } from '../components/clinical/PsychologyClinicalModule';
import { NutritionClinicalModule } from '../components/clinical/NutritionClinicalModule';

const DEPT_FILTER_TABS: { id: 'all' | DepartmentKind; label: string }[] = [
  { id: 'all', label: 'All Departments' },
  { id: 'biomech', label: 'Biomechanics' },
  { id: 'physio', label: 'Physiotherapy' },
  { id: 'snc', label: 'S&C' },
  { id: 'psych', label: 'Psychology' },
  { id: 'nutrition', label: 'Nutrition' }
];

export const SpecialistReportsHubView: React.FC = () => {
  const { user, departmentsList, usersList } = useAuth();
  const departments: Department[] = departmentsList?.length ? departmentsList : DEMO_DEPARTMENTS;

  const [deptFilter, setDeptFilter] = useState<'all' | DepartmentKind>('all');
  const [searchQuery, setSearchQuery] = useState('');
  const [registrations, setRegistrations] = useState<ExtendedRegistration[]>([]);
  const [selectedClient, setSelectedClient] = useState<{
    athlete: ExtendedRegistration;
    kind: DepartmentKind;
    departmentId: number;
    reportId?: number | null;
  } | null>(null);
  const [accessGrants, setAccessGrants] = useState<ReportAccessGrant[]>([]);

  const currentStaff = useMemo(() => {
    const email = (user?.email || '').toLowerCase();
    const mappedStaff = usersToStaffList(usersList);
    return (
      mappedStaff.find((s) => s.email?.toLowerCase() === email) ||
      mappedStaff.find((s) => s.full_name?.toLowerCase() === (user?.full_name || '').toLowerCase()) ||
      mappedStaff[0] || {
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
  }, [user, usersList, departments]);

  useEffect(() => {
    if (!currentStaff?.id) {
      setAccessGrants([]);
      return;
    }
    loadReportAccessGrants(currentStaff.id).then(setAccessGrants);
  }, [currentStaff?.id]);

  useEffect(() => {
    let mounted = true;
    const loadRegs = async () => {
      let rows: ExtendedRegistration[] = [];
      if (isSupabaseConfigured) {
        try {
          const { data } = await supabase
            .from('registrations')
            .select('*')
            .order('created_at', { ascending: false });
          if (Array.isArray(data)) rows = data as ExtendedRegistration[];
        } catch {
          // Graceful fallback
        }
      }
      if (rows.length === 0) {
        rows = [
          {
            id: 101,
            athlete_uid: 'ATH-2026-101',
            full_name: 'Aarav Sharma',
            dob: '2006-05-14',
            gender: 'Male',
            phone: '+91 98450 11223',
            email: 'aarav.sharma@css.org',
            category: 'Athlete',
            billing_category: 'Regular',
            sport_type: 'Athletics (400m Sprint)',
            allotted_department_id: 1,
            created_at: new Date().toISOString()
          }
        ];
      }
      if (mounted) setRegistrations(rows);
    };
    loadRegs();
    return () => {
      mounted = false;
    };
  }, []);

  // Build client report cards across all 5 department report stores + assigned allocations
  const clientCards = useMemo(() => {
    const physio = readLocalRecords<any>(STORAGE_KEYS.PHYSIO_REPORTS, []);
    const snc = readLocalRecords<any>(STORAGE_KEYS.SNC_REPORTS, []);
    const biomech = readLocalRecords<any>(STORAGE_KEYS.BIOMECH_CASES, []);
    const psych = readLocalRecords<any>(STORAGE_KEYS.PSYCH_REPORTS, []);
    const nutrition = readLocalRecords<any>(STORAGE_KEYS.NUTRITION_REPORTS, []);

    const mapForAth = (athId: number) => ({
      physio: physio.filter((r) => Number(r.athlete_id) === athId),
      snc: snc.filter((r) => Number(r.athlete_id) === athId),
      biomech: biomech.filter((r) => Number(r.athlete_id) === athId),
      psych: psych.filter((r) => Number(r.athlete_id) === athId),
      nutrition: nutrition.filter((r) => Number(r.athlete_id) === athId)
    });

    return registrations
      .map((reg) => {
        const dept = departments.find((d) => d.id === (reg.allotted_department_id || 1)) || departments[0];
        const primaryKind = resolveDepartmentKindFromName(dept.name);
        const counts = mapForAth(reg.id);
        const presentKinds = (['physio', 'snc', 'biomech', 'psych', 'nutrition'] as DepartmentKind[]).filter(
          (k) => counts[k].length > 0 || k === primaryKind
        );
        return {
          reg,
          primaryDept: dept,
          primaryKind: (primaryKind === 'other' ? 'physio' : primaryKind) as DepartmentKind,
          presentKinds,
          counts
        };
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
  }, [registrations, departments, deptFilter, searchQuery]);

  if (selectedClient) {
    const isReplacementReadOnly = accessGrants.some(
      (g) =>
        g.is_active &&
        g.athlete_id === selectedClient.athlete.id &&
        (!g.department_id || g.department_id === selectedClient.departmentId)
    );

    const props = {
      athlete: selectedClient.athlete,
      specialistId: currentStaff.id,
      specialistName: user?.full_name || currentStaff.full_name,
      departmentId: selectedClient.departmentId,
      initialReportId: selectedClient.reportId,
      defaultView: 'report' as const,
      isReadOnly: isReplacementReadOnly
    };
    return (
      <div className="space-y-4">
        {isReplacementReadOnly && (
          <div className="p-4 rounded-2xl bg-slate-900 text-white flex items-center justify-between shadow-md">
            <div className="flex items-center gap-3">
              <div className="w-9 h-9 rounded-xl bg-amber-500/20 text-amber-400 flex items-center justify-center font-bold">
                <Lock className="w-5 h-5" />
              </div>
              <div>
                <p className="text-xs font-black">
                  Historical Assessment Record (Read-Only Replacement Access)
                </p>
                <p className="text-3xs text-slate-300">
                  You have replacement specialist historical access for this athlete's programme. Form editing is locked to preserve original clinical attribution.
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
            {(['physio', 'snc', 'biomech', 'psych', 'nutrition'] as DepartmentKind[]).map((k) => {
              const badge = DEPARTMENT_KIND_BADGES[k];
              return (
                <button
                  key={k}
                  type="button"
                  onClick={() => setSelectedClient({ ...selectedClient, kind: k })}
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
            Inspect historical assessments, open cross-department histories, or launch official A4 clinical reports.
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
                          setSelectedClient({
                            athlete: reg,
                            kind: k,
                            departmentId: primaryDept.id,
                            reportId: counts[k][0]?.id || null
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
                  setSelectedClient({
                    athlete: reg,
                    kind: deptFilter === 'all' ? primaryKind : deptFilter,
                    departmentId: primaryDept.id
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

