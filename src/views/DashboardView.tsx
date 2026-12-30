import React, { useState, useEffect, useMemo } from 'react';
import { useAuth } from '../context/AuthContext';
import { 
  Users, 
  Calendar, 
  ReceiptText, 
  Clock, 
  TrendingUp, 
  Activity, 
  CheckCircle2, 
  AlertCircle,
  ArrowUpRight,
  UserPlus,
  FileText,
  Stethoscope,
  Building2,
  GraduationCap,
  Target,
  ShieldCheck,
  CreditCard,
  Heart,
  Video,
  Play,
  RotateCcw,
  Search,
  Check,
  X,
  ChevronDown,
  Package,
  Plus,
  UserCheck,
  FileSpreadsheet
} from 'lucide-react';
import { 
  DEMO_ATHLETES, 
  DEMO_SESSIONS, 
  DEMO_INVOICES, 
  DEMO_DEPARTMENTS, 
  DEMO_LEAVE_REQUESTS,
  DEMO_TRANSFERS,
  DEMO_PATIENT_PACKAGES,
  supabase,
  isSupabaseConfigured
} from '../lib/supabase';
import {
  mergeRegistrationsWithOverrides,
  saveWalkinWorkflowOverride,
  formatCategoryLabel,
  getCategoryBadgeClass,
  formatLegacyPurposeSport,
  formatLegacyDateRegistered,
  formatLegacyDayAndSlot,
  getWalkinRowState,
} from '../lib/walkinWorkflowService';
import {
  RegistrationDetailsModal,
  ExpressBookingModal,
  AssignCounsellorModal,
  BookAgainModal,
  CounsellingNotesModal,
} from '../components/FrontdeskWalkinsModals';
import {
  FrontdeskGroupSessionsPanel,
  loadLocalGroupSessions,
  saveLocalGroupSessions,
} from '../components/FrontdeskGroupSessionsPanel';
import { apiGetTableResult, apiInsertRecord, apiUpdateRecord } from '../lib/db';
import { useSpecialistStaff } from '../lib/useSpecialistStaff';

/** The booking popups show this message and stay open. */
function requireSaved(res: { success: boolean; error?: string }) {
  if (isSupabaseConfigured && !res.success) {
    throw new Error(`The appointment was not saved: ${res.error || 'please try again.'}`);
  }
}

interface DashboardViewProps {
  onNavigate?: (tab: string) => void;
  onSelectTab?: (tab: string) => void;
}

