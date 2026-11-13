import React, { useState } from 'react';
import { useAuth } from '../context/AuthContext';
import { 
  Target, 
  Users, 
  Activity, 
  CheckCircle, 
  AlertTriangle, 
  Calendar, 
  Dumbbell, 
  ShieldAlert, 
  Search, 
  Plus, 
  TrendingUp, 
  Heart, 
  Zap, 
  Award,
  X
} from 'lucide-react';
import { DEMO_ATHLETES, DEMO_SESSIONS } from '../lib/supabase';

interface SquadPlayer {
  id: number;
  name: string;
  sport: string;
  position: string;
  status: 'Fit to Train' | 'Modified Protocol' | 'Medical Hold';
  recentTest: string;
  physioStatus: string;
  lastSessionDate: string;
  hamstringAsymmetry: number; // percentage
  readinessScore: number; // 1-100
}

const DEMO_SQUAD: SquadPlayer[] = [];

export interface CoachViewProps {
  initialTab?: 'squad' | 'load' | 'analytics' | 'register' | 'organizations';
}

export const CoachView: React.FC<CoachViewProps> = ({ initialTab = 'squad' }) => {
  const { user, role } = useAuth();
  const [squad, setSquad] = useState<SquadPlayer[]>(DEMO_SQUAD);
  const [activeTab, setActiveTab] = useState<'squad' | 'load' | 'analytics' | 'register' | 'organizations'>(initialTab);

  React.useEffect(() => {
    if (initialTab) {
      setActiveTab(initialTab);
    }
  }, [initialTab]);
  const [search, setSearch] = useState('');
  
  // Registration modal
  const [showRegisterModal, setShowRegisterModal] = useState(false);
  const [regForm, setRegForm] = useState({
    club_name: 'Karnataka State Cricket Academy',
    coach_name: 'Coach Ramesh',
    email: 'ramesh.coach@ksca.cricket',
    phone: '+91 98888 11111',
    sport: 'Cricket',
    squad_size: '18'
  });

  const filteredSquad = squad.filter(p =>
    p.name.toLowerCase().includes(search.toLowerCase()) ||
    p.sport.toLowerCase().includes(search.toLowerCase()) ||
    p.position.toLowerCase().includes(search.toLowerCase())
  );

  const handleRegisterCoach = (e: React.FormEvent) => {
    e.preventDefault();
    alert(`Team & Coach registration submitted for "${regForm.club_name}". Frontdesk will activate squad profile.`);
    setShowRegisterModal(false);
  };

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
        <div>
          <div className="flex items-center gap-2">
            <Target className="w-6 h-6 text-sky-600" />
            <h2 className="text-xl font-extrabold text-slate-900 tracking-tight">Coach & Squad Performance Portal</h2>
          </div>
          <p className="text-2xs text-slate-500 mt-0.5">
            Monitor player availability, medical injury clearance, bilateral force asymmetry, and high-performance readiness
          </p>
        </div>

        <button
          onClick={() => setShowRegisterModal(true)}
          className="px-4 py-2 bg-sky-600 hover:bg-sky-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-1.5 shadow-sm"
        >
          <Award className="w-4 h-4" /> Register Team / Academy
        </button>
      </div>

      {/* KPI Overview */}
      <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs">
          <div className="flex items-center justify-between">
            <span className="text-2xs font-bold uppercase tracking-wider text-slate-500">Fit to Train</span>
            <div className="w-8 h-8 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center font-bold">
              <CheckCircle className="w-4 h-4" />
            </div>
          </div>
          <p className="text-2xl font-black text-emerald-600 mt-2">
            {squad.filter(p => p.status === 'Fit to Train').length} Players
          </p>
          <p className="text-3xs text-slate-400 mt-1">Full intensity clearance for drills</p>
        </div>

        <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs">
          <div className="flex items-center justify-between">
            <span className="text-2xs font-bold uppercase tracking-wider text-slate-500">Modified Protocols</span>
            <div className="w-8 h-8 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center font-bold">
              <Activity className="w-4 h-4" />
            </div>
          </div>
          <p className="text-2xl font-black text-amber-600 mt-2">
            {squad.filter(p => p.status === 'Modified Protocol').length} Players
          </p>
          <p className="text-3xs text-slate-400 mt-1">Load restricted / Return-to-play phase</p>
        </div>

        <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs">
          <div className="flex items-center justify-between">
            <span className="text-2xs font-bold uppercase tracking-wider text-slate-500">Medical Hold</span>
            <div className="w-8 h-8 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center font-bold">
              <ShieldAlert className="w-4 h-4" />
            </div>
          </div>
          <p className="text-2xl font-black text-rose-600 mt-2">
            {squad.filter(p => p.status === 'Medical Hold').length} Players
          </p>
          <p className="text-3xs text-slate-400 mt-1">Under physician evaluation</p>
        </div>
      </div>

      {/* Tabs */}
      <div className="flex flex-wrap gap-2 border-b border-slate-200 pb-3">
        <button
          onClick={() => setActiveTab('squad')}
          className={`px-4 py-2.5 rounded-xl text-xs font-bold transition flex items-center gap-2 ${
            activeTab === 'squad'
              ? 'bg-sky-600 text-white shadow-sm'
              : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
          }`}
        >
          <Users className="w-4 h-4" />
          Squad Medical Clearance ({squad.length})
        </button>

        <button
          onClick={() => setActiveTab('analytics')}
          className={`px-4 py-2.5 rounded-xl text-xs font-bold transition flex items-center gap-2 ${
            activeTab === 'analytics'
              ? 'bg-sky-600 text-white shadow-sm'
              : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
          }`}
        >
          <TrendingUp className="w-4 h-4" />
          Injury Risk & Asymmetry Profile
        </button>

        <button
          onClick={() => setActiveTab('organizations')}
          className={`px-4 py-2.5 rounded-xl text-xs font-bold transition flex items-center gap-2 ${
            activeTab === 'organizations'
              ? 'bg-sky-600 text-white shadow-sm'
              : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
          }`}
        >
          <Award className="w-4 h-4" />
          Organizations & Colleges Directory (super_admin_coach_colleges.php)
        </button>
      </div>

      {/* ------------------------------------------------------------- */}
      {/* TAB 1: SQUAD MEDICAL CLEARANCE */}
      {/* ------------------------------------------------------------- */}
      {activeTab === 'squad' && (
        <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
          <div className="p-4 border-b border-slate-100 flex flex-col sm:flex-row items-center justify-between gap-3">
            <h3 className="font-extrabold text-slate-900 text-sm">Squad Injury & Performance Status</h3>
            <div className="relative w-full sm:w-64">
              <Search className="w-4 h-4 text-slate-400 absolute left-3 top-2.5" />
              <input
                type="text"
                placeholder="Search squad player..."
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                className="w-full text-xs pl-9 pr-3 py-1.5 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-sky-500 outline-none"
              />
            </div>
          </div>

          <table className="w-full text-left text-xs">
            <thead className="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200">
              <tr>
                <th className="px-5 py-3.5">Player</th>
                <th className="px-5 py-3.5">Sport / Position</th>
                <th className="px-5 py-3.5">Training Clearance</th>
                <th className="px-5 py-3.5">Readiness</th>
                <th className="px-5 py-3.5">Recent Functional Test</th>
                <th className="px-5 py-3.5">Physiotherapy Clinical Advice</th>
                <th className="px-5 py-3.5 text-right">Last Session</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {filteredSquad.length === 0 ? (
                <tr>
                  <td colSpan={7} className="px-5 py-8 text-center text-slate-400">
                    <Users className="w-8 h-8 mx-auto mb-2 opacity-40" />
                    <p className="font-semibold text-xs">No squad players found</p>
                  </td>
                </tr>
              ) : (
                filteredSquad.map(player => (
                  <tr key={player.id} className="hover:bg-slate-50/50">
                    <td className="px-5 py-3.5 font-bold text-slate-900">{player.name}</td>
                    <td className="px-5 py-3.5 text-slate-600">{player.sport} • {player.position}</td>
                    <td className="px-5 py-3.5">
                      <span className={`px-2.5 py-1 rounded-lg text-3xs font-extrabold ${
                        player.status === 'Fit to Train' ? 'bg-emerald-100 text-emerald-800' :
                        player.status === 'Modified Protocol' ? 'bg-amber-100 text-amber-800' :
                        'bg-rose-100 text-rose-800'
                      }`}>
                        {player.status}
                      </span>
                    </td>
                    <td className="px-5 py-3.5 font-mono font-bold">
                      <span className={player.readinessScore > 80 ? 'text-emerald-600' : player.readinessScore > 60 ? 'text-amber-600' : 'text-rose-600'}>
                        {player.readinessScore}%
                      </span>
                    </td>
                    <td className="px-5 py-3.5 font-mono text-slate-700">{player.recentTest}</td>
                    <td className="px-5 py-3.5 text-slate-600 max-w-xs">{player.physioStatus}</td>
                    <td className="px-5 py-3.5 text-right font-mono text-slate-500">{player.lastSessionDate}</td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* TAB 2: ASYMMETRY PROFILE */}
      {/* ------------------------------------------------------------- */}
      {activeTab === 'analytics' && (
        <div className="bg-white p-6 rounded-2xl border border-slate-200/80 shadow-xs space-y-6">
          <div className="border-b border-slate-100 pb-3">
            <h3 className="font-extrabold text-sm text-slate-900">Bilateral Hamstring Strength Asymmetry & Injury Risk</h3>
            <p className="text-3xs text-slate-400">Asymmetry exceeding 10% between limbs is flagged for elevated hamstring strain risk</p>
          </div>

          {squad.length === 0 ? (
            <div className="p-8 text-center bg-slate-50/50 rounded-xl border border-dashed border-slate-200">
              <TrendingUp className="w-8 h-8 text-slate-300 mx-auto mb-2" />
              <p className="text-xs font-semibold text-slate-500">No squad asymmetry or strength profile data available</p>
            </div>
          ) : (
            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              {squad.map(player => (
                <div key={player.id} className="p-4 bg-slate-50 rounded-2xl border border-slate-200 space-y-2">
                  <div className="flex items-center justify-between">
                    <span className="font-bold text-slate-900 text-sm">{player.name}</span>
                    <span className={`px-2 py-0.5 rounded text-3xs font-extrabold ${
                      player.hamstringAsymmetry > 10 ? 'bg-rose-100 text-rose-800' : 'bg-emerald-100 text-emerald-800'
                    }`}>
                      {player.hamstringAsymmetry > 10 ? 'Risk Alert' : 'Normal'}
                    </span>
                  </div>
                  <div className="flex justify-between text-2xs font-semibold text-slate-500">
                    <span>Asymmetry Index</span>
                    <span className="font-mono font-bold text-slate-800">{player.hamstringAsymmetry}%</span>
                  </div>
                  <div className="w-full bg-slate-200 h-2 rounded-full overflow-hidden">
                    <div
                      className={`h-full rounded-full ${player.hamstringAsymmetry > 10 ? 'bg-rose-500' : 'bg-emerald-500'}`}
                      style={{ width: `${Math.min(player.hamstringAsymmetry * 5, 100)}%` }}
                    />
                  </div>
                  <p className="text-3xs text-slate-400">
                    {player.hamstringAsymmetry > 10
                      ? 'Target unilateral eccentrics and single-leg Romanian deadlifts.'
                      : 'Bilateral strength balance within high-performance threshold.'}
                  </p>
                </div>
              ))}
            </div>
          )}
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* TAB 3: ORGANIZATIONS & COLLEGES DIRECTORY (Legacy super_admin_coach_colleges.php) */}
      {/* ------------------------------------------------------------- */}
      {activeTab === 'organizations' && (
        <div className="space-y-6">
          <div className="bg-white p-6 rounded-2xl border border-slate-200/80 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div>
              <h3 className="font-extrabold text-slate-900 text-sm flex items-center gap-2">
                <Award className="w-4 h-4 text-sky-600" />
                Affiliated Academies, Coaches & Colleges Directory
              </h3>
              <p className="text-3xs text-slate-500 mt-1">
                Executive directory of partner academies, college delegations, and external head coaches (matching legacy super_admin_coach_colleges.php).
              </p>
            </div>

            <button
              onClick={() => setShowRegisterModal(true)}
              className="px-4 py-2 bg-sky-600 hover:bg-sky-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-1.5 shadow-sm"
            >
              <Plus className="w-3.5 h-3.5" />
              Register New Organization / Academy
            </button>
          </div>

          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs space-y-3">
              <div className="flex items-start justify-between">
                <div className="p-2 bg-sky-50 text-sky-600 rounded-xl">
                  <Target className="w-4 h-4" />
                </div>
                <span className="px-2 py-0.5 bg-emerald-50 text-emerald-700 border border-emerald-200 rounded-full text-3xs font-black uppercase">
                  Active Partner
                </span>
              </div>
              <div>
                <h4 className="font-bold text-xs text-slate-900">Karnataka State Cricket Academy</h4>
                <p className="text-3xs text-slate-500 mt-0.5">Head Coach: <strong>Coach Ramesh</strong></p>
              </div>
              <div className="pt-2 border-t border-slate-100 flex flex-col gap-1 text-3xs text-slate-600 font-mono">
                <span>🏏 Sport: Cricket • Squad Size: 18</span>
                <span>📞 +91 98888 11111</span>
                <span>✉️ ramesh.coach@ksca.cricket</span>
              </div>
            </div>

            <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs space-y-3">
              <div className="flex items-start justify-between">
                <div className="p-2 bg-indigo-50 text-indigo-600 rounded-xl">
                  <Dumbbell className="w-4 h-4" />
                </div>
                <span className="px-2 py-0.5 bg-emerald-50 text-emerald-700 border border-emerald-200 rounded-full text-3xs font-black uppercase">
                  Active Partner
                </span>
              </div>
              <div>
                <h4 className="font-bold text-xs text-slate-900">Bengaluru FC Youth Academy</h4>
                <p className="text-3xs text-slate-500 mt-0.5">Head Coach: <strong>Coach Sunil</strong></p>
              </div>
              <div className="pt-2 border-t border-slate-100 flex flex-col gap-1 text-3xs text-slate-600 font-mono">
                <span>⚽ Sport: Football • Squad Size: 24</span>
                <span>📞 +91 98450 22334</span>
                <span>✉️ academy@bengalurufc.com</span>
              </div>
            </div>

            <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs space-y-3">
              <div className="flex items-start justify-between">
                <div className="p-2 bg-amber-50 text-amber-600 rounded-xl">
                  <Award className="w-4 h-4" />
                </div>
                <span className="px-2 py-0.5 bg-blue-50 text-blue-700 border border-blue-200 rounded-full text-3xs font-black uppercase">
                  Govt Mou
                </span>
              </div>
              <div>
                <h4 className="font-bold text-xs text-slate-900">DYES High Performance Track & Field</h4>
                <p className="text-3xs text-slate-500 mt-0.5">Delegation Head: <strong>Chief Director DYES</strong></p>
              </div>
              <div className="pt-2 border-t border-slate-100 flex flex-col gap-1 text-3xs text-slate-600 font-mono">
                <span>🏃 Sport: Athletics • Squad Size: 14</span>
                <span>📞 080-22214567</span>
                <span>✉️ dyes.athletics@karnataka.gov.in</span>
              </div>
            </div>
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* MODAL: REGISTER TEAM / ACADEMY */}
      {/* ------------------------------------------------------------- */}
      {showRegisterModal && (
        <div className="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl space-y-4 animate-in zoom-in-95 duration-200">
            <div className="flex items-center justify-between border-b border-slate-100 pb-3">
              <h3 className="font-extrabold text-sm text-slate-900 flex items-center gap-2">
                <Award className="w-4 h-4 text-sky-600" />
                Register Team or Sports Academy
              </h3>
              <button onClick={() => setShowRegisterModal(false)} className="text-slate-400 hover:text-slate-600">
                <X className="w-5 h-5" />
              </button>
            </div>

            <form onSubmit={handleRegisterCoach} className="space-y-3 text-xs">
              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Club / Academy Name</label>
                <input
                  type="text"
                  required
                  value={regForm.club_name}
                  onChange={(e) => setRegForm({ ...regForm, club_name: e.target.value })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold"
                />
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Head Coach Name</label>
                  <input
                    type="text"
                    required
                    value={regForm.coach_name}
                    onChange={(e) => setRegForm({ ...regForm, coach_name: e.target.value })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold"
                  />
                </div>
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Sport</label>
                  <input
                    type="text"
                    required
                    value={regForm.sport}
                    onChange={(e) => setRegForm({ ...regForm, sport: e.target.value })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl"
                  />
                </div>
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Coach Phone</label>
                  <input
                    type="text"
                    required
                    value={regForm.phone}
                    onChange={(e) => setRegForm({ ...regForm, phone: e.target.value })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-mono"
                  />
                </div>
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Squad Size</label>
                  <input
                    type="number"
                    value={regForm.squad_size}
                    onChange={(e) => setRegForm({ ...regForm, squad_size: e.target.value })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold"
                  />
                </div>
              </div>

              <div className="flex justify-end gap-2 pt-2">
                <button
                  type="button"
                  onClick={() => setShowRegisterModal(false)}
                  className="px-4 py-2 bg-slate-100 text-slate-700 text-xs font-bold rounded-xl"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="px-4 py-2 bg-sky-600 text-white text-xs font-bold rounded-xl hover:bg-sky-700 shadow-sm"
                >
                  Submit Registration
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
};
