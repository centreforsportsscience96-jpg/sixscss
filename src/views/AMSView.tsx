import React, { useState } from 'react';
import { useAuth } from '../context/AuthContext';
import {
  Activity,
  HeartPulse,
  Flame,
  Award,
  Search,
  Filter,
  CheckCircle2,
  AlertTriangle,
  TrendingUp,
  Download,
  Building2
} from 'lucide-react';

interface AMSAthlete {
  id: number;
  athlete_code: string;
  name: string;
  sport: string;
  age: number;
  readiness_score: number; // 0 - 100
  acute_chronic_workload_ratio: number; // ACWR e.g. 1.15
  wellness_rating: number; // 1 - 10
  injury_risk: 'Low' | 'Moderate' | 'High';
  last_assessment: string;
  cmj_height_cm: number;
  asymmetry_pct: number;
  clearance_status: 'Full Training' | 'Modified Drills' | 'Restricted Rehab';
}

const DEMO_AMS_ATHLETES: AMSAthlete[] = [];

export const AMSView: React.FC = () => {
  const { activeBranch } = useAuth();
  const [activeTab, setActiveTab] = useState<'monitoring' | 'biometrics' | 'clearance' | 'benchmarks'>('monitoring');
  const [athletes] = useState<AMSAthlete[]>(DEMO_AMS_ATHLETES);
  const [search, setSearch] = useState('');
  const [selectedSport, setSelectedSport] = useState<string>('All');

  const avgReadiness = athletes.length > 0 
    ? (athletes.reduce((s, a) => s + a.readiness_score, 0) / athletes.length).toFixed(1) + '%' 
    : '0.0%';
  const highFatigueCount = athletes.filter(a => a.acute_chronic_workload_ratio > 1.5).length;
  const modifiedCount = athletes.filter(a => a.clearance_status === 'Modified Drills').length;
  const fullClearedCount = athletes.filter(a => a.clearance_status === 'Full Training').length;

  const filtered = athletes.filter((a) => {
    const matchesSearch =
      a.name.toLowerCase().includes(search.toLowerCase()) ||
      a.athlete_code.toLowerCase().includes(search.toLowerCase());
    const matchesSport = selectedSport === 'All' || a.sport.toLowerCase().includes(selectedSport.toLowerCase());
    return matchesSearch && matchesSport;
  });

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="bg-white rounded-2xl border border-slate-200/80 p-6 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
          <div className="flex items-center gap-2">
            <span className="p-2 bg-blue-50 text-blue-600 rounded-xl">
              <Activity className="w-5 h-5" />
            </span>
            <div>
              <h1 className="text-xl font-black text-slate-800 tracking-tight">Athlete Monitoring System (AMS)</h1>
              <p className="text-xs text-slate-500 mt-0.5">
                High-performance physiological telemetry, acute:chronic workload ratios, injury asymmetry risk flags
              </p>
            </div>
          </div>
        </div>

        <button
          onClick={() => alert('Exporting AMS Telemetry Dataset...')}
          className="px-4 py-2.5 rounded-xl border border-slate-200 text-xs font-bold text-slate-700 hover:bg-slate-50 transition flex items-center gap-2"
        >
          <Download className="w-4 h-4 text-slate-500" />
          Export Telemetry Report
        </button>
      </div>

      {/* KPI Cards */}
      <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs flex items-center justify-between">
          <div>
            <p className="text-3xs uppercase font-bold text-slate-400 tracking-wider">Squad Avg Readiness</p>
            <p className="text-2xl font-black text-blue-600 mt-1">{avgReadiness}</p>
            <p className="text-2xs text-slate-500 mt-0.5">Optimal training state</p>
          </div>
          <div className="w-10 h-10 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center">
            <HeartPulse className="w-5 h-5" />
          </div>
        </div>

        <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs flex items-center justify-between">
          <div>
            <p className="text-3xs uppercase font-bold text-slate-400 tracking-wider">High Fatigue Spike</p>
            <p className="text-2xl font-black text-red-600 mt-1">{highFatigueCount} Athletes</p>
            <p className="text-2xs text-red-500 font-semibold mt-0.5">ACWR &gt; 1.5 danger zone</p>
          </div>
          <div className="w-10 h-10 rounded-xl bg-red-50 text-red-600 flex items-center justify-center">
            <Flame className="w-5 h-5" />
          </div>
        </div>

        <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs flex items-center justify-between">
          <div>
            <p className="text-3xs uppercase font-bold text-slate-400 tracking-wider">Modified Drills</p>
            <p className="text-2xl font-black text-amber-600 mt-1">{modifiedCount} Athletes</p>
            <p className="text-2xs text-amber-600 font-semibold mt-0.5">Under rehab protocol</p>
          </div>
          <div className="w-10 h-10 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center">
            <AlertTriangle className="w-5 h-5" />
          </div>
        </div>

        <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs flex items-center justify-between">
          <div>
            <p className="text-3xs uppercase font-bold text-slate-400 tracking-wider">Full Training Cleared</p>
            <p className="text-2xl font-black text-emerald-600 mt-1">{fullClearedCount} Athletes</p>
            <p className="text-2xs text-emerald-600 font-semibold mt-0.5">Full match readiness</p>
          </div>
          <div className="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center">
            <Award className="w-5 h-5" />
          </div>
        </div>
      </div>

      {/* Tabs */}
      <div className="flex border-b border-slate-200 bg-white rounded-t-2xl px-4 pt-3 overflow-x-auto gap-2">
        <button
          onClick={() => setActiveTab('monitoring')}
          className={`px-4 py-2.5 text-xs font-bold border-b-2 transition flex items-center gap-2 ${
            activeTab === 'monitoring'
              ? 'border-blue-600 text-blue-600'
              : 'border-transparent text-slate-500 hover:text-slate-800'
          }`}
        >
          <Activity className="w-4 h-4" />
          <span>Workload & Readiness Matrix</span>
        </button>

        <button
          onClick={() => setActiveTab('biometrics')}
          className={`px-4 py-2.5 text-xs font-bold border-b-2 transition flex items-center gap-2 ${
            activeTab === 'biometrics'
              ? 'border-blue-600 text-blue-600'
              : 'border-transparent text-slate-500 hover:text-slate-800'
          }`}
        >
          <TrendingUp className="w-4 h-4" />
          <span>Biomechanical CMJ & Asymmetry</span>
        </button>

        <button
          onClick={() => setActiveTab('clearance')}
          className={`px-4 py-2.5 text-xs font-bold border-b-2 transition flex items-center gap-2 ${
            activeTab === 'clearance'
              ? 'border-blue-600 text-blue-600'
              : 'border-transparent text-slate-500 hover:text-slate-800'
          }`}
        >
          <CheckCircle2 className="w-4 h-4" />
          <span>Return to Play Clearances</span>
        </button>

        <button
          onClick={() => setActiveTab('benchmarks')}
          className={`px-4 py-2.5 text-xs font-bold border-b-2 transition flex items-center gap-2 ${
            activeTab === 'benchmarks'
              ? 'border-blue-600 text-blue-600'
              : 'border-transparent text-slate-500 hover:text-slate-800'
          }`}
        >
          <Award className="w-4 h-4" />
          <span>Elite Normative Benchmarks</span>
        </button>
      </div>

      {/* Tab 1: Workload & Readiness */}
      {activeTab === 'monitoring' && (
        <div className="bg-white rounded-b-2xl border border-t-0 border-slate-200/80 shadow-xs p-6 space-y-4">
          <div className="flex flex-col sm:flex-row items-center justify-between gap-3">
            <div className="relative w-full sm:w-80">
              <Search className="w-4 h-4 absolute left-3 top-3 text-slate-400" />
              <input
                type="text"
                placeholder="Search athlete name or code..."
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                className="w-full pl-9 pr-4 py-2 rounded-xl border border-slate-200 text-xs font-semibold focus:outline-none focus:ring-2 focus:ring-blue-500/20"
              />
            </div>

            <div className="flex items-center gap-2 w-full sm:w-auto">
              <Filter className="w-4 h-4 text-slate-400" />
              <select
                value={selectedSport}
                onChange={(e) => setSelectedSport(e.target.value)}
                className="px-3 py-2 border border-slate-200 rounded-xl text-xs font-bold text-slate-700 bg-white"
              >
                <option value="All">All Sports</option>
                <option value="Cricket">Cricket</option>
                <option value="Badminton">Badminton</option>
                <option value="Track">Track & Field</option>
                <option value="Swimming">Swimming</option>
              </select>
            </div>
          </div>

          <div className="overflow-x-auto">
            <table className="w-full text-left text-xs border-collapse">
              <thead>
                <tr className="bg-slate-50 text-slate-500 font-bold border-b border-slate-200">
                  <th className="py-3 px-4">Athlete</th>
                  <th className="py-3 px-4">Sport / Discipline</th>
                  <th className="py-3 px-4">Readiness Index</th>
                  <th className="py-3 px-4">ACWR</th>
                  <th className="py-3 px-4">Wellness (1-10)</th>
                  <th className="py-3 px-4">Injury Risk</th>
                  <th className="py-3 px-4">Medical Clearance</th>
                  <th className="py-3 px-4">Last Tested</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {filtered.length === 0 ? (
                  <tr>
                    <td colSpan={8} className="py-8 text-center text-slate-400">
                      <Activity className="w-8 h-8 mx-auto mb-2 opacity-40" />
                      <p className="font-semibold text-xs">No athlete monitoring telemetry records available</p>
                    </td>
                  </tr>
                ) : (
                  filtered.map((a) => (
                    <tr key={a.id} className="hover:bg-slate-50/60 transition">
                      <td className="py-3 px-4">
                        <p className="font-bold text-slate-800">{a.name}</p>
                        <p className="text-3xs font-mono text-slate-400">{a.athlete_code}</p>
                      </td>
                      <td className="py-3 px-4 text-slate-700 font-semibold">{a.sport}</td>
                      <td className="py-3 px-4">
                        <div className="flex items-center gap-2">
                          <span className="font-black text-slate-800">{a.readiness_score}%</span>
                          <div className="w-16 h-2 rounded-full bg-slate-100 overflow-hidden">
                            <div
                              className={`h-full ${
                                a.readiness_score >= 80
                                  ? 'bg-emerald-500'
                                  : a.readiness_score >= 60
                                  ? 'bg-amber-500'
                                  : 'bg-red-500'
                              }`}
                              style={{ width: `${a.readiness_score}%` }}
                            ></div>
                          </div>
                        </div>
                      </td>
                      <td className="py-3 px-4 font-black">
                        <span
                          className={
                            a.acute_chronic_workload_ratio > 1.5
                              ? 'text-red-600'
                              : a.acute_chronic_workload_ratio >= 1.3
                              ? 'text-amber-600'
                              : 'text-emerald-600'
                          }
                        >
                          {a.acute_chronic_workload_ratio}
                        </span>
                      </td>
                      <td className="py-3 px-4 font-semibold text-slate-700">{a.wellness_rating} / 10</td>
                      <td className="py-3 px-4">
                        <span
                          className={`px-2 py-0.5 rounded-full text-3xs font-black uppercase ${
                            a.injury_risk === 'High'
                              ? 'bg-red-100 text-red-700'
                              : a.injury_risk === 'Moderate'
                              ? 'bg-amber-100 text-amber-700'
                              : 'bg-emerald-100 text-emerald-700'
                          }`}
                        >
                          {a.injury_risk}
                        </span>
                      </td>
                      <td className="py-3 px-4 font-semibold text-slate-800">{a.clearance_status}</td>
                      <td className="py-3 px-4 text-slate-400 font-mono text-3xs">{a.last_assessment}</td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {/* Tab 2: Biometrics */}
      {activeTab === 'biometrics' && (
        <div className="bg-white rounded-b-2xl border border-t-0 border-slate-200/80 shadow-xs p-6 space-y-4">
          <h3 className="text-sm font-bold text-slate-800">Biomechanical Force Plate & Asymmetry Assessment</h3>
          {athletes.length === 0 ? (
            <div className="p-8 text-center bg-slate-50/50 rounded-xl border border-dashed border-slate-200">
              <TrendingUp className="w-8 h-8 text-slate-300 mx-auto mb-2" />
              <p className="text-xs font-semibold text-slate-500">No biomechanical force plate data logged</p>
            </div>
          ) : (
            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              {athletes.map((a) => (
                <div key={a.id} className="p-4 rounded-xl border border-slate-200/70 bg-slate-50/50 space-y-3">
                  <div className="flex items-center justify-between">
                    <div>
                      <h4 className="text-xs font-bold text-slate-800">{a.name}</h4>
                      <p className="text-2xs text-slate-500">{a.sport}</p>
                    </div>
                    <span className="font-mono text-3xs font-bold text-slate-500">{a.athlete_code}</span>
                  </div>

                  <div className="grid grid-cols-2 gap-2 text-2xs pt-2 border-t border-slate-200">
                    <div className="p-2.5 bg-white rounded-lg border border-slate-200">
                      <p className="text-slate-400 font-bold uppercase text-3xs">CMJ Jump Height</p>
                      <p className="text-base font-black text-blue-600 mt-0.5">{a.cmj_height_cm} cm</p>
                    </div>
                    <div className="p-2.5 bg-white rounded-lg border border-slate-200">
                      <p className="text-slate-400 font-bold uppercase text-3xs">Left/Right Asymmetry</p>
                      <p className={`text-base font-black mt-0.5 ${a.asymmetry_pct > 10 ? 'text-red-600' : 'text-emerald-600'}`}>
                        {a.asymmetry_pct}%
                      </p>
                    </div>
                  </div>
                </div>
              ))}
            </div>
          )}
        </div>
      )}

      {/* Tab 3: Return to Play Clearance */}
      {activeTab === 'clearance' && (
        <div className="bg-white rounded-b-2xl border border-t-0 border-slate-200/80 shadow-xs p-6 space-y-4">
          <h3 className="text-sm font-bold text-slate-800">Multidisciplinary Medical Clearances</h3>
          {athletes.length === 0 ? (
            <div className="p-8 text-center bg-slate-50/50 rounded-xl border border-dashed border-slate-200">
              <CheckCircle2 className="w-8 h-8 text-slate-300 mx-auto mb-2" />
              <p className="text-xs font-semibold text-slate-500">No medical clearance records pending</p>
            </div>
          ) : (
            <div className="space-y-3">
              {athletes.map((a) => (
                <div key={a.id} className="p-4 rounded-xl border border-slate-200/70 flex items-center justify-between">
                  <div>
                    <h4 className="text-xs font-bold text-slate-800">{a.name} ({a.sport})</h4>
                    <p className="text-2xs text-slate-500">
                      Status: <b className="text-slate-800">{a.clearance_status}</b> · Signed by Dr. Sarah Jenkins (Physiotherapy HOD)
                    </p>
                  </div>
                  <button
                    onClick={() => alert(`Medical clearance protocol opened for ${a.name}`)}
                    className="px-3 py-1.5 rounded-lg border border-slate-200 text-xs font-bold text-slate-700 hover:bg-slate-50"
                  >
                    Review Clearance
                  </button>
                </div>
              ))}
            </div>
          )}
        </div>
      )}

      {/* Tab 4: Benchmarks */}
      {activeTab === 'benchmarks' && (
        <div className="bg-white rounded-b-2xl border border-t-0 border-slate-200/80 shadow-xs p-6 space-y-4">
          <h3 className="text-sm font-bold text-slate-800">Normative Elite Threshold Standards</h3>
          <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
            {[
              { sport: 'Cricket (Fast Bowler)', cmj: '&gt; 50 cm', asymmetry: '&lt; 8%', acwr: '0.8 - 1.3' },
              { sport: 'Badminton (Singles)', cmj: '&gt; 42 cm', asymmetry: '&lt; 6%', acwr: '0.8 - 1.25' },
              { sport: 'Track & Field (Sprint)', cmj: '&gt; 55 cm', asymmetry: '&lt; 5%', acwr: '0.8 - 1.3' },
            ].map((bm, i) => (
              <div key={i} className="p-4 rounded-xl border border-slate-200/70 bg-slate-50/50 space-y-2">
                <h4 className="text-xs font-bold text-slate-800">{bm.sport}</h4>
                <div className="text-2xs text-slate-600 space-y-1">
                  <p>Target CMJ: <b>{bm.cmj}</b></p>
                  <p>Max Asymmetry: <b>{bm.asymmetry}</b></p>
                  <p>Safe ACWR Sweetspot: <b>{bm.acwr}</b></p>
                </div>
              </div>
            ))}
          </div>
        </div>
      )}
    </div>
  );
};

