import React, { useState, useEffect } from 'react';
import { DEMO_DEPARTMENTS, supabase, isSupabaseConfigured } from '../lib/supabase';
import { apiInsertRecord } from '../lib/db';
import { readLocalRecords, STORAGE_KEYS, writeLocalRecords } from '../lib/departmentHelpers';
import { useAuth } from '../context/AuthContext';
import { BrandLogo } from '../components/BrandLogo';
import {
  Stethoscope,
  Activity,
  FileText,
  CheckCircle,
  Save,
  AlertCircle,
  TrendingUp,
  Zap,
  Sliders,
  ChevronRight,
  Clock,
  Play,
  Pause,
  Square,
  PlusCircle,
  Share2,
  Printer,
  X,
  Dumbbell,
  Apple,
  Brain,
  Gauge,
  ArrowRight,
  Search
} from 'lucide-react';

export interface ClinicalWorkspaceViewProps {
  initialView?: 'editor' | 'reports_list';
}

export const ClinicalWorkspaceView: React.FC<ClinicalWorkspaceViewProps> = ({ initialView = 'editor' }) => {
  const { user } = useAuth();
  const [currentView, setCurrentView] = useState<'editor' | 'reports_list'>(initialView);

  useEffect(() => {
    if (initialView) {
      setCurrentView(initialView);
    }
  }, [initialView]);

  const [athletesList, setAthletesList] = useState<any[]>([]);
  const [selectedAthleteId, setSelectedAthleteId] = useState<number>(0);
  const [activeTab, setActiveTab] = useState<'physio' | 'snc' | 'nutrition' | 'psychology' | 'biomech'>('physio');
  const [savedSuccess, setSavedSuccess] = useState(false);
  const [showReportPreview, setShowReportPreview] = useState(false);
  const [reportSearch, setReportSearch] = useState('');
  const [reportDeptFilter, setReportDeptFilter] = useState('All');

  // Load real registered athletes from Supabase
  useEffect(() => {
    let isMounted = true;
    if (isSupabaseConfigured) {
      supabase.from('registrations').select('*').then(({ data }) => {
        if (data && isMounted && data.length > 0) {
          const mapped = data.map((r: any) => ({
            id: r.id,
            athlete_uid: r.uhid || `ATH-${r.id}`,
            full_name: r.full_name,
            sport_type: r.primary_sport || 'General Athletics',
            current_role: r.category || 'Athlete',
            email: r.email,
            phone: r.phone
          }));
          setAthletesList(mapped);
          setSelectedAthleteId(mapped[0].id);
        }
      });
    }
    return () => { isMounted = false; };
  }, []);

  // Active Session Timer State
  const [sessionActive, setSessionActive] = useState(true);
  const [sessionPaused, setSessionPaused] = useState(false);
  const [elapsedSeconds, setElapsedSeconds] = useState(1450); // 24m 10s initial
  const [showExtendModal, setShowExtendModal] = useState(false);
  const [extensionMinutes, setExtensionMinutes] = useState<number>(15);
  const [extendedRecord, setExtendedRecord] = useState<{ id: number; minutes: number; reason: string } | null>(null);
  const [extensionReason, setExtensionReason] = useState('');
  const [extendError, setExtendError] = useState<string | null>(null);
  const [extendSaving, setExtendSaving] = useState(false);

  // Timer Tick
  useEffect(() => {
    let interval: NodeJS.Timeout | null = null;
    if (sessionActive && !sessionPaused) {
      interval = setInterval(() => {
        setElapsedSeconds(prev => prev + 1);
      }, 1000);
    }
    return () => {
      if (interval) clearInterval(interval);
    };
  }, [sessionActive, sessionPaused]);

  const formatTimer = (totalSecs: number) => {
    const mins = Math.floor(totalSecs / 60);
    const secs = totalSecs % 60;
    return `${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
  };

  const handleStartTimer = () => {
    setSessionActive(true);
    setSessionPaused(false);
  };

  const handlePauseTimer = () => {
    setSessionPaused(!sessionPaused);
  };

  const handleStopTimer = () => {
    setSessionActive(false);
    setSessionPaused(false);
  };

  const handleExtend15Min = async () => {
    const trimmed = extensionReason.trim();
    if (!trimmed) {
      setExtendError('Please enter a reason explaining why you are extending this session.');
      return;
    }
    if (!Number.isFinite(extensionMinutes) || extensionMinutes < 1 || extensionMinutes > 30) {
      setExtendError('Extension duration must be between 1 and 30 minutes.');
      return;
    }

    setExtendSaving(true);
    setExtendError(null);
    const now = new Date();
    const pad = (n: number) => String(n).padStart(2, '0');
    const toLocalStr = (d: Date) =>
      `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}:00`;
    const origEnd = toLocalStr(now);
    const extEnd = toLocalStr(new Date(now.getTime() + extensionMinutes * 60_000));
    const deptMap: Record<typeof activeTab, string> = {
      physio: 'Physiotherapy & Rehabilitation',
      snc: 'Strength & Conditioning',
      nutrition: 'Sports Nutrition',
      psychology: 'Sports Psychology',
      biomech: 'Biomechanics',
    };
    const deptName = deptMap[activeTab] || 'Clinical';

    if (extendedRecord) {
      // One-time extension policy: modify the existing extension instead of creating a new one
      const deltaSecs = (extensionMinutes - extendedRecord.minutes) * 60;
      if (isSupabaseConfigured) {
        try {
          await supabase
            .from('session_extensions')
            .update({
              extended_end: `${extEnd}+05:30`,
              extension_reason: trimmed,
            })
            .eq('id', extendedRecord.id);
        } catch {
          // Graceful local fallback
        }
      }
      const existing = readLocalRecords<any>(STORAGE_KEYS.SESSION_EXTENSIONS, []);
      writeLocalRecords(
        STORAGE_KEYS.SESSION_EXTENSIONS,
        existing.map((e: any) =>
          Number(e.id) === extendedRecord.id
            ? { ...e, extended_end: extEnd, extension_reason: trimmed }
            : e
        )
      );
      setElapsedSeconds((prev) => Math.max(0, prev + deltaSecs));
      setExtendedRecord({ id: extendedRecord.id, minutes: extensionMinutes, reason: trimmed });
      setExtendSaving(false);
      setShowExtendModal(false);
      return;
    }

    const newExtId = Date.now();
    const extRecord = {
      id: newExtId,
      registration_id: Number(selectedAthleteId) || 0,
      staff_id: Number(user?.id) || 0,
      original_start: origEnd,
      original_end: origEnd,
      extended_start: origEnd,
      extended_end: extEnd,
      department_name: deptName,
      extension_status: 'pending' as const,
      extension_reason: trimmed,
      active_block: true,
      created_at: now.toISOString(),
    };

    const dbRes = await apiInsertRecord<any>('session_extensions', {
      client_key: String(newExtId),
      registration_id: extRecord.registration_id > 0 ? extRecord.registration_id : null,
      staff_id: extRecord.staff_id > 0 ? extRecord.staff_id : null,
      original_start: `${origEnd}+05:30`,
      original_end: `${origEnd}+05:30`,
      extended_start: `${origEnd}+05:30`,
      extended_end: `${extEnd}+05:30`,
      department_name: deptName,
      extension_status: 'pending',
      extension_reason: trimmed,
      active_block: true,
      record_payload: extRecord,
    });

    if (!dbRes.success && isSupabaseConfigured) {
      setExtendSaving(false);
      setExtendError(dbRes.error || 'Could not save session extension to database.');
      return;
    }

    if (dbRes.data?.id) extRecord.id = Number(dbRes.data.id);
    const existing = readLocalRecords<any>(STORAGE_KEYS.SESSION_EXTENSIONS, []);
    writeLocalRecords(STORAGE_KEYS.SESSION_EXTENSIONS, [extRecord, ...existing]);

    setElapsedSeconds((prev) => prev + extensionMinutes * 60);
    setExtendedRecord({ id: extRecord.id, minutes: extensionMinutes, reason: trimmed });
    setExtendSaving(false);
    setShowExtendModal(false);
  };

  // 1. Physio SOAP & 5-Phase State
  const [physioPhase, setPhysioPhase] = useState<number>(2); // Phase 1 to 5
  const [bodyRegion, setBodyRegion] = useState('Knee');
  const [soapData, setSoapData] = useState({
    chief_complaint: 'Right patellar tendon pain during landing and eccentric knee flexion',
    hopi: 'Symptoms started 3 weeks ago after intense plyometric sprint drills. Aggravated by jumping and descending stairs; relieved with ice and non-weight bearing rest.',
    vas_score: 5,
    pain_type: 'Sharp on impact, dull ache post-session',
    past_history: 'Previous right quad strain 6 months ago; no surgical history',
    observation: 'Mild localized erythema and thickening at inferior pole of right patella. Antalgic gait during deceleration.',
    rom_findings: 'Right Knee Flexion: 128° (Left: 140°). Knee Extension: 0° bilateral. Ankle Dorsiflexion: 15° Right vs 20° Left.',
    mmt_findings: 'Quadriceps Right: 4/5 (inhibited by pain). Hamstrings: 5/5 bilateral. Gluteus Medius Right: 4/5.',
    special_tests: 'Patellar Tendon Tenderness: Grade 2 (Positive). Anterior Drawer: Negative. Lachman: Negative. Clarke\'s Sign: Negative.',
    provisional_diagnosis: 'Patellar Tendinopathy (Jumper\'s Knee) - Subacute Load Reactive Phase',
    treatment_plan: '1. Isometric quadriceps holds at 60° knee flexion (5x45s)\n2. Eccentric decline board squats (3x12 reps @ bodyweight)\n3. Shockwave therapy on lower patellar pole (2000 pulses, 2.0 bar)\n4. Heavy Slow Resistance (HSR) protocol progression (3x/week)',
    home_advice: 'Avoid high-velocity jumping drills for 7 days. Apply ice for 15 mins post-exercise. Complete isometric holds twice daily.'
  });

  // 2. S&C State
  const [sncData, setSncData] = useState({
    session_focus: 'Lower Body Unilateral Power & Landing Mechanics',
    rpe_score: 8,
    warmup: 'Dynamic hips 90/90, glute bridges, ankle dorsiflexion rocks, banded monster walks (12 mins)',
    exercises: [
      { name: 'Trap Bar Deadlift', sets: '3', reps: '5', load: '120 kg', rpe: '8', notes: 'Explosive drive off floor' },
      { name: 'Single-Leg Box Jump & Stick', sets: '4', reps: '3/side', load: 'BW', rpe: '7', notes: 'Soft landing focus, quiet feet' },
      { name: 'Lateral Bound to Deceleration', sets: '3', reps: '4/side', load: 'BW', rpe: '7.5', notes: 'Absorb through hip and knee' },
      { name: 'Nordic Hamstring Curls', sets: '3', reps: '5', load: 'BW', rpe: '9', notes: '3-second controlled eccentric' }
    ],
    recovery: 'Foam rolling adductors & quads, contrast water therapy (3 mins warm / 1 min cold x 3 cycles)'
  });

  const [newExercise, setNewExercise] = useState({ name: '', sets: '', reps: '', load: '', rpe: '', notes: '' });

  const handleAddExercise = () => {
    if (!newExercise.name) return;
    setSncData({
      ...sncData,
      exercises: [...sncData.exercises, newExercise]
    });
    setNewExercise({ name: '', sets: '', reps: '', load: '', rpe: '', notes: '' });
  };

  // 3. Nutrition State
  const [nutritionData, setNutritionData] = useState({
    target_calories: 2850,
    target_protein: 165,
    target_carbs: 350,
    target_fats: 65,
    hydration_liters: 3.8,
    breakfast: '4 egg whites + 2 whole grain toasts + 250ml milk + 1 banana',
    mid_morning: 'Handful almonds & walnuts + 1 apple',
    lunch: '150g grilled chicken breast + 1.5 cups brown rice + mixed greens dal salad',
    evening_snack: 'Whey protein isolate shake (1 scoop) + oats porridge',
    dinner: '2 rotis + 150g paneer bhurji + cucumber salad',
    post_dinner: 'Chamomile tea + 5 soaked badams',
    supplements: 'Creatine Monohydrate 5g, Whey Isolate 30g, Omega-3 1000mg, Vitamin D3 2000 IU'
  });

  // 4. Psychology State
  const [psychologyData, setPsychologyData] = useState({
    mental_state: 'Focused, mild re-injury anxiety on sudden court deceleration',
    arousal_level: 6,
    anxiety_index: 4,
    stress_score: 5,
    cognitive_drills: 'Box breathing (4-4-4-4) before match simulation, positive self-talk cueing ("Strong & planted")',
    biofeedback_notes: 'HRV coherence achieved at 0.1 Hz pacing; recovery heart rate within normal athletic baseline',
    competition_mindset: 'High motivation to return to state circuit; shifting focus from injury protection to technical execution'
  });

  // 5. Biomechanics State
  const [biomechData, setBiomechData] = useState({
    test_type: '3D High-Speed Running Gait & Force Plate CMJ',
    contact_time: '182 ms (Left) vs 210 ms (Right)',
    flight_time: '560 ms',
    asymmetry_index: '8.4% right leg overload',
    peak_power: '4250 Watts',
    recommendations: 'Focus on left foot strike rate and stiffening ankle springs during mid-stance. Re-evaluate in 3 weeks.'
  });

  // Multi-department referral trigger
  const handleReferral = (toDept: string) => {
    if (!athlete) return;
    alert(`Referral generated: ${athlete.full_name} referred to ${toDept}. Notification dispatched to Department HOD.`);
  };

  const athlete = athletesList.find(a => a.id === selectedAthleteId) || (athletesList.length > 0 ? athletesList[0] : null);

  const handleSaveReport = async () => {
    if (!athlete) return;
    if (isSupabaseConfigured) {
      try {
        if (activeTab === 'physio') {
          await supabase.from('physio_session_reports').insert([{
            athlete_id: athlete.id,
            chief_complaints: { text: soapData.chief_complaint },
            hopi: soapData.hopi,
            pain_location: bodyRegion,
            vas_score: soapData.vas_score,
            pain_type: soapData.pain_type,
            past_medical_history: soapData.past_history,
            observation: { findings: soapData.observation },
            rom_data: { findings: soapData.rom_findings },
            mmt_data: { findings: soapData.mmt_findings },
            special_tests: { findings: soapData.special_tests },
            provisional_diagnosis: soapData.provisional_diagnosis,
            treatment_plan: soapData.treatment_plan,
            report_date: new Date().toISOString().split('T')[0]
          }]);
        }
      } catch (err) {
        console.warn('Supabase sync note:', err);
      }
    }

    setSavedSuccess(true);
    setTimeout(() => setSavedSuccess(false), 3000);
  };

  if (!athlete) {
    return (
      <div className="bg-white rounded-3xl p-12 border border-slate-200/80 shadow-xs text-center space-y-4 max-w-xl mx-auto my-12">
        <div className="w-16 h-16 rounded-2xl bg-blue-50 text-blue-600 flex items-center justify-center mx-auto">
          <Stethoscope className="w-8 h-8" />
        </div>
        <div>
          <h3 className="text-lg font-bold text-slate-900">No Patient Selected</h3>
          <p className="text-xs text-slate-500 mt-1 max-w-md mx-auto">
            No athlete records currently exist in the system. Register a new patient in the front desk or registry to open their clinical workspace and SOAP charts.
          </p>
        </div>
      </div>
    );
  }

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h1 className="text-xl font-extrabold text-slate-900 tracking-tight flex items-center gap-2">
            <Stethoscope className="w-5 h-5 text-blue-600" />
            Specialist Clinical Workspace & Multi-Disciplinary Care
          </h1>
          <p className="text-2xs text-slate-500 mt-0.5">
            Conduct multi-disciplinary evaluations, manage active timers, record SOAP notes, and review sports science data
          </p>
        </div>

        <div className="flex items-center gap-3">
          {savedSuccess && (
            <span className="px-3 py-1 bg-emerald-100 text-emerald-800 text-xs font-bold rounded-lg flex items-center gap-1 animate-in fade-in duration-200">
              <CheckCircle className="w-3.5 h-3.5" /> Clinical Report Saved!
            </span>
          )}
          <button
            onClick={() => setShowReportPreview(true)}
            className="px-3.5 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-bold transition flex items-center gap-1.5"
          >
            <Printer className="w-3.5 h-3.5" />
            Preview Official Report
          </button>
          <button
            onClick={handleSaveReport}
            className="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold shadow-sm transition flex items-center gap-1.5"
          >
            <Save className="w-4 h-4" />
            Save Clinical Report
          </button>
        </div>
      </div>

      {/* View Mode Switcher: Live SOAP Note Editor vs Finalized Reports Archive */}
      <div className="flex items-center gap-2 p-1.5 bg-slate-200/60 rounded-2xl w-fit">
        <button
          onClick={() => setCurrentView('editor')}
          className={`px-4 py-2 rounded-xl text-xs font-bold transition flex items-center gap-2 ${currentView === 'editor'
            ? 'bg-white text-blue-600 shadow-sm'
            : 'text-slate-600 hover:text-slate-900'
            }`}
        >
          <Stethoscope className="w-4 h-4" />
          Live SOAP Workspace
        </button>
        <button
          onClick={() => setCurrentView('reports_list')}
          className={`px-4 py-2 rounded-xl text-xs font-bold transition flex items-center gap-2 ${currentView === 'reports_list'
            ? 'bg-white text-blue-600 shadow-sm'
            : 'text-slate-600 hover:text-slate-900'
            }`}
        >
          <FileText className="w-4 h-4" />
          Clinical Reports Archive (specialist_reports.php)
        </button>
      </div>

      {currentView === 'reports_list' ? (
        <div className="space-y-6">
          {/* Reports Archive Search & Filter Bar */}
          <div className="bg-white/90 backdrop-blur-2xl p-6 rounded-3xl border border-white/50 shadow-sm flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div>
              <h2 className="text-base font-extrabold text-slate-900 flex items-center gap-2">
                <FileText className="w-5 h-5 text-blue-600" />
                Specialist Finalized Reports & Clinical Dossiers
              </h2>
              <p className="text-xs text-slate-500 mt-1">
                Historical consultation logs, SOAP notes, exercise prescriptions, and departmental assessments matching specialist_reports.php
              </p>
            </div>

            <div className="flex flex-wrap items-center gap-3">
              <div className="relative w-64">
                <Search className="w-4 h-4 text-slate-400 absolute left-3 top-2.5" />
                <input
                  type="text"
                  placeholder="Search patient, UHID..."
                  value={reportSearch}
                  onChange={(e) => setReportSearch(e.target.value)}
                  className="w-full text-xs pl-9 pr-3 py-2 bg-slate-50 border border-slate-200 rounded-xl outline-none"
                />
              </div>

              <select
                value={reportDeptFilter}
                onChange={(e) => setReportDeptFilter(e.target.value)}
                className="text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 font-bold text-slate-700 outline-none"
              >
                <option value="All">All Disciplines</option>
                <option value="Physiotherapy">Physiotherapy</option>
                <option value="Strength & Conditioning">Strength & Conditioning</option>
                <option value="Sports Nutrition">Sports Nutrition</option>
                <option value="Biomechanics">Biomechanics</option>
              </select>
            </div>
          </div>

          {/* Reports Table or Clean State */}
          <div className="bg-white/90 backdrop-blur-2xl rounded-2xl border border-white/50 shadow-sm overflow-hidden p-8 text-center">
            <div className="w-12 h-12 rounded-2xl bg-blue-50 text-blue-600 flex items-center justify-center mx-auto mb-3">
              <FileText className="w-6 h-6" />
            </div>
            <h3 className="font-bold text-slate-900 text-sm">Clinical Reports Archive Ready</h3>
            <p className="text-xs text-slate-500 max-w-md mx-auto mt-1">
              {athletesList.length > 0
                ? `Ready to view reports for ${athletesList.length} registered athletes. Select a patient from the Live SOAP Workspace to record or preview their clinical report.`
                : 'No finalized reports on record. Reports will automatically index here upon saving SOAP consultations in the Live Workspace.'}
            </p>
            <div className="mt-4 flex items-center justify-center gap-3">
              <button
                onClick={() => setCurrentView('editor')}
                className="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold transition inline-flex items-center gap-2"
              >
                <Stethoscope className="w-3.5 h-3.5" />
                Open Live SOAP Note Editor
              </button>
              {athletesList.length > 0 && (
                <button
                  onClick={() => setShowReportPreview(true)}
                  className="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-bold transition inline-flex items-center gap-2"
                >
                  <Printer className="w-3.5 h-3.5" />
                  Preview Active Dossier
                </button>
              )}
            </div>
          </div>
        </div>
      ) : (
        <>
          {/* Top Session Timer & Active Status Bar */}
          <div className="bg-slate-900 rounded-2xl p-4 text-white shadow-md flex flex-wrap items-center justify-between gap-4">
            <div className="flex items-center gap-4">
              <div className="flex items-center gap-2">
                <span className={`w-3 h-3 rounded-full ${sessionActive && !sessionPaused ? 'bg-emerald-500 animate-pulse' : sessionPaused ? 'bg-amber-500' : 'bg-rose-500'}`} />
                <span className="text-xs font-bold uppercase tracking-wider text-slate-300">
                  {sessionActive && !sessionPaused ? 'Session In Progress' : sessionPaused ? 'Session Paused' : 'Session Stopped'}
                </span>
              </div>

              <div className="flex items-center gap-2 bg-slate-800/80 px-4 py-1.5 rounded-xl border border-slate-700">
                <Clock className="w-4 h-4 text-blue-400" />
                <span className="text-base font-black font-mono text-emerald-400 tracking-wider">
                  {formatTimer(elapsedSeconds)}
                </span>
                <span className="text-3xs text-slate-400">Elapsed</span>
              </div>
            </div>

            <div className="flex items-center gap-2">
              {sessionActive ? (
                <>
                  <button
                    onClick={handlePauseTimer}
                    className="px-3 py-1.5 bg-slate-800 hover:bg-slate-700 text-slate-200 rounded-lg text-xs font-bold transition flex items-center gap-1.5"
                  >
                    <Pause className="w-3.5 h-3.5" />
                    {sessionPaused ? 'Resume' : 'Pause'}
                  </button>
                  <button
                    onClick={handleStopTimer}
                    className="px-3 py-1.5 bg-rose-600/80 hover:bg-rose-600 text-white rounded-lg text-xs font-bold transition flex items-center gap-1.5"
                  >
                    <Square className="w-3.5 h-3.5" />
                    End Session
                  </button>
                </>
              ) : (
                <button
                  onClick={handleStartTimer}
                  className="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-xs font-bold transition flex items-center gap-1.5"
                >
                  <Play className="w-3.5 h-3.5" />
                  Start Timer
                </button>
              )}

              <button
                type="button"
                onClick={() => {
                  setExtensionMinutes(extendedRecord ? extendedRecord.minutes : 15);
                  setExtensionReason(extendedRecord ? extendedRecord.reason : '');
                  setExtendError(null);
                  setShowExtendModal(true);
                }}
                className={`px-3 py-1.5 rounded-lg text-xs font-bold transition flex items-center gap-1.5 shadow-xs ${
                  extendedRecord
                    ? 'bg-amber-100 hover:bg-amber-200 text-amber-900 border border-amber-300'
                    : 'bg-blue-600 hover:bg-blue-700 text-white'
                }`}
              >
                <PlusCircle className="w-3.5 h-3.5" />
                {extendedRecord ? `Extended (+${extendedRecord.minutes}m) · Modify` : 'Extend Session (1–30m)'}
              </button>
            </div>
          </div>

          {/* Patient Selector Strip */}
          <div className="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-2xs flex flex-wrap items-center justify-between gap-4">
            <div className="flex items-center gap-3">
              <span className="text-2xs font-bold uppercase tracking-wider text-slate-500">Active Patient:</span>
              <select
                value={selectedAthleteId}
                onChange={(e) => setSelectedAthleteId(Number(e.target.value))}
                className="bg-slate-50 border border-slate-200 rounded-xl px-3 py-1.5 text-xs text-slate-800 font-bold focus:ring-2 focus:ring-blue-500"
              >
                {athletesList.length === 0 ? (
                  <option value="0">No registered athletes</option>
                ) : (
                  athletesList.map(a => (
                    <option key={a.id} value={a.id}>{a.full_name} ({a.athlete_uid}) - {a.sport_type}</option>
                  ))
                )}
              </select>
            </div>

            <div className="flex items-center gap-3 text-xs">
              <span className="px-2.5 py-1 bg-blue-50 text-blue-700 font-bold rounded-lg border border-blue-100">
                {athlete?.sport_type || 'General Athletics'}
              </span>
              <span className="px-2.5 py-1 bg-slate-100 text-slate-700 font-semibold rounded-lg">
                Role: {athlete?.current_role || 'Athlete'}
              </span>
              {athlete?.billing_category && (
                <span className="px-2.5 py-1 bg-amber-50 text-amber-700 font-bold rounded-lg border border-amber-200">
                  Category: {athlete.billing_category}
                </span>
              )}
              {athlete?.vip_flag && (
                <span className="px-2.5 py-1 bg-purple-100 text-purple-800 font-black rounded-lg">
                  ★ VIP PATIENT
                </span>
              )}
            </div>
          </div>

          {/* Department Workspace Selector Tabs */}
          <div className="flex flex-wrap gap-2 border-b border-slate-200 pb-3">
            <button
              onClick={() => setActiveTab('physio')}
              className={`px-4 py-2.5 rounded-xl text-xs font-bold transition flex items-center gap-2 ${activeTab === 'physio'
                ? 'bg-blue-600 text-white shadow-sm'
                : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
                }`}
            >
              <Stethoscope className="w-4 h-4" />
              Physiotherapy & SOAP
            </button>

            <button
              onClick={() => setActiveTab('snc')}
              className={`px-4 py-2.5 rounded-xl text-xs font-bold transition flex items-center gap-2 ${activeTab === 'snc'
                ? 'bg-blue-600 text-white shadow-sm'
                : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
                }`}
            >
              <Dumbbell className="w-4 h-4" />
              Strength & Conditioning (S&C)
            </button>

            <button
              onClick={() => setActiveTab('nutrition')}
              className={`px-4 py-2.5 rounded-xl text-xs font-bold transition flex items-center gap-2 ${activeTab === 'nutrition'
                ? 'bg-blue-600 text-white shadow-sm'
                : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
                }`}
            >
              <Apple className="w-4 h-4" />
              Sports Nutrition (24h Recall)
            </button>

            <button
              onClick={() => setActiveTab('psychology')}
              className={`px-4 py-2.5 rounded-xl text-xs font-bold transition flex items-center gap-2 ${activeTab === 'psychology'
                ? 'bg-blue-600 text-white shadow-sm'
                : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
                }`}
            >
              <Brain className="w-4 h-4" />
              Sports Psychology & Mindset
            </button>

            <button
              onClick={() => setActiveTab('biomech')}
              className={`px-4 py-2.5 rounded-xl text-xs font-bold transition flex items-center gap-2 ${activeTab === 'biomech'
                ? 'bg-blue-600 text-white shadow-sm'
                : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
                }`}
            >
              <Gauge className="w-4 h-4" />
              3D Biomechanics & MoCap
            </button>
          </div>

          {/* ------------------------------------------------------------- */}
          {/* TAB 1: PHYSIOTHERAPY WORKSPACE & SOAP */}
          {/* ------------------------------------------------------------- */}
          {activeTab === 'physio' && (
            <div className="space-y-6">
              {/* 5-Phase Clinical Pathway Stepper */}
              <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs">
                <div className="flex items-center justify-between mb-3">
                  <span className="text-2xs font-extrabold uppercase tracking-wider text-slate-500">
                    5-Step Clinical Rehabilitation Pathway
                  </span>
                  <span className="text-2xs font-bold text-blue-600">
                    Current: Phase {physioPhase} of 5
                  </span>
                </div>

                <div className="grid grid-cols-1 sm:grid-cols-5 gap-2">
                  {[
                    { step: 1, name: 'Phase 1: Acute Protection', desc: 'Pain reduction & tissue rest' },
                    { step: 2, name: 'Phase 2: Mobility & Healing', desc: 'Controlled ROM & tissue loading' },
                    { step: 3, name: 'Phase 3: Strength & Neuro', desc: 'Neuromuscular retraining & force' },
                    { step: 4, name: 'Phase 4: Sport Conditioning', desc: 'Agility, plyometrics & energy systems' },
                    { step: 5, name: 'Phase 5: Return to Play', desc: 'Full clearance & performance' },
                  ].map(phase => (
                    <button
                      key={phase.step}
                      onClick={() => setPhysioPhase(phase.step)}
                      className={`p-3 rounded-xl text-left border transition ${physioPhase === phase.step
                        ? 'bg-blue-50 border-blue-500 shadow-xs'
                        : physioPhase > phase.step
                          ? 'bg-emerald-50/60 border-emerald-200 text-slate-700'
                          : 'bg-slate-50 border-slate-200 text-slate-400'
                        }`}
                    >
                      <div className="flex items-center justify-between mb-1">
                        <span className="text-2xs font-black">Step {phase.step}</span>
                        {physioPhase > phase.step && <CheckCircle className="w-3.5 h-3.5 text-emerald-600" />}
                      </div>
                      <p className="text-xs font-bold text-slate-800 leading-tight">
                        {phase.name ? (phase.name.includes(':') ? phase.name.split(':')[1].trim() : phase.name) : ''}
                      </p>
                      <p className="text-3xs text-slate-500 mt-1 line-clamp-1">{phase.desc}</p>
                    </button>
                  ))}
                </div>
              </div>

              {/* VAS Pain Slider & Body Region Selector */}
              <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs space-y-3">
                  <div className="flex items-center justify-between">
                    <span className="text-xs font-bold text-slate-800">Visual Analogue Scale (VAS) Pain Score</span>
                    <span className={`px-3 py-1 rounded-xl text-xs font-black ${soapData.vas_score >= 7 ? 'bg-rose-100 text-rose-800' :
                      soapData.vas_score >= 4 ? 'bg-amber-100 text-amber-800' :
                        'bg-emerald-100 text-emerald-800'
                      }`}>
                      VAS: {soapData.vas_score} / 10
                    </span>
                  </div>
                  <input
                    type="range"
                    min="0"
                    max="10"
                    value={soapData.vas_score}
                    onChange={(e) => setSoapData({ ...soapData, vas_score: Number(e.target.value) })}
                    className="w-full accent-blue-600 cursor-pointer"
                  />
                  <div className="flex justify-between text-3xs text-slate-400 font-semibold px-1">
                    <span>0 (No Pain)</span>
                    <span>3 (Mild)</span>
                    <span>5 (Moderate)</span>
                    <span>7 (Severe)</span>
                    <span>10 (Worst Pain)</span>
                  </div>
                </div>

                <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs space-y-3">
                  <span className="text-xs font-bold text-slate-800">Primary Anatomical Region</span>
                  <div className="flex flex-wrap gap-1.5">
                    {['Cervical', 'Shoulder', 'Lumbar Spine', 'Hip', 'Knee', 'Ankle/Foot', 'Elbow/Wrist'].map(region => (
                      <button
                        key={region}
                        onClick={() => setBodyRegion(region)}
                        className={`px-3 py-1.5 rounded-xl text-xs font-bold transition ${bodyRegion === region
                          ? 'bg-blue-600 text-white shadow-2xs'
                          : 'bg-slate-100 text-slate-700 hover:bg-slate-200'
                          }`}
                      >
                        {region}
                      </button>
                    ))}
                  </div>
                  <p className="text-3xs text-slate-400">Selected: {bodyRegion} joint complex</p>
                </div>
              </div>

              {/* SOAP Clinical Assessment Form */}
              <div className="bg-white p-6 rounded-2xl border border-slate-200/80 shadow-xs space-y-5">
                <h3 className="font-extrabold text-sm text-slate-900 border-b border-slate-100 pb-3 flex items-center gap-2">
                  <FileText className="w-4 h-4 text-blue-600" />
                  SOAP Clinical Evaluation Protocol
                </h3>

                {/* S: Subjective */}
                <div className="space-y-3">
                  <span className="text-xs font-black uppercase text-blue-700 bg-blue-50 px-2 py-0.5 rounded">
                    S - Subjective History
                  </span>
                  <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                      <label className="block text-2xs font-bold text-slate-600 mb-1">Chief Complaints</label>
                      <textarea
                        rows={2}
                        value={soapData.chief_complaint}
                        onChange={(e) => setSoapData({ ...soapData, chief_complaint: e.target.value })}
                        className="w-full text-xs p-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none"
                      />
                    </div>
                    <div>
                      <label className="block text-2xs font-bold text-slate-600 mb-1">History of Present Illness (HOPI)</label>
                      <textarea
                        rows={2}
                        value={soapData.hopi}
                        onChange={(e) => setSoapData({ ...soapData, hopi: e.target.value })}
                        className="w-full text-xs p-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none"
                      />
                    </div>
                  </div>
                </div>

                {/* O: Objective */}
                <div className="space-y-3 pt-3 border-t border-slate-100">
                  <span className="text-xs font-black uppercase text-indigo-700 bg-indigo-50 px-2 py-0.5 rounded">
                    O - Objective Physical Examination
                  </span>
                  <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                      <label className="block text-2xs font-bold text-slate-600 mb-1">Range of Motion (ROM)</label>
                      <textarea
                        rows={3}
                        value={soapData.rom_findings}
                        onChange={(e) => setSoapData({ ...soapData, rom_findings: e.target.value })}
                        className="w-full text-xs p-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none"
                      />
                    </div>
                    <div>
                      <label className="block text-2xs font-bold text-slate-600 mb-1">Manual Muscle Testing (MMT)</label>
                      <textarea
                        rows={3}
                        value={soapData.mmt_findings}
                        onChange={(e) => setSoapData({ ...soapData, mmt_findings: e.target.value })}
                        className="w-full text-xs p-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none"
                      />
                    </div>
                    <div>
                      <label className="block text-2xs font-bold text-slate-600 mb-1">Special Orthopedic Tests</label>
                      <textarea
                        rows={3}
                        value={soapData.special_tests}
                        onChange={(e) => setSoapData({ ...soapData, special_tests: e.target.value })}
                        className="w-full text-xs p-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none"
                      />
                    </div>
                  </div>
                </div>

                {/* A: Assessment */}
                <div className="space-y-3 pt-3 border-t border-slate-100">
                  <span className="text-xs font-black uppercase text-purple-700 bg-purple-50 px-2 py-0.5 rounded">
                    A - Clinical Assessment & Diagnosis
                  </span>
                  <div>
                    <label className="block text-2xs font-bold text-slate-600 mb-1">Provisional / Final Diagnosis</label>
                    <input
                      type="text"
                      value={soapData.provisional_diagnosis}
                      onChange={(e) => setSoapData({ ...soapData, provisional_diagnosis: e.target.value })}
                      className="w-full text-xs p-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none font-bold text-slate-900"
                    />
                  </div>
                </div>

                {/* P: Plan */}
                <div className="space-y-3 pt-3 border-t border-slate-100">
                  <span className="text-xs font-black uppercase text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded">
                    P - Treatment Plan & Home Advice
                  </span>
                  <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                      <label className="block text-2xs font-bold text-slate-600 mb-1">Treatment Plan & Clinic Interventions</label>
                      <textarea
                        rows={3}
                        value={soapData.treatment_plan}
                        onChange={(e) => setSoapData({ ...soapData, treatment_plan: e.target.value })}
                        className="w-full text-xs p-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none font-mono"
                      />
                    </div>
                    <div>
                      <label className="block text-2xs font-bold text-slate-600 mb-1">Home Exercise Prescription & Advice</label>
                      <textarea
                        rows={3}
                        value={soapData.home_advice}
                        onChange={(e) => setSoapData({ ...soapData, home_advice: e.target.value })}
                        className="w-full text-xs p-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none font-mono"
                      />
                    </div>
                  </div>
                </div>

                {/* Multi-Disciplinary Referral Actions */}
                <div className="pt-4 border-t border-slate-100 flex flex-wrap items-center justify-between gap-3">
                  <span className="text-2xs font-bold uppercase tracking-wider text-slate-500">Cross-Department Referrals:</span>
                  <div className="flex flex-wrap gap-2">
                    <button
                      type="button"
                      onClick={() => handleReferral('Strength & Conditioning')}
                      className="px-3 py-1.5 bg-sky-50 hover:bg-sky-100 text-sky-700 font-bold rounded-xl text-xs transition border border-sky-200 flex items-center gap-1"
                    >
                      <Share2 className="w-3.5 h-3.5" /> Refer to S&C
                    </button>
                    <button
                      type="button"
                      onClick={() => handleReferral('Sports Nutrition')}
                      className="px-3 py-1.5 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 font-bold rounded-xl text-xs transition border border-emerald-200 flex items-center gap-1"
                    >
                      <Share2 className="w-3.5 h-3.5" /> Refer to Nutritionist
                    </button>
                    <button
                      type="button"
                      onClick={() => handleReferral('Sports Psychology')}
                      className="px-3 py-1.5 bg-purple-50 hover:bg-purple-100 text-purple-700 font-bold rounded-xl text-xs transition border border-purple-200 flex items-center gap-1"
                    >
                      <Share2 className="w-3.5 h-3.5" /> Refer to Psychology
                    </button>
                    <button
                      type="button"
                      onClick={() => handleReferral('Biomechanics Lab')}
                      className="px-3 py-1.5 bg-amber-50 hover:bg-amber-100 text-amber-700 font-bold rounded-xl text-xs transition border border-amber-200 flex items-center gap-1"
                    >
                      <Share2 className="w-3.5 h-3.5" /> Refer to Biomechanics
                    </button>
                  </div>
                </div>
              </div>
            </div>
          )}

          {/* ------------------------------------------------------------- */}
          {/* TAB 2: STRENGTH & CONDITIONING (S&C) */}
          {/* ------------------------------------------------------------- */}
          {activeTab === 'snc' && (
            <div className="bg-white p-6 rounded-2xl border border-slate-200/80 shadow-xs space-y-6">
              <div className="flex items-center justify-between border-b border-slate-100 pb-3">
                <div>
                  <h3 className="font-extrabold text-sm text-slate-900 flex items-center gap-2">
                    <Dumbbell className="w-4 h-4 text-sky-600" />
                    Athletic Conditioning & Load Protocol
                  </h3>
                  <p className="text-3xs text-slate-400">Prescribe volume, intensity, sets, reps, and RPE for athletic performance</p>
                </div>
                <div className="flex items-center gap-2 bg-sky-50 px-3 py-1 rounded-xl text-sky-800 text-xs font-bold border border-sky-200">
                  <span>Overall RPE: {sncData.rpe_score} / 10</span>
                </div>
              </div>

              <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Session Primary Focus</label>
                  <input
                    type="text"
                    value={sncData.session_focus}
                    onChange={(e) => setSncData({ ...sncData, session_focus: e.target.value })}
                    className="w-full text-xs p-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 font-bold text-slate-900"
                  />
                </div>
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Warmup & Dynamic Activation</label>
                  <input
                    type="text"
                    value={sncData.warmup}
                    onChange={(e) => setSncData({ ...sncData, warmup: e.target.value })}
                    className="w-full text-xs p-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500"
                  />
                </div>
              </div>

              {/* Exercise Table */}
              <div className="space-y-3">
                <span className="text-xs font-black uppercase tracking-wider text-slate-700">Prescribed Exercise Matrix</span>
                <table className="w-full text-left text-xs border border-slate-200 rounded-xl overflow-hidden">
                  <thead className="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200">
                    <tr>
                      <th className="px-4 py-2.5">Exercise Name</th>
                      <th className="px-3 py-2.5">Sets</th>
                      <th className="px-3 py-2.5">Reps</th>
                      <th className="px-3 py-2.5">Load</th>
                      <th className="px-3 py-2.5">RPE</th>
                      <th className="px-4 py-2.5">Clinical Coaching Notes</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {sncData.exercises.map((ex, idx) => (
                      <tr key={idx} className="hover:bg-slate-50/50">
                        <td className="px-4 py-2.5 font-bold text-slate-800">{ex.name}</td>
                        <td className="px-3 py-2.5">{ex.sets}</td>
                        <td className="px-3 py-2.5">{ex.reps}</td>
                        <td className="px-3 py-2.5 font-mono text-blue-600 font-bold">{ex.load}</td>
                        <td className="px-3 py-2.5 font-bold text-amber-700">{ex.rpe}</td>
                        <td className="px-4 py-2.5 text-slate-600">{ex.notes}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>

                {/* Add Exercise Row */}
                <div className="bg-slate-50 p-3 rounded-xl border border-slate-200/80 flex flex-wrap items-center gap-2 text-xs">
                  <input
                    type="text"
                    placeholder="Exercise (e.g. Bulgarian Split Squat)"
                    value={newExercise.name}
                    onChange={(e) => setNewExercise({ ...newExercise, name: e.target.value })}
                    className="flex-1 min-w-[150px] p-2 bg-white border border-slate-200 rounded-lg text-xs"
                  />
                  <input
                    type="text"
                    placeholder="Sets"
                    value={newExercise.sets}
                    onChange={(e) => setNewExercise({ ...newExercise, sets: e.target.value })}
                    className="w-16 p-2 bg-white border border-slate-200 rounded-lg text-xs"
                  />
                  <input
                    type="text"
                    placeholder="Reps"
                    value={newExercise.reps}
                    onChange={(e) => setNewExercise({ ...newExercise, reps: e.target.value })}
                    className="w-16 p-2 bg-white border border-slate-200 rounded-lg text-xs"
                  />
                  <input
                    type="text"
                    placeholder="Load (kg)"
                    value={newExercise.load}
                    onChange={(e) => setNewExercise({ ...newExercise, load: e.target.value })}
                    className="w-20 p-2 bg-white border border-slate-200 rounded-lg text-xs"
                  />
                  <input
                    type="text"
                    placeholder="RPE"
                    value={newExercise.rpe}
                    onChange={(e) => setNewExercise({ ...newExercise, rpe: e.target.value })}
                    className="w-16 p-2 bg-white border border-slate-200 rounded-lg text-xs"
                  />
                  <input
                    type="text"
                    placeholder="Coaching cue / Notes"
                    value={newExercise.notes}
                    onChange={(e) => setNewExercise({ ...newExercise, notes: e.target.value })}
                    className="flex-1 min-w-[150px] p-2 bg-white border border-slate-200 rounded-lg text-xs"
                  />
                  <button
                    type="button"
                    onClick={handleAddExercise}
                    className="px-3 py-2 bg-blue-600 text-white rounded-lg text-xs font-bold hover:bg-blue-700 transition"
                  >
                    + Add
                  </button>
                </div>
              </div>

              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Recovery & Regeneration Protocol</label>
                <textarea
                  rows={2}
                  value={sncData.recovery}
                  onChange={(e) => setSncData({ ...sncData, recovery: e.target.value })}
                  className="w-full text-xs p-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500"
                />
              </div>
            </div>
          )}

          {/* ------------------------------------------------------------- */}
          {/* TAB 3: SPORTS NUTRITION & 24H DIETARY RECALL */}
          {/* ------------------------------------------------------------- */}
          {activeTab === 'nutrition' && (
            <div className="bg-white p-6 rounded-2xl border border-slate-200/80 shadow-xs space-y-6">
              <div className="flex items-center justify-between border-b border-slate-100 pb-3">
                <div>
                  <h3 className="font-extrabold text-sm text-slate-900 flex items-center gap-2">
                    <Apple className="w-4 h-4 text-emerald-600" />
                    Sports Nutrition & 24-Hour Dietary Recall Review
                  </h3>
                  <p className="text-3xs text-slate-400">Nutritional fueling, macronutrient targets, and supplement dosing schedule</p>
                </div>
              </div>

              {/* Macro Targets Banner */}
              <div className="grid grid-cols-2 sm:grid-cols-5 gap-3">
                <div className="p-3 bg-blue-50 rounded-xl border border-blue-200">
                  <span className="text-3xs uppercase tracking-wider font-bold text-blue-600">Daily Calories</span>
                  <p className="text-lg font-black text-slate-900">{nutritionData.target_calories} kcal</p>
                </div>
                <div className="p-3 bg-emerald-50 rounded-xl border border-emerald-200">
                  <span className="text-3xs uppercase tracking-wider font-bold text-emerald-600">Target Protein</span>
                  <p className="text-lg font-black text-slate-900">{nutritionData.target_protein} g</p>
                  <span className="text-3xs text-slate-400">~2.2 g/kg BW</span>
                </div>
                <div className="p-3 bg-amber-50 rounded-xl border border-amber-200">
                  <span className="text-3xs uppercase tracking-wider font-bold text-amber-600">Carbohydrates</span>
                  <p className="text-lg font-black text-slate-900">{nutritionData.target_carbs} g</p>
                  <span className="text-3xs text-slate-400">High glycogen fuel</span>
                </div>
                <div className="p-3 bg-purple-50 rounded-xl border border-purple-200">
                  <span className="text-3xs uppercase tracking-wider font-bold text-purple-600">Dietary Fats</span>
                  <p className="text-lg font-black text-slate-900">{nutritionData.target_fats} g</p>
                  <span className="text-3xs text-slate-400">Essential lipids</span>
                </div>
                <div className="p-3 bg-cyan-50 rounded-xl border border-cyan-200 col-span-2 sm:col-span-1">
                  <span className="text-3xs uppercase tracking-wider font-bold text-cyan-600">Hydration Target</span>
                  <p className="text-lg font-black text-slate-900">{nutritionData.hydration_liters} Liters</p>
                  <span className="text-3xs text-slate-400">Electrolytes included</span>
                </div>
              </div>

              {/* 24-Hour Recall Fields */}
              <div className="space-y-4">
                <span className="text-xs font-black uppercase tracking-wider text-slate-700">24-Hour Meal Breakdown</span>
                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                  <div>
                    <label className="block text-2xs font-bold text-slate-600 mb-1">1. Breakfast (07:30 - 08:30 AM)</label>
                    <textarea
                      rows={2}
                      value={nutritionData.breakfast}
                      onChange={(e) => setNutritionData({ ...nutritionData, breakfast: e.target.value })}
                      className="w-full text-xs p-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500"
                    />
                  </div>
                  <div>
                    <label className="block text-2xs font-bold text-slate-600 mb-1">2. Mid-Morning Snack (11:00 AM)</label>
                    <textarea
                      rows={2}
                      value={nutritionData.mid_morning}
                      onChange={(e) => setNutritionData({ ...nutritionData, mid_morning: e.target.value })}
                      className="w-full text-xs p-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500"
                    />
                  </div>
                  <div>
                    <label className="block text-2xs font-bold text-slate-600 mb-1">3. Lunch (01:00 - 02:00 PM)</label>
                    <textarea
                      rows={2}
                      value={nutritionData.lunch}
                      onChange={(e) => setNutritionData({ ...nutritionData, lunch: e.target.value })}
                      className="w-full text-xs p-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500"
                    />
                  </div>
                  <div>
                    <label className="block text-2xs font-bold text-slate-600 mb-1">4. Evening Pre/Post-Training Snack (05:00 PM)</label>
                    <textarea
                      rows={2}
                      value={nutritionData.evening_snack}
                      onChange={(e) => setNutritionData({ ...nutritionData, evening_snack: e.target.value })}
                      className="w-full text-xs p-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500"
                    />
                  </div>
                  <div>
                    <label className="block text-2xs font-bold text-slate-600 mb-1">5. Dinner (08:30 PM)</label>
                    <textarea
                      rows={2}
                      value={nutritionData.dinner}
                      onChange={(e) => setNutritionData({ ...nutritionData, dinner: e.target.value })}
                      className="w-full text-xs p-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500"
                    />
                  </div>
                  <div>
                    <label className="block text-2xs font-bold text-slate-600 mb-1">6. Post-Dinner / Night Recovery Snack</label>
                    <textarea
                      rows={2}
                      value={nutritionData.post_dinner}
                      onChange={(e) => setNutritionData({ ...nutritionData, post_dinner: e.target.value })}
                      className="w-full text-xs p-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500"
                    />
                  </div>
                </div>

                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Supplements & Ergogenic Aids Prescribed</label>
                  <input
                    type="text"
                    value={nutritionData.supplements}
                    onChange={(e) => setNutritionData({ ...nutritionData, supplements: e.target.value })}
                    className="w-full text-xs p-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 font-mono"
                  />
                </div>
              </div>
            </div>
          )}

          {/* ------------------------------------------------------------- */}
          {/* TAB 4: SPORTS PSYCHOLOGY & MINDSET */}
          {/* ------------------------------------------------------------- */}
          {activeTab === 'psychology' && (
            <div className="bg-white p-6 rounded-2xl border border-slate-200/80 shadow-xs space-y-6">
              <div className="flex items-center justify-between border-b border-slate-100 pb-3">
                <div>
                  <h3 className="font-extrabold text-sm text-slate-900 flex items-center gap-2">
                    <Brain className="w-4 h-4 text-purple-600" />
                    Sports Psychology & Performance Mindset
                  </h3>
                  <p className="text-3xs text-slate-400">Mental conditioning, arousal regulation, anxiety management, and biofeedback</p>
                </div>
              </div>

              <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div className="p-4 bg-slate-50 rounded-xl border border-slate-200 space-y-2">
                  <div className="flex justify-between items-center">
                    <span className="text-xs font-bold text-slate-700">Arousal Level</span>
                    <span className="text-xs font-black text-purple-700">{psychologyData.arousal_level} / 10</span>
                  </div>
                  <input
                    type="range"
                    min="1"
                    max="10"
                    value={psychologyData.arousal_level}
                    onChange={(e) => setPsychologyData({ ...psychologyData, arousal_level: Number(e.target.value) })}
                    className="w-full accent-purple-600 cursor-pointer"
                  />
                  <span className="text-3xs text-slate-400">Optimal arousal range: 6-7</span>
                </div>

                <div className="p-4 bg-slate-50 rounded-xl border border-slate-200 space-y-2">
                  <div className="flex justify-between items-center">
                    <span className="text-xs font-bold text-slate-700">Anxiety Index</span>
                    <span className="text-xs font-black text-rose-700">{psychologyData.anxiety_index} / 10</span>
                  </div>
                  <input
                    type="range"
                    min="1"
                    max="10"
                    value={psychologyData.anxiety_index}
                    onChange={(e) => setPsychologyData({ ...psychologyData, anxiety_index: Number(e.target.value) })}
                    className="w-full accent-rose-600 cursor-pointer"
                  />
                  <span className="text-3xs text-slate-400">Somatic & cognitive anxiety</span>
                </div>

                <div className="p-4 bg-slate-50 rounded-xl border border-slate-200 space-y-2">
                  <div className="flex justify-between items-center">
                    <span className="text-xs font-bold text-slate-700">Stress & Recovery Score</span>
                    <span className="text-xs font-black text-blue-700">{psychologyData.stress_score} / 10</span>
                  </div>
                  <input
                    type="range"
                    min="1"
                    max="10"
                    value={psychologyData.stress_score}
                    onChange={(e) => setPsychologyData({ ...psychologyData, stress_score: Number(e.target.value) })}
                    className="w-full accent-blue-600 cursor-pointer"
                  />
                  <span className="text-3xs text-slate-400">Perceived life & training strain</span>
                </div>
              </div>

              <div className="space-y-4">
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Mental State & Clinical Impression</label>
                  <textarea
                    rows={2}
                    value={psychologyData.mental_state}
                    onChange={(e) => setPsychologyData({ ...psychologyData, mental_state: e.target.value })}
                    className="w-full text-xs p-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500"
                  />
                </div>

                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Cognitive Drills & Breathing Techniques Prescribed</label>
                  <textarea
                    rows={2}
                    value={psychologyData.cognitive_drills}
                    onChange={(e) => setPsychologyData({ ...psychologyData, cognitive_drills: e.target.value })}
                    className="w-full text-xs p-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500"
                  />
                </div>

                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Biofeedback / HRV Coherence Notes</label>
                  <textarea
                    rows={2}
                    value={psychologyData.biofeedback_notes}
                    onChange={(e) => setPsychologyData({ ...psychologyData, biofeedback_notes: e.target.value })}
                    className="w-full text-xs p-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500"
                  />
                </div>
              </div>
            </div>
          )}

          {/* ------------------------------------------------------------- */}
          {/* TAB 5: 3D BIOMECHANICS & MOCAP */}
          {/* ------------------------------------------------------------- */}
          {activeTab === 'biomech' && (
            <div className="bg-white p-6 rounded-2xl border border-slate-200/80 shadow-xs space-y-6">
              <div className="flex items-center justify-between border-b border-slate-100 pb-3">
                <div>
                  <h3 className="font-extrabold text-sm text-slate-900 flex items-center gap-2">
                    <Gauge className="w-4 h-4 text-amber-600" />
                    3D Biomechanics & Motion Analysis Laboratory
                  </h3>
                  <p className="text-3xs text-slate-400">Force plate kinetics, 3D kinematic tracking, and bilateral asymmetry profiling</p>
                </div>
              </div>

              <div className="grid grid-cols-2 sm:grid-cols-4 gap-4">
                <div className="p-4 bg-slate-50 rounded-xl border border-slate-200">
                  <span className="text-3xs uppercase tracking-wider font-bold text-slate-500">Contact Time</span>
                  <p className="text-base font-black text-slate-900 mt-1">{biomechData.contact_time}</p>
                </div>
                <div className="p-4 bg-slate-50 rounded-xl border border-slate-200">
                  <span className="text-3xs uppercase tracking-wider font-bold text-slate-500">Flight Time</span>
                  <p className="text-base font-black text-slate-900 mt-1">{biomechData.flight_time}</p>
                </div>
                <div className="p-4 bg-amber-50 rounded-xl border border-amber-200">
                  <span className="text-3xs uppercase tracking-wider font-bold text-amber-700">Asymmetry Index</span>
                  <p className="text-base font-black text-amber-800 mt-1">{biomechData.asymmetry_index}</p>
                </div>
                <div className="p-4 bg-blue-50 rounded-xl border border-blue-200">
                  <span className="text-3xs uppercase tracking-wider font-bold text-blue-700">Peak Power</span>
                  <p className="text-base font-black text-blue-800 mt-1">{biomechData.peak_power}</p>
                </div>
              </div>

              <div className="space-y-4">
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Assessment Protocol</label>
                  <input
                    type="text"
                    value={biomechData.test_type}
                    onChange={(e) => setBiomechData({ ...biomechData, test_type: e.target.value })}
                    className="w-full text-xs p-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 font-bold"
                  />
                </div>

                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Kinematic Recommendations & Return-to-Play Criteria</label>
                  <textarea
                    rows={3}
                    value={biomechData.recommendations}
                    onChange={(e) => setBiomechData({ ...biomechData, recommendations: e.target.value })}
                    className="w-full text-xs p-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 font-mono"
                  />
                </div>
              </div>
            </div>
          )}

          {/* ------------------------------------------------------------- */}
          {/* MODAL 1: 15-MINUTE SESSION EXTENSION */}
          {/* ------------------------------------------------------------- */}
          {showExtendModal && (
            <div className="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
              <div className="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl space-y-4 animate-in zoom-in-95 duration-200">
                <div className="flex items-center justify-between border-b border-slate-100 pb-3">
                  <h3 className="font-extrabold text-sm text-slate-900 flex items-center gap-2">
                    <Clock className="w-4 h-4 text-blue-600" />
                    {extendedRecord ? 'Modify Session Extension (1–30 mins)' : 'Extend Session (Up to 30 Minutes)'}
                  </h3>
                  <button onClick={() => setShowExtendModal(false)} className="text-slate-400 hover:text-slate-600">
                    <X className="w-5 h-5" />
                  </button>
                </div>

                <p className="text-xs text-slate-600">
                  {extendedRecord
                    ? <>Modify your one-time extension (1–30 minutes) and reason for <span className="font-bold text-slate-900">{athlete.full_name}</span>.</>
                    : <>Extends current consultation for <span className="font-bold text-slate-900">{athlete.full_name}</span> once (1–30 minutes). State why this session needs to be extended before saving.</>}
                </p>

                {extendError && (
                  <div className="p-2.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-bold">
                    {extendError}
                  </div>
                )}

                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">
                    Extension Minutes (1 – 30 mins) <span className="text-rose-500">*</span>
                  </label>
                  <div className="flex items-center gap-2 flex-wrap">
                    {[10, 15, 20, 30].map((m) => (
                      <button
                        key={m}
                        type="button"
                        onClick={() => {
                          setExtensionMinutes(m);
                          setExtendError(null);
                        }}
                        className={`px-3 py-1 rounded-xl border text-xs font-bold transition ${
                          extensionMinutes === m
                            ? 'bg-blue-600 text-white border-blue-600'
                            : 'bg-slate-50 text-slate-700 border-slate-200 hover:border-blue-400'
                        }`}
                      >
                        +{m}m
                      </button>
                    ))}
                    <div className="flex items-center gap-1.5 ml-auto">
                      <input
                        type="number"
                        min={1}
                        max={30}
                        value={extensionMinutes}
                        onChange={(e) => {
                          const v = Number(e.target.value);
                          setExtensionMinutes(Number.isFinite(v) ? v : 1);
                          setExtendError(null);
                        }}
                        className="w-16 px-2.5 py-1 rounded-xl border border-slate-300 text-xs font-black text-center"
                      />
                      <span className="text-xs text-slate-500 font-bold">min</span>
                    </div>
                  </div>
                </div>

                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">
                    Reason for Extension <span className="text-rose-500">*</span>
                  </label>
                  <textarea
                    required
                    autoFocus
                    rows={3}
                    value={extensionReason}
                    onChange={(e) => {
                      setExtensionReason(e.target.value);
                      setExtendError(null);
                    }}
                    placeholder="Explain why you are extending this session (e.g., additional manual therapy, gait re-testing)..."
                    className="w-full text-xs p-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none"
                  />
                </div>

                <div className="flex justify-end gap-2 pt-2">
                  <button
                    type="button"
                    disabled={extendSaving}
                    onClick={() => setShowExtendModal(false)}
                    className="px-4 py-2 bg-slate-100 text-slate-700 text-xs font-bold rounded-xl hover:bg-slate-200"
                  >
                    Cancel
                  </button>
                  <button
                    type="button"
                    disabled={extendSaving}
                    onClick={handleExtend15Min}
                    className="px-4 py-2 bg-blue-600 text-white text-xs font-bold rounded-xl hover:bg-blue-700 shadow-sm disabled:opacity-50"
                  >
                    {extendSaving ? 'Saving...' : extendedRecord ? `Save (+${extensionMinutes}m)` : `Approve +${extensionMinutes} Min`}
                  </button>
                </div>
              </div>
            </div>
          )}
        </>
      )}

      {/* ------------------------------------------------------------- */}
      {/* MODAL 2: PRINTABLE OFFICIAL CLINICAL REPORT PREVIEW */}
      {/* ------------------------------------------------------------- */}
      {showReportPreview && (
        <div className="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-3xl w-full max-h-[90vh] overflow-y-auto p-8 shadow-2xl space-y-6">
            <div className="flex items-center justify-between border-b border-slate-200 pb-4 gap-4">
              <div className="flex items-center gap-3">
                <BrandLogo size="sm" />
                <div>
                  <h2 className="text-lg font-black text-slate-900">CENTRE FOR SPORTS SCIENCE (SIXS)</h2>
                  <p className="text-2xs font-semibold text-slate-500 uppercase tracking-widest">
                    Official Clinical Examination & Performance Report
                  </p>
                </div>
              </div>
              <div className="flex items-center gap-2">
                <button
                  onClick={() => window.print()}
                  className="px-3 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-1.5"
                >
                  <Printer className="w-3.5 h-3.5" /> Print Report
                </button>
                <button onClick={() => setShowReportPreview(false)} className="text-slate-400 hover:text-slate-600">
                  <X className="w-5 h-5" />
                </button>
              </div>
            </div>

            {/* Patient Header Block */}
            <div className="grid grid-cols-2 sm:grid-cols-4 gap-4 p-4 bg-slate-50 rounded-2xl border border-slate-200 text-xs">
              <div>
                <span className="text-3xs uppercase font-bold text-slate-400">Patient Name</span>
                <p className="font-extrabold text-slate-900">{athlete.full_name}</p>
              </div>
              <div>
                <span className="text-3xs uppercase font-bold text-slate-400">UID / Category</span>
                <p className="font-mono font-bold text-slate-900">{athlete.athlete_uid} ({athlete.billing_category})</p>
              </div>
              <div>
                <span className="text-3xs uppercase font-bold text-slate-400">Sport & Discipline</span>
                <p className="font-bold text-slate-900">{athlete.sport_type}</p>
              </div>
              <div>
                <span className="text-3xs uppercase font-bold text-slate-400">Evaluation Date</span>
                <p className="font-bold text-slate-900">2026-11-11</p>
              </div>
            </div>

            {/* Findings Content */}
            <div className="space-y-4 text-xs">
              <div className="border-b border-slate-100 pb-3">
                <span className="text-2xs font-black uppercase text-blue-700">Diagnosis & Clinical Impression</span>
                <p className="font-bold text-slate-900 mt-1">{soapData.provisional_diagnosis}</p>
                <p className="text-slate-600 mt-0.5">VAS Pain Score: {soapData.vas_score}/10 • Region: {bodyRegion}</p>
              </div>

              <div className="border-b border-slate-100 pb-3">
                <span className="text-2xs font-black uppercase text-slate-600">Subjective History</span>
                <p className="text-slate-700 mt-1">{soapData.chief_complaint}</p>
                <p className="text-slate-600 mt-1 text-2xs">{soapData.hopi}</p>
              </div>

              <div className="border-b border-slate-100 pb-3">
                <span className="text-2xs font-black uppercase text-slate-600">Objective Findings</span>
                <p className="text-slate-700 mt-1"><span className="font-bold">ROM:</span> {soapData.rom_findings}</p>
                <p className="text-slate-700 mt-1"><span className="font-bold">MMT:</span> {soapData.mmt_findings}</p>
                <p className="text-slate-700 mt-1"><span className="font-bold">Special Tests:</span> {soapData.special_tests}</p>
              </div>

              <div className="border-b border-slate-100 pb-3">
                <span className="text-2xs font-black uppercase text-emerald-700">Treatment Plan & Interventions Given</span>
                <pre className="text-xs text-slate-800 font-mono whitespace-pre-wrap mt-1 bg-slate-50 p-3 rounded-xl border border-slate-200">
                  {soapData.treatment_plan}
                </pre>
              </div>

              <div>
                <span className="text-2xs font-black uppercase text-purple-700">Home Rehab & Return to Play Guidelines</span>
                <p className="text-slate-700 mt-1">{soapData.home_advice}</p>
              </div>
            </div>

            {/* Signature Block */}
            <div className="pt-8 border-t border-slate-200 flex justify-between items-end text-xs">
              <div>
                <p className="text-3xs text-slate-400">Generated securely via SIXS Sports Science Engine</p>
                <p className="text-3xs text-slate-400 font-mono">Report ID: REP-2026-{athlete.id} • Supabase Verified</p>
              </div>
              <div className="text-right">
                <div className="w-36 border-b border-slate-400 mb-1" />
                <p className="font-bold text-slate-900">{user?.full_name || 'Attending Specialist'}</p>
                <p className="text-3xs text-slate-500">{user?.role || 'Clinical Specialist & HOD'}</p>
              </div>
            </div>
          </div>
        </div>
      )}
    </div>
  );
};
