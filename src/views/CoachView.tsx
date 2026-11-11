import React, { useState } from 'react';
import { useAuth } from '../context/AuthContext';
import { Target, Users, Activity, CheckCircle, AlertTriangle, Calendar, Dumbbell, ShieldAlert, Search } from 'lucide-react';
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
}

const DEMO_SQUAD: SquadPlayer[] = [
  { id: 1, name: 'Rohan Sharma', sport: 'Cricket', position: 'Fast Bowler', status: 'Modified Protocol', recentTest: 'Lumbar Spine ROM 70%', physioStatus: 'In Rehab - Lumbar Ext restricted', lastSessionDate: '2026-11-11' },
  { id: 2, name: 'Ananya Verma', sport: 'Badminton', position: 'Singles', status: 'Modified Protocol', recentTest: 'Jump Symmetry 82%', physioStatus: 'ACL Phase-3 Dynamic landing', lastSessionDate: '2026-11-11' },
  { id: 3, name: 'Karthik Raja', sport: 'Athletics', position: '100m Sprint', status: 'Fit to Train', recentTest: 'Hamstring Peak Torque 240Nm', physioStatus: 'Cleared for high-speed sprint', lastSessionDate: '2026-11-10' },
  { id: 4, name: 'Meera Nair', sport: 'Swimming', position: 'Freestyle', status: 'Fit to Train', recentTest: 'Shoulder Internal Rotation 65°', physioStatus: 'Cleared - maintain dry needling recovery', lastSessionDate: '2026-11-08' },
  { id: 5, name: 'Siddharth M.', sport: 'Tennis', position: 'Singles', status: 'Medical Hold', recentTest: 'Wrist Tendinopathy Grade-2', physioStatus: 'Under medical review - no racquet drills', lastSessionDate: '2026-11-05' }
];

export const CoachView: React.FC = () => {
  const { user, role } = useAuth();
  const [squad] = useState<SquadPlayer[]>(DEMO_SQUAD);
  const [search, setSearch] = useState('');

  const filteredSquad = squad.filter(p =>
    p.name.toLowerCase().includes(search.toLowerCase()) ||
    p.sport.toLowerCase().includes(search.toLowerCase())
  );

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
        <div>
          <div className="flex items-center gap-2">
            <Target className="w-6 h-6 text-sky-600" />
            <h2 className="text-xl font-bold text-slate-900">Coach & Squad Performance Portal</h2>
          </div>
          <p className="text-xs text-slate-500">
            Monitor player availability, medical injury clearance, S&C load, and clinical test outcomes.
          </p>
        </div>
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
          <p className="text-3xs text-slate-400 mt-1">Full intensity clearance</p>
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
          <p className="text-3xs text-slate-400 mt-1">Load restricted / Return-to-play</p>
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
          <p className="text-3xs text-slate-400 mt-1">Pending physician clearance</p>
        </div>
      </div>

      {/* Squad Table */}
      <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div className="p-4 border-b border-slate-100 flex flex-col sm:flex-row items-center justify-between gap-3">
          <h3 className="font-bold text-slate-900 text-sm">Squad Injury & Performance Status</h3>
          <div className="relative w-full sm:w-64">
            <Search className="w-4 h-4 text-slate-400 absolute left-3 top-2.5" />
            <input
              type="text"
              placeholder="Search squad player..."
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              className="w-full pl-9 pr-3 py-1.5 rounded-xl border border-slate-200 bg-white text-xs outline-none focus:border-sky-500"
            />
          </div>
        </div>

        <table className="w-full text-left text-xs">
          <thead className="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200">
            <tr>
              <th className="px-5 py-3.5">Athlete / Player</th>
              <th className="px-5 py-3.5">Sport & Role</th>
              <th className="px-5 py-3.5">Status</th>
              <th className="px-5 py-3.5">Latest Test / Metric</th>
              <th className="px-5 py-3.5">Clinical & Physio Note</th>
              <th className="px-5 py-3.5">Last Session</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100">
            {filteredSquad.map((player) => (
              <tr key={player.id} className="hover:bg-slate-50/80 transition">
                <td className="px-5 py-3.5 font-bold text-slate-900">{player.name}</td>
                <td className="px-5 py-3.5 text-slate-600">
                  {player.sport} ({player.position})
                </td>
                <td className="px-5 py-3.5">
                  <span className={`px-2.5 py-1 rounded-full text-3xs font-bold ${
                    player.status === 'Fit to Train'
                      ? 'bg-emerald-100 text-emerald-800'
                      : player.status === 'Modified Protocol'
                      ? 'bg-amber-100 text-amber-800'
                      : 'bg-rose-100 text-rose-800'
                  }`}>
                    {player.status}
                  </span>
                </td>
                <td className="px-5 py-3.5 font-semibold text-slate-800">{player.recentTest}</td>
                <td className="px-5 py-3.5 text-slate-600 max-w-xs">{player.physioStatus}</td>
                <td className="px-5 py-3.5 text-slate-400 font-mono">{player.lastSessionDate}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </div>
  );
};