export const DashboardView: React.FC<DashboardViewProps> = ({ onNavigate, onSelectTab }) => {
  const { user, role } = useAuth();
  const navigate = onNavigate || onSelectTab || (() => {});

  const [activeFrontdeskTab, setActiveFrontdeskTab] = useState<'walkins' | 'groups' | 'reschedule'>('walkins');
  const [searchTerm, setSearchTerm] = useState('');
  const [showPackagesPanel, setShowPackagesPanel] = useState(false);
  const [userPackageSearch, setUserPackageSearch] = useState('');
  const [expandedPkgUserId, setExpandedPkgUserId] = useState<number | null>(null);

  // Live data states initialized cleanly without hardcoded mock data
  const [athletesList, setAthletesList] = useState<any[]>([]);
  const [sessionsList, setSessionsList] = useState<any[]>([]);
  const [packagesList, setPackagesList] = useState<any[]>([]);
  const [groupSessionsList, setGroupSessionsList] = useState<any[]>([]);
  const [departmentsList, setDepartmentsList] = useState<any[]>(DEMO_DEPARTMENTS);
  const { staffList: allSpecialists } = useSpecialistStaff();
  // A login without a staff record only has a placeholder id, which must not be saved on a booking
  const staffList = useMemo(() => allSpecialists.filter((s) => s.has_staff_record !== false), [allSpecialists]);
  const [invoicesList, setInvoicesList] = useState<any[]>([]);
  const [rescheduleQueue, setRescheduleQueue] = useState<any[]>([]);

  // Modals state (Legacy admin_dashboard.php walk-ins workflow)
  const [detailsModalAthlete, setDetailsModalAthlete] = useState<any | null>(null);
  const [expressModalAthlete, setExpressModalAthlete] = useState<any | null>(null);
  const [counsellorModalAthlete, setCounsellorModalAthlete] = useState<any | null>(null);
  const [bookAgainModalAthlete, setBookAgainModalAthlete] = useState<any | null>(null);
  const [notesModalAthlete, setNotesModalAthlete] = useState<any | null>(null);
  const [nowTickMs, setNowTickMs] = useState<number>(() => Date.now());

  const [renewPackageItem, setRenewPackageItem] = useState<any | null>(null);
  const [isRenewingPackage, setIsRenewingPackage] = useState(false);

  // Refresh walk-in urgency wait minutes every 30s (matches legacy admin_dashboard.php)
  useEffect(() => {
    const timer = setInterval(() => setNowTickMs(Date.now()), 30000);
    return () => clearInterval(timer);
  }, []);

  // Synchronize real registrations, sessions, packages, etc. from Supabase (authoritative DB state)
  useEffect(() => {
    let isMounted = true;
    const fetchRealData = async () => {
      try {
        const [regRes, sessRes, ppRes, gsRes, deptRes, invRes] = await Promise.all([
          apiGetTableResult<any>('registrations', { orderBy: 'created_at', ascending: false }),
          apiGetTableResult<any>('session_allocations', { orderBy: 'id', ascending: false }),
          apiGetTableResult<any>('patient_packages', { orderBy: 'id', ascending: false }),
          apiGetTableResult<any>('group_sessions', { orderBy: 'created_at', ascending: false }),
          apiGetTableResult<any>('departments', { orderBy: 'id', ascending: true }),
          apiGetTableResult<any>('invoices', { orderBy: 'created_at', ascending: false }),
        ]);
        if (!isMounted) return;

        if (regRes.success) {
          const mapped = regRes.data.map((r: any) => ({
            id: r.id,
            athlete_uid: r.athlete_uid || r.uhid || `ATH-${r.id}`,
            full_name: r.full_name,
            email: r.email || '',
            dob: r.dob || '',
            gender: r.gender || '',
            blood_group: r.blood_group || '',
            category: r.category || 'Athlete',
            sport_type: r.sport_type || r.primary_sport || '',
            visit_purpose: r.visit_purpose || '',
            phone: r.phone || '',
            created_at: r.created_at,
            reg_date: r.reg_date || r.created_at,
            preferred_date: r.preferred_date || null,
            preferred_time_slot: r.preferred_time_slot || '',
            allotted_department_id: r.allotted_department_id,
            allotted_staff_id: r.allotted_staff_id,
            specialist_name: r.specialist_name || '',
            appointment_status: r.appointment_status || 'Pending',
            appointment_date: r.appointment_date,
            appointment_time: r.appointment_time,
            referred_to_department: r.referred_to_department || '',
            referred_to_department_id: r.referred_to_department_id,
            counsellor_staff_id: r.counsellor_staff_id,
            counselling_completed: r.counselling_completed,
            counselling_notes: r.counselling_notes,
            counselling_notes_summary: r.counselling_notes_summary || '',
            counselling_notes_history: Array.isArray(r.counselling_notes_history) ? r.counselling_notes_history : [],
            counselling_scheduled_date: r.counselling_scheduled_date,
            counselling_scheduled_time: r.counselling_scheduled_time,
            vip_flag: Boolean(r.vip_flag),
            billing_category: r.billing_category || 'Regular',
            amount_paid: r.amount_paid ?? null,
          }));
          setAthletesList(mergeRegistrationsWithOverrides(mapped));
        } else {
          setAthletesList(mergeRegistrationsWithOverrides([]));
        }

        if (sessRes.success) setSessionsList(sessRes.data);
        if (ppRes.success) setPackagesList(ppRes.data);
        if (gsRes.success) {
          setGroupSessionsList(gsRes.data);
          saveLocalGroupSessions(gsRes.data);
        } else {
          setGroupSessionsList(loadLocalGroupSessions());
        }
        if (deptRes.success && deptRes.data.length > 0) setDepartmentsList(deptRes.data);
        if (invRes.success) setInvoicesList(invRes.data);
      } catch (e) {
        console.warn('Dashboard real data load notice:', e);
        if (isMounted) {
          setAthletesList(mergeRegistrationsWithOverrides([]));
        }
      }
    };
    void fetchRealData();
    return () => { isMounted = false; };
  }, []);

  const athleteCount = athletesList.filter(a => a.category === 'Athlete' || (!a.category && (a as any).role !== 'Intern')).length;
  const internCount = athletesList.filter(a => a.category === 'Intern' || (a as any).role === 'Intern').length;
  const visitorCount = athletesList.filter(a => a.category === 'Visitor').length;
  const packageCount = packagesList.length;

  const todayStr = new Date().toISOString().slice(0, 10);
  const todaySessions = sessionsList.filter(s => s.scheduled_date === todayStr).length;
  const activeSessions = sessionsList.filter(s => s.status === 'in_progress').length;
  const totalRevenue = invoicesList.reduce((acc, curr) => acc + (curr.final_amount || curr.amount || 0), 0);

  // Clusters for interns matching legacy admin_dashboard.php lines 1850-1920
  const internClusters = [
    { cluster: 1, count: Math.min(internCount, 50), capacity: 50 },
    { cluster: 2, count: Math.max(0, Math.min(internCount - 50, 50)), capacity: 50 },
    { cluster: 3, count: Math.max(0, internCount - 100), capacity: 50 },
  ];

  // Helper to resolve department name
  const getDepartmentName = (deptId: number | null | undefined) => {
    if (!deptId) return null;
    const found = departmentsList.find(d => d.id === deptId);
    return found ? found.name : `Dept #${deptId}`;
  };

  // Helper to resolve counsellor / specialist name
  const getCounsellorName = (staffId: number | null | undefined) => {
    if (!staffId) return null;
    const found = staffList.find(s => Number(s.id) === Number(staffId) || Number(s.staff_id) === Number(staffId));
    return found ? found.full_name : `Specialist #${staffId}`;
  };

  // Walk-ins dataset (excludes interns matching legacy admin_dashboard.php line 643)
  const walkinRegistrations = athletesList.filter(
    (a) => (a.category || '').toLowerCase().trim() !== 'intern'
  );
  const urgentWalkinCount = walkinRegistrations.filter(
    (a) => getWalkinRowState(a, nowTickMs).isUrgent
  ).length;

  const filteredWalkins = walkinRegistrations.filter((a) => {
    const q = searchTerm.trim().toLowerCase();
    if (!q) return true;
    return (
      (a.full_name || '').toLowerCase().includes(q) ||
      (a.phone || '').toLowerCase().includes(q) ||
      (a.category || '').toLowerCase().includes(q) ||
      (a.sport_type || '').toLowerCase().includes(q) ||
      (a.visit_purpose || '').toLowerCase().includes(q) ||
      (a.athlete_uid || '').toLowerCase().includes(q)
    );
  });

  // Action: Express Booking / Same-Day Walk-In Assignment
  const handleConfirmExpressBooking = async ({
    departmentId,
    staffId,
    date,
    time,
    appointmentType = 'In-Person',
    meetingPlatform,
    meetingLink,
  }: {
    departmentId: number;
    staffId: number | null;
    date: string;
    time: string;
    appointmentType?: 'In-Person' | 'Online';
    meetingPlatform?: string;
    meetingLink?: string;
  }) => {
    if (!expressModalAthlete) return;
    const deptName = getDepartmentName(departmentId) || '';
    const specName = staffId ? (getCounsellorName(staffId) || '') : '';
    const resolvedLink =
      appointmentType === 'Online'
        ? (meetingLink?.trim() || 'https://meet.google.com/sixs-telehealth')
        : undefined;
    const updatePayload: any = {
      allotted_department_id: departmentId,
      allotted_staff_id: staffId,
      specialist_name: specName,
      referred_to_department: deptName,
      appointment_status: 'Allotted',
      appointment_date: date,
      appointment_time: time,
      appointment_type: appointmentType,
      meeting_platform: appointmentType === 'Online' ? (meetingPlatform || 'Google Meet') : undefined,
      meeting_link: resolvedLink,
    };

    if (Number(expressModalAthlete.id) > 0) {
      requireSaved(
        await apiInsertRecord('session_allocations', {
          registration_id: expressModalAthlete.id,
          staff_id: staffId,
          department_id: departmentId,
          scheduled_date: date,
          scheduled_time: time,
          session_type: 'Consultation',
          appointment_type: appointmentType,
          meeting_platform: appointmentType === 'Online' ? (meetingPlatform || 'Google Meet') : 'Google Meet',
          meeting_link: resolvedLink || null,
          status: 'scheduled',
        })
      );
      await apiUpdateRecord('registrations', expressModalAthlete.id, {
        allotted_department_id: departmentId,
        allotted_staff_id: staffId,
        specialist_name: specName,
        referred_to_department: deptName,
        appointment_status: 'Allotted',
        appointment_date: date,
        appointment_time: time,
      });
    }

    saveWalkinWorkflowOverride(expressModalAthlete.id, updatePayload);
    setAthletesList(prev => prev.map(a => a.id === expressModalAthlete.id ? { ...a, ...updatePayload } : a));
    setSessionsList(prev => [
      {
        id: Date.now(),
        registration_id: expressModalAthlete.id,
        athlete_name: expressModalAthlete.full_name,
        athlete_uid: expressModalAthlete.athlete_uid,
        department_name: deptName,
        specialist_name: specName || 'Specialist',
        scheduled_date: date,
        scheduled_time: time,
        appointment_type: appointmentType,
        meeting_platform: appointmentType === 'Online' ? (meetingPlatform || 'Google Meet') : undefined,
        meeting_link: resolvedLink,
        status: 'scheduled',
      },
      ...prev,
    ]);
    setExpressModalAthlete(null);
  };

  // Action: Assign Counsellor (Legacy assign_counsellor.php)
  const handleConfirmCounsellor = async ({
    staffId,
    date,
    time,
  }: {
    staffId: number;
    date: string;
    time: string;
  }) => {
    if (!counsellorModalAthlete) return;
    const updatePayload = {
      counsellor_staff_id: staffId,
      counselling_completed: false,
      counselling_scheduled_date: date,
      counselling_scheduled_time: time,
    };

    if (Number(counsellorModalAthlete.id) > 0) {
      requireSaved(
        await apiInsertRecord('session_allocations', {
          registration_id: counsellorModalAthlete.id,
          staff_id: staffId,
          session_type: 'counselling',
          scheduled_date: date,
          scheduled_time: time,
          status: 'scheduled',
        })
      );
      await apiUpdateRecord('registrations', counsellorModalAthlete.id, {
        counsellor_staff_id: staffId,
        counselling_completed: false,
        counselling_scheduled_date: date,
        counselling_scheduled_time: time,
      });
    }

    saveWalkinWorkflowOverride(counsellorModalAthlete.id, updatePayload);
    setAthletesList(prev => prev.map(a => a.id === counsellorModalAthlete.id ? { ...a, ...updatePayload } : a));
    setCounsellorModalAthlete(null);
  };

  // Action: Book Again
  const handleConfirmBookAgain = async ({
    appointmentType,
    meetingPlatform,
    meetingLink,
    departmentId,
    staffId,
    date,
    time,
  }: {
    appointmentType: 'In-Person' | 'Online';
    meetingPlatform?: string;
    meetingLink?: string;
    departmentId: number;
    staffId: number | null;
    date: string;
    time: string;
  }) => {
    if (!bookAgainModalAthlete) return;
    const deptName = getDepartmentName(departmentId) || '';
    const specName = staffId ? (getCounsellorName(staffId) || '') : '';
    const resolvedLink =
      appointmentType === 'Online'
        ? (meetingLink?.trim() || 'https://meet.google.com/sixs-telehealth')
        : undefined;
    const updatePayload = {
      allotted_department_id: departmentId,
      allotted_staff_id: staffId,
      specialist_name: specName,
      appointment_status: 'Allotted',
      appointment_date: date,
      appointment_time: time,
      appointment_type: appointmentType,
      meeting_platform: appointmentType === 'Online' ? (meetingPlatform || 'Google Meet') : undefined,
      meeting_link: resolvedLink,
    };

    if (Number(bookAgainModalAthlete.id) > 0) {
      requireSaved(
        await apiInsertRecord('session_allocations', {
          registration_id: bookAgainModalAthlete.id,
          staff_id: staffId,
          department_id: departmentId,
          scheduled_date: date,
          scheduled_time: time,
          session_type: 'Follow-up Consultation',
          appointment_type: appointmentType,
          meeting_platform: appointmentType === 'Online' ? (meetingPlatform || 'Google Meet') : 'Google Meet',
          meeting_link: resolvedLink || null,
          status: 'scheduled',
        })
      );
      await apiUpdateRecord('registrations', bookAgainModalAthlete.id, {
        allotted_department_id: departmentId,
        allotted_staff_id: staffId,
        specialist_name: specName,
        appointment_status: 'Allotted',
        appointment_date: date,
        appointment_time: time,
      });
    }

    saveWalkinWorkflowOverride(bookAgainModalAthlete.id, updatePayload);
    setAthletesList(prev => prev.map(a => a.id === bookAgainModalAthlete.id ? { ...a, ...updatePayload } : a));
    setSessionsList(prev => [
      {
        id: Date.now(),
        registration_id: bookAgainModalAthlete.id,
        athlete_name: bookAgainModalAthlete.full_name,
        athlete_uid: bookAgainModalAthlete.athlete_uid,
        department_name: deptName,
        specialist_name: specName || 'Specialist',
        scheduled_date: date,
        scheduled_time: time,
        appointment_type: appointmentType,
        meeting_platform: appointmentType === 'Online' ? (meetingPlatform || 'Google Meet') : undefined,
        meeting_link: resolvedLink,
        status: 'scheduled',
      },
      ...prev,
    ]);
    setBookAgainModalAthlete(null);
  };

  // Action: Counselling Notes View / Save (Legacy get_registration_notes.php & counselling_notes_view.php)
  const handleSaveNotes = async ({
    noteText,
    referToDept,
    counsellingCompleted,
  }: {
    noteText: string;
    referToDept: string;
    counsellingCompleted: boolean;
  }) => {
    if (!notesModalAthlete) return;
    const existingHistory = Array.isArray(notesModalAthlete.counselling_notes_history)
      ? notesModalAthlete.counselling_notes_history
      : [];
    const newEntry = noteText.trim()
      ? {
          id: String(Date.now()),
          note_date: new Date().toLocaleDateString('en-IN', { year: 'numeric', month: 'short', day: 'numeric' }),
          specialist_name: user?.full_name || 'Counsellor',
          refer_to_department: referToDept || undefined,
          note_text: noteText.trim(),
        }
      : null;
    const matchedDept = departmentsList.find((d) => d.name === referToDept);
    const updatePayload = {
      counselling_notes: noteText,
      counselling_completed: counsellingCompleted,
      referred_to_department: referToDept,
      referred_to_department_id: matchedDept ? Number(matchedDept.id) : null,
      counselling_notes_history: newEntry ? [newEntry, ...existingHistory] : existingHistory,
    };

    if (Number(notesModalAthlete.id) > 0) {
      await apiUpdateRecord('registrations', notesModalAthlete.id, {
        counselling_notes: noteText,
        counselling_completed: counsellingCompleted,
        referred_to_department: referToDept,
        referred_to_department_id: matchedDept ? Number(matchedDept.id) : null,
        counselling_notes_history: updatePayload.counselling_notes_history,
      });
      await apiInsertRecord('counselling_notes', {
        registration_id: notesModalAthlete.id,
        note_date: todayStr,
        refer_to_department_id: matchedDept ? Number(matchedDept.id) : null,
        note_text: noteText,
        mark_completed: counsellingCompleted,
      });
    }

    saveWalkinWorkflowOverride(notesModalAthlete.id, updatePayload);
    setAthletesList(prev => prev.map(a => a.id === notesModalAthlete.id ? { ...a, ...updatePayload } : a));
    setNotesModalAthlete(null);
  };

  // Action: Toggle VIP Status from Registration Details Modal
  const handleToggleVipStatus = async (ath: any) => {
    const nextVip = !getWalkinRowState(ath, nowTickMs).isVip;
    const updatePayload = {
      vip_flag: nextVip,
      billing_category: nextVip ? 'VIP' : 'Regular',
    };
    if (Number(ath.id) > 0) {
      await apiUpdateRecord('registrations', ath.id, {
        vip_flag: nextVip,
        billing_category: updatePayload.billing_category,
      });
    }
    saveWalkinWorkflowOverride(ath.id, updatePayload);
    setAthletesList(prev => prev.map(a => a.id === ath.id ? { ...a, ...updatePayload } : a));
    setDetailsModalAthlete((prev: any) => (prev && prev.id === ath.id ? { ...prev, ...updatePayload } : prev));
  };

  // Action: Assign Package from Registration Details Modal
  const handleAssignPackageFromDetails = async (ath: any, pkgPayload: any) => {
    const dbRes = pkgPayload.package_id
      ? await apiInsertRecord<any>('patient_packages', {
          registration_id: ath.id,
          athlete_id: ath.id,
          athlete_name: ath.full_name,
          package_id: pkgPayload.package_id,
          package_name: pkgPayload.package_name,
          assigned_specialist_id: pkgPayload.assigned_specialist_id,
          total_sessions: pkgPayload.total_sessions,
          sessions_completed: 0,
          status: 'Active',
          start_date: pkgPayload.start_date,
        })
      : { success: false, data: null };
    setPackagesList(prev => [
      {
        id: dbRes.data?.id ?? Date.now(),
        athlete_id: ath.id,
        athlete_name: ath.full_name,
        package_name: pkgPayload.package_name,
        total_sessions: pkgPayload.total_sessions,
        sessions_completed: 0,
        status: 'active',
      },
      ...prev,
    ]);
  };

  // Action: Renew Care Package (Legacy ajax_renew_package.php)
  const handleConfirmRenewPackage = async () => {
    if (!renewPackageItem) return;
    setIsRenewingPackage(true);
    try {
      if (isSupabaseConfigured) {
        await supabase.from('patient_packages').insert({
          athlete_id: renewPackageItem.athlete_id || renewPackageItem.id,
          athlete_name: renewPackageItem.athlete_name,
          package_name: renewPackageItem.package_name,
          total_sessions: renewPackageItem.total_sessions || 10,
          sessions_completed: 0,
          status: 'active'
        });
      }
      setPackagesList(prev => prev.map(p => p.id === renewPackageItem.id ? { ...p, sessions_completed: 0, status: 'active' } : p));
      setRenewPackageItem(null);
    } catch (err) {
      console.error('Renew package error:', err);
    } finally {
      setIsRenewingPackage(false);
    }
  };

  const handleApproveReschedule = (id: number) => {
    setRescheduleQueue(rescheduleQueue.map(item => item.id === id ? { ...item, status: 'Approved' } : item));
  };

  const handleRejectReschedule = (id: number) => {
    setRescheduleQueue(rescheduleQueue.map(item => item.id === id ? { ...item, status: 'Rejected' } : item));
  };

  return (
    <div className="space-y-6">
      {/* 4 Legacy KPI Stats Cards */}
      <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
        <div className="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 p-6 rounded-2xl flex items-center justify-between">
          <div>
            <p className="text-slate-500 text-sm font-semibold uppercase tracking-wider">Total Athletes</p>
            <p className="text-3xl font-extrabold text-[#0a192f] mt-1">{athleteCount}</p>
          </div>
          <div className="w-12 h-12 rounded-full bg-blue-500/20 flex items-center justify-center text-blue-500 text-2xl select-none">
            🏃
          </div>
        </div>

        <div className="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 p-6 rounded-2xl flex items-center justify-between">
          <div>
            <p className="text-slate-500 text-sm font-semibold uppercase tracking-wider">Total Interns</p>
            <p className="text-3xl font-extrabold text-[#0a192f] mt-1">{internCount}</p>
          </div>
          <div className="w-12 h-12 rounded-full bg-yellow-500/20 flex items-center justify-center text-yellow-500 text-2xl select-none">
            🎓
          </div>
        </div>

        <div className="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 p-6 rounded-2xl flex items-center justify-between">
          <div>
            <p className="text-slate-500 text-sm font-semibold uppercase tracking-wider">Total Visitors</p>
            <p className="text-3xl font-extrabold text-[#0a192f] mt-1">{visitorCount}</p>
          </div>
          <div className="w-12 h-12 rounded-full bg-green-500/20 flex items-center justify-center text-green-500 text-2xl select-none">
            👁️
          </div>
        </div>

        <div
          id="kpi-packages-card"
          onClick={() => setShowPackagesPanel(!showPackagesPanel)}
          className="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 p-6 rounded-2xl flex items-center justify-between cursor-pointer hover:shadow-md transition group"
          title="Click to toggle user packages breakdown"
        >
          <div>
            <p className="text-slate-500 text-sm font-semibold uppercase tracking-wider group-hover:text-purple-600 transition">
              Packages
            </p>
            <p className="text-3xl font-extrabold text-[#0a192f] mt-1">{packageCount}</p>
          </div>
          <div className="w-12 h-12 rounded-full bg-purple-500/20 flex items-center justify-center text-purple-500 text-2xl select-none group-hover:scale-110 transition">
            📦
          </div>
        </div>
      </div>

      {/* Packages List Panel (admin_dashboard.php lines 1526-1780) */}
      {showPackagesPanel && (
        <div className="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 p-6 rounded-2xl fade-in space-y-4">
          <div className="flex flex-col sm:flex-row sm:items-center justify-between border-b border-slate-200/60 pb-4 gap-3">
            <div className="flex items-center gap-3">
              <div className="w-8 h-8 bg-purple-50 text-purple-600 rounded-lg flex items-center justify-center text-sm shadow-xs border border-purple-100">
                📦
              </div>
              <div>
                <h2 className="text-sm font-black uppercase tracking-widest text-[#0a192f]">User Packages</h2>
                <p className="text-[11px] text-slate-500 font-medium">Click a user's name to view package history</p>
              </div>
            </div>

            <div className="flex items-center gap-3">
              <div className="relative">
                <Search className="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-2.5" />
                <input
                  type="text"
                  placeholder="Search user name..."
                  value={userPackageSearch}
                  onChange={(e) => setUserPackageSearch(e.target.value)}
                  className="w-48 sm:w-64 pl-8 pr-3 py-1.5 text-xs bg-white/80 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-purple-500/20 focus:border-purple-500 transition"
                />
              </div>
              <button
                onClick={() => setShowPackagesPanel(false)}
                className="text-slate-400 hover:text-slate-600 p-1.5 rounded-lg hover:bg-slate-100 transition"
              >
                ✕
              </button>
            </div>
          </div>

          <div className="overflow-x-auto max-h-[480px] overflow-y-auto rounded-xl border border-slate-200/70 shadow-inner bg-white/30 custom-scrollbar">
            <table className="w-full text-left border-collapse text-sm">
              <thead className="sticky top-0 bg-slate-50/95 backdrop-blur-md z-10 shadow-2xs border-b border-slate-200">
                <tr className="text-slate-500 text-xs uppercase tracking-wider">
                  <th className="p-4 font-bold">Name</th>
                  <th className="p-4 font-bold">Package</th>
                  <th className="p-4 font-bold text-center">Total</th>
                  <th className="p-4 font-bold text-center">Completed</th>
                  <th className="p-4 font-bold text-center">Remaining</th>
                  <th className="p-4 font-bold text-right">Action</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {packagesList.length === 0 ? (
                  <tr>
                    <td colSpan={6} className="p-8 text-center text-slate-400 text-xs">
                      No patient packages active yet. Assign packages from the Billing module.
                    </td>
                  </tr>
                ) : (
                  packagesList.filter(p => (p.athlete_name || '').toLowerCase().includes(userPackageSearch.toLowerCase())).map((pkg) => {
                    const remaining = (pkg.total_sessions || 10) - (pkg.sessions_completed || 0);
                    const isDone = remaining <= 0;
                    const isExpanded = expandedPkgUserId === pkg.id;
                    return (
                      <React.Fragment key={pkg.id}>
                        <tr
                          onClick={() => setExpandedPkgUserId(isExpanded ? null : pkg.id)}
                          className="hover:bg-purple-50/40 transition cursor-pointer group"
                        >
                          <td className="p-4 font-bold text-[#0a192f]">
                            <div className="flex items-center gap-2">
                              <span className="group-hover:text-purple-600 transition flex items-center gap-1.5">
                                {pkg.athlete_name}
                                <ChevronDown className={`w-3.5 h-3.5 text-slate-400 group-hover:text-purple-600 transition-transform ${isExpanded ? 'rotate-180' : ''}`} />
                              </span>
                            </div>
                          </td>
                          <td className="p-4 text-slate-600 font-medium">{pkg.package_name}</td>
                          <td className="p-4 text-center font-bold text-slate-500">{pkg.total_sessions || 10}</td>
                          <td className="p-4 text-center font-bold text-blue-600">{pkg.sessions_completed || 0}</td>
                          <td className={`p-4 text-center font-bold ${isDone ? 'text-red-500' : 'text-green-600'}`}>{remaining}</td>
                          <td className="p-4 text-right" onClick={(e) => e.stopPropagation()}>
                            {isDone ? (
                              <button
                                onClick={() => setRenewPackageItem(pkg)}
                                className="bg-blue-600 hover:bg-blue-700 text-white text-xs px-3 py-1.5 rounded-lg font-bold shadow-xs transition"
                              >
                                Renew
                              </button>
                            ) : (
                              <span className="text-[10px] uppercase font-black text-slate-400 tracking-wider">Active</span>
                            )}
                          </td>
                        </tr>
                        {isExpanded && (
                          <tr className="bg-slate-50/90 border-b border-slate-200/80">
                            <td colSpan={6} className="p-4 pl-8">
                              <div className="bg-white p-4 rounded-xl border border-slate-200/80 shadow-xs space-y-2">
                                <p className="text-xs font-bold uppercase tracking-wider text-slate-500">📜 Package Allocation Record</p>
                                <p className="text-xs text-slate-700">Assigned: <b>{(pkg as any).assigned_at || (pkg as any).start_date || 'Active Cycle'}</b> | Status: <b>{pkg.status || 'Active'}</b></p>
                                <div className="w-full bg-slate-100 h-2 rounded-full overflow-hidden">
                                  <div className="bg-purple-600 h-full" style={{ width: `${Math.min(100, ((pkg.sessions_completed || 0) / (pkg.total_sessions || 10)) * 100)}%` }} />
                                </div>
                              </div>
                            </td>
                          </tr>
                        )}
                      </React.Fragment>
                    );
                  })
                )}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {/* Intern Clusters Panel (admin_dashboard.php lines 1850-1920) */}
      <div className="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 p-6 rounded-2xl">
        <div className="flex items-center justify-between border-b border-white/50 pb-4 mb-4">
          <div className="flex items-center gap-3">
            <div className="w-8 h-8 bg-blue-50 text-blue-600 rounded-lg flex items-center justify-center text-sm shadow-xs border border-blue-100">
              🎓
            </div>
            <h2 className="text-sm font-black uppercase tracking-widest text-[#0a192f]">Intern Clusters</h2>
          </div>
        </div>

        <div className="flex flex-wrap gap-4" id="intern-batch-list-container">
          {internClusters.map((batch) => {
            const pct = Math.min(100, (batch.count / batch.capacity) * 100);
            const color = batch.count >= batch.capacity ? 'text-red-500' : (batch.count > 40 ? 'text-amber-500' : 'text-blue-600');
            return (
              <div
                key={batch.cluster}
                className="bg-white/60 border border-white/50 rounded-xl p-4 shadow-2xs min-w-[160px] flex-1 md:flex-none"
              >
                <div className="flex justify-between items-center mb-2">
                  <span className="text-[10px] font-black text-slate-400 uppercase tracking-wider">
                    Cluster {batch.cluster}
                  </span>
                  <span className={`text-[10px] font-bold ${color}`}>
                    {batch.count}/{batch.capacity}
                  </span>
                </div>
                <div className="h-1.5 w-full bg-slate-100 rounded-full overflow-hidden">
                  <div className="h-full bg-blue-500 rounded-full transition-all" style={{ width: `${pct}%` }} />
                </div>
              </div>
            );
          })}
        </div>
      </div>

      {/* Frontdesk Tabs (Matching Legacy PHP admin_dashboard.php lines 1928-1960) */}
      <div>
        <div className="inline-flex bg-white/90 backdrop-blur-2xl border border-white/50 rounded-xl p-1 gap-1 shadow-xs">
          <button
            type="button"
            onClick={() => setActiveFrontdeskTab('walkins')}
            className={`px-4 py-2 rounded-lg text-xs font-bold uppercase tracking-wider transition ${
              activeFrontdeskTab === 'walkins'
                ? 'bg-[#005af5] text-white shadow-sm'
                : 'text-slate-600 hover:text-[#005af5] hover:bg-white/80'
            }`}
          >
            Recent Walk-ins &amp; Registrations
            {urgentWalkinCount > 0 && (
              <span className="ml-2 inline-flex items-center justify-center min-w-[18px] h-[18px] px-1 rounded-full bg-red-600 text-white text-[10px] font-bold">
                {urgentWalkinCount}
              </span>
            )}
          </button>

          <button
            type="button"
            onClick={() => setActiveFrontdeskTab('groups')}
            className={`px-4 py-2 rounded-lg text-xs font-bold uppercase tracking-wider transition ${
              activeFrontdeskTab === 'groups'
                ? 'bg-[#005af5] text-white shadow-sm'
                : 'text-slate-600 hover:text-[#005af5] hover:bg-white/80'
            }`}
          >
            Group Sessions
          </button>

          <button
            type="button"
            onClick={() => setActiveFrontdeskTab('reschedule')}
            className={`px-4 py-2 rounded-lg text-xs font-bold uppercase tracking-wider transition flex items-center gap-1.5 ${
              activeFrontdeskTab === 'reschedule'
                ? 'bg-[#005af5] text-white shadow-sm'
                : 'text-slate-600 hover:text-[#005af5] hover:bg-white/80'
            }`}
          >
            <span>Reschedule</span>
            {rescheduleQueue.filter(r => r.status === 'Pending').length > 0 && (
              <span className="inline-flex items-center justify-center min-w-[18px] h-[18px] px-1 rounded-full bg-red-600 text-white text-[10px] font-bold">
                {rescheduleQueue.filter(r => r.status === 'Pending').length}
              </span>
            )}
          </button>
        </div>
      </div>

      {/* Frontdesk Panel (Matching Legacy PHP admin_dashboard.php lines 1964-2550) */}
      <div className="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
        {activeFrontdeskTab !== 'groups' && (
          <div className="p-6 border-b border-white/50 flex flex-wrap items-center justify-between gap-4">
            <div className="flex items-center gap-4">
              <h2 className="text-lg font-bold text-[#0a192f]">
                {activeFrontdeskTab === 'walkins' && 'Recent Walk-ins & Registrations'}
                {activeFrontdeskTab === 'reschedule' && 'Reschedule Queue'}
              </h2>
              <div className="relative group">
                <Search className="h-4 w-4 text-slate-400 group-focus-within:text-[#005af5] transition-colors absolute left-3 top-2.5" />
                <input
                  type="text"
                  placeholder="Search by name, phone or category..."
                  value={searchTerm}
                  onChange={(e) => setSearchTerm(e.target.value)}
                  className="pl-10 pr-4 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5] outline-none transition-all w-64 md:w-80"
                />
              </div>
            </div>
          </div>
        )}

        {/* Sub-tab 1: Walk-ins (Exact 9 columns & actions matching legacy-php/admin_dashboard.php lines 2006-2356) */}
        {activeFrontdeskTab === 'walkins' && (
          <div className="max-h-[60vh] overflow-y-auto overflow-x-auto">
            <table className="w-full text-left border-collapse">
              <thead className="sticky top-0 z-10 bg-slate-50/95 backdrop-blur-sm">
                <tr className="bg-slate-50/50 text-slate-500 text-[11px] border-b border-slate-200/70 uppercase tracking-wider">
                  <th className="pl-4 pr-2.5 py-3 font-semibold">Name</th>
                  <th className="px-2.5 py-3 font-semibold">Category</th>
                  <th className="px-2.5 py-3 font-semibold">Purpose/Sport</th>
                  <th className="px-2.5 py-3 font-semibold">Contact</th>
                  <th className="px-2.5 py-3 font-semibold">Date Registered</th>
                  <th className="px-2.5 py-3 font-semibold">Day &amp; Slot</th>
                  <th className="px-2.5 py-3 font-semibold">Referred to</th>
                  <th className="px-2.5 py-3 font-semibold">Notes &amp; Remarks</th>
                  <th className="pl-2.5 pr-4 py-3 font-semibold text-right">Action</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100 text-xs">
                {filteredWalkins.length === 0 ? (
                  <tr>
                    <td colSpan={9} className="p-8 text-center text-slate-500 text-xs">
                      No walk-ins or registrations (excluding interns). View{' '}
                      <button
                        type="button"
                        onClick={() => navigate('interns')}
                        className="text-blue-600 font-bold hover:underline"
                      >
                        Interns
                      </button>{' '}
                      for intern listings.
                    </td>
                  </tr>
                ) : (
                  filteredWalkins.map((ath) => {
                    const rowState = getWalkinRowState(ath, nowTickMs);
                    const referredTo = ath.referred_to_department || getDepartmentName(ath.allotted_department_id) || '—';
                    const breakdownTags: string[] = Array.isArray(ath.package_breakdown) ? ath.package_breakdown : [];

                    return (
                      <tr
                        key={ath.id}
                        className={`walkin-reg-row hover:bg-white/80 transition ${
                          rowState.isUrgent ? 'urgent-glow' : ''
                        }`}
                      >
                        {/* 1. Name (+ VIP badge + urgent waiting badge) */}
                        <td className="pl-4 pr-2.5 py-3 font-bold text-[#0a192f] min-w-[105px]">
                          <button
                            type="button"
                            onClick={() => setDetailsModalAthlete(ath)}
                            className="text-left hover:text-blue-600 transition font-bold leading-snug"
                          >
                            {ath.full_name}
                          </button>
                          {rowState.isVip && (
                            <span
                              title="VIP"
                              className="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full bg-amber-100 text-amber-700 border border-amber-300 text-[9px] font-black uppercase tracking-wider align-middle ml-1"
                            >
                              👑 VIP
                            </span>
                          )}
                          {rowState.isUrgent && (
                            <div className="walkin-wait-label mt-1 text-[10px] font-semibold text-red-700 whitespace-nowrap">
                              🕒 Waiting {rowState.waitMins}m
                            </div>
                          )}
                        </td>

                        {/* 2. Category */}
                        <td className="px-2.5 py-3 whitespace-nowrap">
                          <span
                            className={`px-2.5 py-0.5 rounded-full text-[11px] font-medium border ${getCategoryBadgeClass(
                              ath.category
                            )}`}
                          >
                            {formatCategoryLabel(ath.category)}
                          </span>
                        </td>

                        {/* 3. Purpose/Sport */}
                        <td className="px-2.5 py-3 text-slate-600 max-w-[130px] leading-snug">
                          {formatLegacyPurposeSport(ath)}
                        </td>

                        {/* 4. Contact */}
                        <td className="px-2.5 py-3 text-slate-500 text-[11px] whitespace-nowrap">{ath.phone || '—'}</td>

                        {/* 5. Date Registered */}
                        <td className="px-2.5 py-3 text-slate-500 text-[11px] min-w-[90px] leading-snug">
                          {formatLegacyDateRegistered(ath.reg_date || ath.created_at)}
                        </td>

                        {/* 6. Day & Slot */}
                        <td className="px-2.5 py-3 text-slate-600 text-[11px] leading-snug">{formatLegacyDayAndSlot(ath)}</td>

                        {/* 7. Referred to */}
                        <td className="px-2.5 py-3 text-[11px] leading-snug">
                          <span className="text-cyan-600 font-medium">{referredTo}</span>
                        </td>

                        {/* 8. Notes & Remarks */}
                        <td className="px-2.5 py-3">
                          <div className="flex flex-col gap-1 max-w-[92px]">
                            {breakdownTags.length > 0 && (
                              <div className="flex flex-wrap gap-1 mb-0.5">
                                {breakdownTags.map((b, i) => {
                                  const bl = b.toLowerCase();
                                  const color = bl.includes('physio')
                                    ? 'bg-blue-50 text-blue-600 border-blue-200'
                                    : bl.includes('s&c') || bl.includes('conditioning')
                                    ? 'bg-indigo-50 text-indigo-600 border-indigo-200'
                                    : bl.includes('psych')
                                    ? 'bg-purple-50 text-purple-600 border-purple-200'
                                    : 'bg-slate-100 text-slate-600 border-slate-200';
                                  return (
                                    <span
                                      key={i}
                                      className={`inline-block px-1 py-0.5 rounded text-[9px] font-black uppercase tracking-tight border ${color}`}
                                    >
                                      {b}
                                    </span>
                                  );
                                })}
                              </div>
                            )}
                            <button
                              type="button"
                              onClick={() => setNotesModalAthlete(ath)}
                              className={`inline-block text-white px-2.5 py-1.5 rounded border text-[11px] transition shadow-sm w-full text-center font-medium whitespace-nowrap ${
                                rowState.counsellingCompleted
                                  ? 'bg-green-600 hover:bg-green-500 border-green-600'
                                  : 'bg-red-600 hover:bg-red-500 border-red-600'
                              }`}
                            >
                              Notes
                            </button>
                          </div>
                        </td>

                        {/* 9. Action (matches legacy-php lines 2302-2337 state machine, wraps cleanly inside card) */}
                        <td className="pl-2.5 pr-4 py-3 text-right">
                          <div className="flex flex-wrap items-center justify-end gap-1.5">
                            {rowState.hasInitialBooking ? (
                              <button
                                type="button"
                                onClick={() => setBookAgainModalAthlete(ath)}
                                className="inline-block bg-gradient-to-r from-blue-600 to-indigo-600 hover:from-blue-700 hover:to-indigo-700 text-white px-3 py-1.5 rounded-lg text-[11px] font-bold transition shadow-sm whitespace-nowrap"
                              >
                                Book Again
                              </button>
                            ) : rowState.counsellingCompleted ? (
                              !rowState.hasPayment ? (
                                <button
                                  type="button"
                                  onClick={() => navigate('billing')}
                                  className="inline-block bg-green-600 hover:bg-green-500 text-white px-2.5 py-1.5 rounded border border-green-600 text-[11px] transition shadow-sm font-medium whitespace-nowrap"
                                >
                                  Proceed to pay
                                </button>
                              ) : (
                                <span className="inline-block bg-slate-100 text-slate-500 px-2.5 py-1.5 rounded border border-slate-200 text-[11px] shadow-sm font-medium whitespace-nowrap">
                                  Payment completed
                                </span>
                              )
                            ) : rowState.hasCounsellor ? (
                              <span className="inline-block bg-indigo-100 text-indigo-700 px-2.5 py-1.5 rounded border border-indigo-200 text-[11px] font-semibold whitespace-nowrap">
                                With Counsellor
                              </span>
                            ) : (
                              <>
                                <button
                                  type="button"
                                  onClick={() => setCounsellorModalAthlete(ath)}
                                  className="inline-block bg-gradient-to-r from-indigo-600 to-violet-600 hover:from-indigo-700 hover:to-violet-700 text-white px-2.5 py-1.5 rounded-lg text-[11px] font-bold transition shadow-sm whitespace-nowrap"
                                >
                                  Assign for counselling
                                </button>
                                <button
                                  type="button"
                                  onClick={() => setExpressModalAthlete(ath)}
                                  title="Same-day direct assignment"
                                  className="inline-block bg-gradient-to-r from-cyan-500 to-blue-500 hover:from-cyan-600 hover:to-blue-600 text-white px-2.5 py-1.5 rounded-lg text-[11px] font-bold transition shadow-sm whitespace-nowrap"
                                >
                                  Express Booking
                                </button>
                              </>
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
        )}

        {/* Sub-tab 2: Group Session Booking (Matching legacy-php/admin_dashboard.php lines 2362-2550) */}
        {activeFrontdeskTab === 'groups' && (
          <FrontdeskGroupSessionsPanel
            athletesList={athletesList}
            departmentsList={departmentsList}
            staffList={staffList}
            groupSessionsList={groupSessionsList}
            onGroupSessionCreated={(created, memberAllocations) => {
              setGroupSessionsList((prev) => [created, ...prev]);
              if (memberAllocations.length > 0) {
                setSessionsList((prev) => [...memberAllocations, ...prev]);
              }
            }}
          />
        )}

        {/* Sub-tab 3: Reschedule Queue */}
        {activeFrontdeskTab === 'reschedule' && (
          <div className="p-5 space-y-4">
            <h3 className="text-sm font-bold text-slate-800">Pending Reschedule Requests Queue</h3>
            <div className="overflow-x-auto">
              <table className="w-full text-left text-xs border-collapse">
                <thead>
                  <tr className="bg-slate-50 text-slate-500 font-bold border-b border-slate-200">
                    <th className="py-3 px-4">Athlete</th>
                    <th className="py-3 px-4">Department & Specialist</th>
                    <th className="py-3 px-4">Original Slot</th>
                    <th className="py-3 px-4">Requested Shift Slot</th>
                    <th className="py-3 px-4">Athlete Reason</th>
                    <th className="py-3 px-4">Status</th>
                    <th className="py-3 px-4">Front Desk Decision</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {rescheduleQueue.length === 0 ? (
                    <tr>
                      <td colSpan={7} className="py-8 text-center text-slate-400">
                        No pending reschedule requests.
                      </td>
                    </tr>
                  ) : (
                    rescheduleQueue.map((item) => (
                      <tr key={item.id} className="hover:bg-slate-50/60 transition">
                        <td className="py-3 px-4 font-bold text-slate-800">
                          {item.athlete_name}
                          <p className="text-3xs text-slate-400 font-normal">{item.sport}</p>
                        </td>
                        <td className="py-3 px-4 text-slate-700">
                          {item.department}
                          <p className="text-3xs text-slate-400 font-normal">{item.specialist}</p>
                        </td>
                        <td className="py-3 px-4 font-mono text-slate-500 line-through">{item.original_slot}</td>
                        <td className="py-3 px-4 font-mono font-bold text-blue-700">{item.requested_slot}</td>
                        <td className="py-3 px-4 text-slate-600 italic">"{item.reason}"</td>
                        <td className="py-3 px-4">
                          <span className={`px-2 py-0.5 rounded-full text-3xs font-black uppercase ${
                            item.status === 'Approved' ? 'bg-emerald-100 text-emerald-800' :
                            item.status === 'Rejected' ? 'bg-red-100 text-red-800' : 'bg-amber-100 text-amber-800'
                          }`}>
                            {item.status}
                          </span>
                        </td>
                        <td className="py-3 px-4">
                          {item.status === 'Pending' ? (
                            <div className="flex items-center gap-1.5">
                              <button
                                onClick={() => handleApproveReschedule(item.id)}
                                className="px-2.5 py-1 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-3xs font-bold flex items-center gap-1 transition"
                              >
                                <Check className="w-3 h-3" /> Approve
                              </button>
                              <button
                                onClick={() => handleRejectReschedule(item.id)}
                                className="px-2.5 py-1 border border-red-200 text-red-600 hover:bg-red-50 rounded-lg text-3xs font-bold flex items-center gap-1 transition"
                              >
                                <X className="w-3 h-3" /> Reject
                              </button>
                            </div>
                          ) : (
                            <span className="text-3xs text-slate-400 font-bold">Processed</span>
                          )}
                        </td>
                      </tr>
                    ))
                  )}
                </tbody>
              </table>
            </div>
          </div>
        )}
      </div>

      {/* --------------------------------------------------------------------- */}
      {/* LEGACY WALK-INS MODALS (admin_dashboard.php)                          */}
      {/* --------------------------------------------------------------------- */}
      {detailsModalAthlete && (
        <RegistrationDetailsModal
          athlete={detailsModalAthlete}
          departmentsList={departmentsList}
          staffList={staffList}
          isVip={getWalkinRowState(detailsModalAthlete, nowTickMs).isVip}
          onToggleVip={handleToggleVipStatus}
          onAssignPackage={handleAssignPackageFromDetails}
          onClose={() => setDetailsModalAthlete(null)}
        />
      )}

      {expressModalAthlete && (
        <ExpressBookingModal
          athlete={expressModalAthlete}
          departmentsList={departmentsList}
          staffList={staffList}
          onConfirm={handleConfirmExpressBooking}
          onClose={() => setExpressModalAthlete(null)}
        />
      )}

      {counsellorModalAthlete && (
        <AssignCounsellorModal
          athlete={counsellorModalAthlete}
          staffList={staffList}
          onConfirm={handleConfirmCounsellor}
          onClose={() => setCounsellorModalAthlete(null)}
        />
      )}

      {bookAgainModalAthlete && (
        <BookAgainModal
          athlete={bookAgainModalAthlete}
          departmentsList={departmentsList}
          staffList={staffList}
          onConfirm={handleConfirmBookAgain}
          onClose={() => setBookAgainModalAthlete(null)}
        />
      )}

      {notesModalAthlete && (
        <CounsellingNotesModal
          athlete={notesModalAthlete}
          departmentsList={departmentsList}
          isVip={getWalkinRowState(notesModalAthlete, nowTickMs).isVip}
          onSave={handleSaveNotes}
          onClose={() => setNotesModalAthlete(null)}
        />
      )}

      {/* Urgent Row Glow CSS matching legacy-php/admin_dashboard.php lines 1220-1241 */}
      <style>{`
        @keyframes urgentRowPulseBackground {
          0%, 100% { background-color: rgba(254, 226, 226, 0.55); }
          50% { background-color: rgba(254, 202, 202, 0.85); }
        }
        @keyframes urgentGlowShadow {
          0%, 100% { box-shadow: inset 4px 0 0 #ef4444; }
          50% { box-shadow: inset 6px 0 0 #dc2626, 0 0 12px rgba(239, 68, 68, 0.2); }
        }
        tr.walkin-reg-row.urgent-glow {
          animation: urgentRowPulseBackground 2.0s ease-in-out infinite, urgentGlowShadow 2.0s ease-in-out infinite;
          border-left: 4px solid #ef4444 !important;
          position: relative;
          z-index: 1;
        }
        tr.urgent-glow td {
          background-color: transparent !important;
        }
      `}</style>

      {/* --------------------------------------------------------------------- */}
      {/* MODAL 4: RENEW CARE PACKAGE (ajax_renew_package.php)                  */}
      {/* --------------------------------------------------------------------- */}
      {renewPackageItem && (
        <div className="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl space-y-5 animate-in fade-in duration-200">
            <div className="flex items-center justify-between border-b border-slate-100 pb-3">
              <div className="flex items-center gap-2.5">
                <div className="p-2 bg-blue-50 text-blue-600 rounded-xl">
                  <Package className="w-5 h-5" />
                </div>
                <div>
                  <h3 className="font-extrabold text-slate-900 text-sm">Renew Care Package</h3>
                  <p className="text-3xs text-slate-500">Legacy ajax_renew_package.php</p>
                </div>
              </div>
              <button 
                onClick={() => setRenewPackageItem(null)}
                className="text-slate-400 hover:text-slate-600 p-1.5 rounded-lg hover:bg-slate-100"
              >
                <X className="w-4 h-4" />
              </button>
            </div>

            <div className="bg-slate-50 p-3.5 rounded-2xl border border-slate-200/80 space-y-1">
              <p className="text-xs font-bold text-slate-800">{renewPackageItem.athlete_name}</p>
              <p className="text-3xs text-slate-500">Current: {renewPackageItem.package_name}</p>
            </div>

            <p className="text-xs text-slate-600">
              Renewing will reset the package allocation cycle with fresh session credits ready for consultation booking.
            </p>

            <div className="flex items-center justify-end gap-2.5 pt-3 border-t border-slate-100">
              <button
                type="button"
                onClick={() => setRenewPackageItem(null)}
                className="px-4 py-2 border border-slate-200 text-slate-600 rounded-xl font-bold text-xs hover:bg-slate-50 transition"
              >
                Cancel
              </button>
              <button
                type="button"
                disabled={isRenewingPackage}
                onClick={handleConfirmRenewPackage}
                className="px-4 py-2 bg-blue-600 text-white rounded-xl font-bold text-xs hover:bg-blue-700 shadow-md transition disabled:opacity-50"
              >
                {isRenewingPackage ? 'Renewing...' : 'Confirm Renewal'}
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
};
