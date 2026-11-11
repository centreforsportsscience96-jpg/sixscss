import React, { useState } from 'react';
import { DEMO_ATHLETES, DEMO_SESSIONS, supabase, isSupabaseConfigured } from '../lib/supabase';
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
  ChevronRight
} from 'lucide-react';

export const ClinicalWorkspaceView: React.FC = () => {
  const [selectedAthleteId, setSelectedAthleteId] = useState(DEMO_ATHLETES[0].id);
  const [activeTab, setActiveTab] = useState<'physio' | 'snc' | 'biomech'>('physio');
  const [savedSuccess, setSavedSuccess] = useState(false);

  // SOAP State
  const [soapData, setSoapData] = useState({
    chief_complaint: 'Right patellar tendon pain during landing and eccentric knee flexion',
    vas_score: 5,
    pain_type: 'Sharp and ache after loading',
    past_history: 'Previous right quad strain 6 months ago; no surgical interventions',
    rom_findings: 'Knee Flexion: Right 128° (Left 140°). Extension: 0° bilateral.',
    mmt_findings: 'Quadriceps 4/5 right, 5/5 left. Hamstrings 5/5 bilateral.',
    special_tests: 'Patellar tendon tenderness: Grade 2. Anterior drawer: Negative.',
    provisional_diagnosis: 'Patellar tendinopathy (Jumper\'s Knee) - Subacute phase',
    treatment_plan: '1. Isometric quadriceps holds at 60° knee flexion (5x45s)\n2. Eccentric decline board squats (3x12)\n3. Shockwave therapy on lower patellar pole\n4. Heavy slow resistance (HSR) protocol progression'
  });

  // S&C State
  const [sncData, setSncData] = useState({
    session_focus: 'Lower Body Unilateral Power & Landing Mechanics',
    rpe_score: 8,
    warmup: 'Dynamic hips 90/90, glute bridges, ankle dorsiflexion rocks (10 mins)',
    exercises: '1. Trap Bar Deadlift: 3x5 @ 120kg\n2. Single-Leg Box Jump & Stick: 4x3 each side\n3. Lateral Bound to Deceleration: 3x4 each side\n4. Nordics: 3x5 controlled eccentrics',
    recovery: 'Foam rolling adductors & quads, contrast water therapy recommended'
  });

  // Biomechanics State
  const [biomechData, setBiomechData] = useState({
    test_type: '3D High-Speed Running Gait & Force Plate CMJ',
    contact_time: '182 ms (Left) vs 210 ms (Right)',
    flight_time: '560 ms',
    asymmetry_index: '8.4% right leg overload',
    recommendations: 'Focus on left foot strike rate and stiffening ankle springs during mid-stance'
  });

  const athlete = DEMO_ATHLETES.find(a => a.id === selectedAthleteId) || DEMO_ATHLETES[0];

  const handleSaveReport = async () => {
    if (isSupabaseConfigured) {
      try {
        if (activeTab === 'physio') {
          await supabase.from('physio_session_reports').insert([{
            athlete_id: athlete.id,
            chief_complaints: { text: soapData.chief_complaint },
            vas_score: soapData.vas_score,
            pain_type: soapData.pain_type,
            past_medical_history: soapData.past_history,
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

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h1 className="text-xl font-extrabold text-slate-900 tracking-tight flex items-center gap-2">
            <Stethoscope className="w-5 h-5 text-blue-600" />
            Specialist Clinical Workspace & Assessment
          </h1>
          <p className="text-2xs text-slate-500 mt-0.5">
            Conduct multi-disciplinary clinical evaluations, record SOAP notes, and file sports science reports
          </p>
        </div>

        <div className="flex items-center gap-3">
          {savedSuccess && (
            <span className="px-3 py-1 bg-emerald-100 text-emerald-800 text-xs font-bold rounded-lg flex items-center gap-1 animate-in fade-in duration-200">
              <CheckCircle className="w-3.5 h-3.5" /> Clinical Report Saved!
            </span>
          )}
          <button
            onClick={handleSaveReport}
            className="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold shadow-sm transition flex items-center gap-1.5"
          >
            <Save className="w-4 h-4" />
            Save Clinical Report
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
            {DEMO_ATHLETES.map(a => (
              <option key={a.id} value={a.id}>{a.full_name} ({a.athlete_uid} • {a.sport_type})</option>
            ))}
          </select>
        </div>

        <div className="flex items-center gap-4 text-xs text-slate-600">
          <div><span className="text-slate-400">Sport:</span> <strong className="text-slate-800">{athlete.sport_type}</strong></div>
          <div><span className="text-slate-400">Category:</span> <span className="font-semibold px-2 py-0.5 bg-blue-50 text-blue-700 rounded-full text-3xs">{athlete.category}</span></div>
          <div><span className="text-slate-400">Dominant Side:</span> <strong className="text-slate-800">{athlete.dominant_side || 'Right'}</strong></div>
        </div>
      </div>

      {/* Clinical Assessment Tabs */}
      <div className="flex gap-2 border-b border-slate-200 pb-2">
        <button
          onClick={() => setActiveTab('physio')}
          className={`px-4 py-2 rounded-xl text-xs font-bold flex items-center gap-2 transition ${
            activeTab === 'physio'
              ? 'bg-blue-600 text-white shadow-sm'
              : 'text-slate-600 hover:bg-slate-100'
          }`}
        >
          <Activity className="w-4 h-4" />
          Physiotherapy & Rehabilitation (SOAP)
        </button>

        <button
          onClick={() => setActiveTab('snc')}
          className={`px-4 py-2 rounded-xl text-xs font-bold flex items-center gap-2 transition ${
            activeTab === 'snc'
              ? 'bg-blue-600 text-white shadow-sm'
              : 'text-slate-600 hover:bg-slate-100'
          }`}
        >
          <Zap className="w-4 h-4" />
          Strength & Conditioning (S&C)
        </button>

        <button
          onClick={() => setActiveTab('biomech')}
          className={`px-4 py-2 rounded-xl text-xs font-bold flex items-center gap-2 transition ${
            activeTab === 'biomech'
              ? 'bg-blue-600 text-white shadow-sm'
              : 'text-slate-600 hover:bg-slate-100'
          }`}
        >
          <Sliders className="w-4 h-4" />
          Biomechanics & Motion Analysis
        </button>
      </div>

      {/* PHYSIOTHERAPY SOAP FORM */}
      {activeTab === 'physio' && (
        <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
          {/* Subjective Section */}
          <div className="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs space-y-4">
            <h3 className="text-sm font-bold text-slate-900 border-b border-slate-100 pb-2 flex items-center gap-2">
              <span className="w-6 h-6 rounded-lg bg-blue-100 text-blue-700 flex items-center justify-center text-xs font-black">S</span>
              Subjective Assessment
            </h3>

            <div>
              <label className="block text-2xs font-semibold text-slate-600 mb-1">Chief Complaints</label>
              <textarea
                rows={2}
                value={soapData.chief_complaint}
                onChange={(e) => setSoapData({ ...soapData, chief_complaint: e.target.value })}
                className="w-full px-3 py-2 text-xs border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:outline-none"
              />
            </div>

            <div className="grid grid-cols-2 gap-3">
              <div>
                <label className="block text-2xs font-semibold text-slate-600 mb-1">Pain VAS Score (0 - 10): <strong className="text-blue-600">{soapData.vas_score}</strong></label>
                <input
                  type="range"
                  min="0"
                  max="10"
                  value={soapData.vas_score}
                  onChange={(e) => setSoapData({ ...soapData, vas_score: Number(e.target.value) })}
                  className="w-full accent-blue-600"
                />
              </div>

              <div>
                <label className="block text-2xs font-semibold text-slate-600 mb-1">Pain Nature / Type</label>
                <input
                  type="text"
                  value={soapData.pain_type}
                  onChange={(e) => setSoapData({ ...soapData, pain_type: e.target.value })}
                  className="w-full px-3 py-2 text-xs border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:outline-none"
                />
              </div>
            </div>

            <div>
              <label className="block text-2xs font-semibold text-slate-600 mb-1">Past Medical / Surgical History</label>
              <textarea
                rows={2}
                value={soapData.past_history}
                onChange={(e) => setSoapData({ ...soapData, past_history: e.target.value })}
                className="w-full px-3 py-2 text-xs border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:outline-none"
              />
            </div>
          </div>

          {/* Objective Section */}
          <div className="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs space-y-4">
            <h3 className="text-sm font-bold text-slate-900 border-b border-slate-100 pb-2 flex items-center gap-2">
              <span className="w-6 h-6 rounded-lg bg-emerald-100 text-emerald-700 flex items-center justify-center text-xs font-black">O</span>
              Objective Examination
            </h3>

            <div>
              <label className="block text-2xs font-semibold text-slate-600 mb-1">Range of Motion (ROM)</label>
              <textarea
                rows={2}
                value={soapData.rom_findings}
                onChange={(e) => setSoapData({ ...soapData, rom_findings: e.target.value })}
                className="w-full px-3 py-2 text-xs border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:outline-none font-mono"
              />
            </div>

            <div>
              <label className="block text-2xs font-semibold text-slate-600 mb-1">Manual Muscle Testing (MMT)</label>
              <textarea
                rows={2}
                value={soapData.mmt_findings}
                onChange={(e) => setSoapData({ ...soapData, mmt_findings: e.target.value })}
                className="w-full px-3 py-2 text-xs border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:outline-none font-mono"
              />
            </div>

            <div>
              <label className="block text-2xs font-semibold text-slate-600 mb-1">Special Orthopedic Tests</label>
              <input
                type="text"
                value={soapData.special_tests}
                onChange={(e) => setSoapData({ ...soapData, special_tests: e.target.value })}
                className="w-full px-3 py-2 text-xs border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:outline-none"
              />
            </div>
          </div>

          {/* Assessment Section */}
          <div className="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs space-y-3">
            <h3 className="text-sm font-bold text-slate-900 border-b border-slate-100 pb-2 flex items-center gap-2">
              <span className="w-6 h-6 rounded-lg bg-amber-100 text-amber-700 flex items-center justify-center text-xs font-black">A</span>
              Provisional Assessment & Diagnosis
            </h3>

            <div>
              <label className="block text-2xs font-semibold text-slate-600 mb-1">Clinical Diagnosis</label>
              <input
                type="text"
                value={soapData.provisional_diagnosis}
                onChange={(e) => setSoapData({ ...soapData, provisional_diagnosis: e.target.value })}
                className="w-full px-3 py-2 text-xs font-bold text-slate-900 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:outline-none"
              />
            </div>
          </div>

          {/* Plan Section */}
          <div className="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs space-y-3">
            <h3 className="text-sm font-bold text-slate-900 border-b border-slate-100 pb-2 flex items-center gap-2">
              <span className="w-6 h-6 rounded-lg bg-purple-100 text-purple-700 flex items-center justify-center text-xs font-black">P</span>
              Treatment & Rehabilitation Plan
            </h3>

            <div>
              <label className="block text-2xs font-semibold text-slate-600 mb-1">Prescribed Protocols & Exercises</label>
              <textarea
                rows={4}
                value={soapData.treatment_plan}
                onChange={(e) => setSoapData({ ...soapData, treatment_plan: e.target.value })}
                className="w-full px-3 py-2 text-xs border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:outline-none font-mono"
              />
            </div>
          </div>
        </div>
      )}

      {/* S&C MODULE */}
      {activeTab === 'snc' && (
        <div className="bg-white rounded-2xl border border-slate-200/80 p-6 shadow-2xs space-y-4">
          <h3 className="text-sm font-bold text-slate-900 border-b border-slate-100 pb-2 flex items-center gap-2">
            <Zap className="w-4 h-4 text-amber-500" />
            Strength & Conditioning Session Logger
          </h3>

          <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <label className="block text-2xs font-semibold text-slate-600 mb-1">Session Focus</label>
              <input
                type="text"
                value={sncData.session_focus}
                onChange={(e) => setSncData({ ...sncData, session_focus: e.target.value })}
                className="w-full px-3 py-2 text-xs border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:outline-none"
              />
            </div>

            <div>
              <label className="block text-2xs font-semibold text-slate-600 mb-1">RPE Intensity Score (1 - 10): <strong>{sncData.rpe_score}</strong></label>
              <input
                type="range"
                min="1"
                max="10"
                value={sncData.rpe_score}
                onChange={(e) => setSncData({ ...sncData, rpe_score: Number(e.target.value) })}
                className="w-full accent-amber-500"
              />
            </div>
          </div>

          <div>
            <label className="block text-2xs font-semibold text-slate-600 mb-1">Mobility & Warmup</label>
            <input
              type="text"
              value={sncData.warmup}
              onChange={(e) => setSncData({ ...sncData, warmup: e.target.value })}
              className="w-full px-3 py-2 text-xs border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:outline-none"
            />
          </div>

          <div>
            <label className="block text-2xs font-semibold text-slate-600 mb-1">Prescribed Work Sets & Loads</label>
            <textarea
              rows={4}
              value={sncData.exercises}
              onChange={(e) => setSncData({ ...sncData, exercises: e.target.value })}
              className="w-full px-3 py-2 text-xs font-mono border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:outline-none"
            />
          </div>

          <div>
            <label className="block text-2xs font-semibold text-slate-600 mb-1">Recovery & Cool-Down</label>
            <input
              type="text"
              value={sncData.recovery}
              onChange={(e) => setSncData({ ...sncData, recovery: e.target.value })}
              className="w-full px-3 py-2 text-xs border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:outline-none"
            />
          </div>
        </div>
      )}

      {/* BIOMECHANICS MODULE */}
      {activeTab === 'biomech' && (
        <div className="bg-white rounded-2xl border border-slate-200/80 p-6 shadow-2xs space-y-4">
          <h3 className="text-sm font-bold text-slate-900 border-b border-slate-100 pb-2 flex items-center gap-2">
            <Sliders className="w-4 h-4 text-purple-600" />
            3D Biomechanical & Force Plate Motion Analysis
          </h3>

          <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div className="p-4 bg-slate-50 rounded-xl border border-slate-200">
              <span className="text-3xs uppercase tracking-wider font-bold text-slate-400">Ground Contact Time</span>
              <p className="text-base font-bold text-slate-900 mt-1">{biomechData.contact_time}</p>
            </div>

            <div className="p-4 bg-slate-50 rounded-xl border border-slate-200">
              <span className="text-3xs uppercase tracking-wider font-bold text-slate-400">CMJ Flight Time</span>
              <p className="text-base font-bold text-slate-900 mt-1">{biomechData.flight_time}</p>
            </div>

            <div className="p-4 bg-amber-50 rounded-xl border border-amber-200">
              <span className="text-3xs uppercase tracking-wider font-bold text-amber-700">Limb Asymmetry Index</span>
              <p className="text-base font-bold text-amber-900 mt-1">{biomechData.asymmetry_index}</p>
            </div>
          </div>

          <div>
            <label className="block text-2xs font-semibold text-slate-600 mb-1">Kinematic Analysis & Correctives</label>
            <textarea
              rows={3}
              value={biomechData.recommendations}
              onChange={(e) => setBiomechData({ ...biomechData, recommendations: e.target.value })}
              className="w-full px-3 py-2 text-xs border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:outline-none"
            />
          </div>
        </div>
      )}
    </div>
  );
};
