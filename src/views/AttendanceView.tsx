import React, { useState } from 'react';
import { useAuth } from '../context/AuthContext';
import { Clock, UserCheck, CheckCircle2, AlertCircle, Calendar, Search, Filter } from 'lucide-react';
import { DEMO_STAFF, DEMO_ATHLETES } from '../lib/supabase';

export const AttendanceView: React.FC = () => {
  const { role, user } = useAuth();
  const [selectedDate, setSelectedDate] = useState('2026-11-11');
  const [activeTab, setActiveTab] = useState<'staff' | 'athletes'>('staff');
  const [clockedIn, setClockedIn] = useState(false);
  const [clockInTime, setClockInTime] = useState<string | null>(null);

  const handleClockIn = () => {
    const time = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    setClockInTime(time);
    setClockedIn(true);
  };

  const handleClockOut = () => {
    setClockedIn(false);
  };

  return (
    <div className="space-y-6">
      {/* Top Banner / Clock In Widget */}
      <div className="bg-gradient-to-r from-blue-600 to-indigo-700 rounded-2xl p-6 text-white shadow-md flex flex-col md:flex-row items-center justify-between gap-4">
        <div>
          <div className="flex items-center gap-2 mb-1">
            <Clock className="w-5 h-5 text-blue-200" />
            <h2 className="text-xl font-bold">Biometric & Daily Attendance Hub</h2>
          </div>
          <p className="text-sm text-blue-100">
            Record staff duty shifts, specialist clinic hours, and athlete training session presence.
          </p>
        </div>

        <div className="flex items-center gap-3 bg-white/10 backdrop-blur-md p-3 rounded-xl border border-white/20">
          <div>
            <p className="text-2xs uppercase tracking-wider text-blue-200 font-semibold">Your Status Today</p>
            <p className="text-sm font-bold">{clockedIn ? `Clocked In at ${clockInTime}` : 'Not Clocked In'}</p>
          </div>
          {clockedIn ? (
            <button
              onClick={handleClockOut}
              className="px-4 py-2 bg-rose-500 hover:bg-rose-600 text-white rounded-lg text-xs font-bold transition shadow-sm"
            >
              Clock Out
            </button>
          ) : (
            <button
              onClick={handleClockIn}
              className="px-4 py-2 bg-emerald-500 hover:bg-emerald-600 text-white rounded-lg text-xs font-bold transition shadow-sm"
            >
              Clock In Now
            </button>
          )}
        </div>
      </div>

      {/* Tabs and Filters */}
      <div className="flex flex-col sm:flex-row items-center justify-between gap-4 border-b border-slate-200 pb-4">
        <div className="flex items-center gap-2">
          <button
            onClick={() => setActiveTab('staff')}
            className={`px-4 py-2 rounded-xl text-xs font-bold transition ${
              activeTab === 'staff'
                ? 'bg-blue-600 text-white shadow-sm'
                : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
            }`}
          >
            Staff & Specialists ({DEMO_STAFF.length})
          </button>
          <button
            onClick={() => setActiveTab('athletes')}
            className={`px-4 py-2 rounded-xl text-xs font-bold transition ${
              activeTab === 'athletes'
                ? 'bg-blue-600 text-white shadow-sm'
                : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
            }`}
          >
            Athletes & Interns ({DEMO_ATHLETES.length})
          </button>
        </div>

        <div className="flex items-center gap-3">
          <div className="flex items-center gap-2 bg-white border border-slate-200 px-3 py-1.5 rounded-xl text-xs">
            <Calendar className="w-4 h-4 text-slate-400" />
            <input
              type="date"
              value={selectedDate}
              onChange={(e) => setSelectedDate(e.target.value)}
              className="outline-none text-slate-700 font-medium"
            />
          </div>
        </div>
      </div>

      {/* Table Section */}
      <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        {activeTab === 'staff' ? (
          <table className="w-full text-left text-xs">
            <thead className="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200">
              <tr>
                <th className="px-5 py-3.5">Staff Member</th>
                <th className="px-5 py-3.5">Department</th>
                <th className="px-5 py-3.5">Designation</th>
                <th className="px-5 py-3.5">Clock In</th>
                <th className="px-5 py-3.5">Clock Out</th>
                <th className="px-5 py-3.5">Status</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {DEMO_STAFF.map((staff, idx) => (
                <tr key={staff.id} className="hover:bg-slate-50/80 transition">
                  <td className="px-5 py-3.5 font-bold text-slate-900 flex items-center gap-2.5">
                    <div className="w-7 h-7 rounded-full bg-blue-100 text-blue-700 flex items-center justify-center font-bold text-2xs">
                      {staff.full_name.charAt(0)}
                    </div>
                    <div>
                      <p>{staff.full_name}</p>
                      <p className="text-3xs text-slate-400 font-mono">{staff.staff_id}</p>
                    </div>
                  </td>
                  <td className="px-5 py-3.5 text-slate-600">{staff.department_name}</td>
                  <td className="px-5 py-3.5 text-slate-600">{staff.designation}</td>
                  <td className="px-5 py-3.5 font-mono text-slate-700">09:00 AM</td>
                  <td className="px-5 py-3.5 font-mono text-slate-500">—</td>
                  <td className="px-5 py-3.5">
                    <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-3xs font-bold bg-emerald-100 text-emerald-800">
                      <CheckCircle2 className="w-3 h-3 text-emerald-600" />
                      Present
                    </span>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        ) : (
          <table className="w-full text-left text-xs">
            <thead className="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200">
              <tr>
                <th className="px-5 py-3.5">Athlete / Intern</th>
                <th className="px-5 py-3.5">Category</th>
                <th className="px-5 py-3.5">Sport / Specialty</th>
                <th className="px-5 py-3.5">Scheduled Department</th>
                <th className="px-5 py-3.5">Status</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {DEMO_ATHLETES.map((athlete) => (
                <tr key={athlete.id} className="hover:bg-slate-50/80 transition">
                  <td className="px-5 py-3.5 font-bold text-slate-900 flex items-center gap-2.5">
                    <div className="w-7 h-7 rounded-full bg-indigo-100 text-indigo-700 flex items-center justify-center font-bold text-2xs">
                      {athlete.full_name.charAt(0)}
                    </div>
                    <div>
                      <p>{athlete.full_name}</p>
                      <p className="text-3xs text-slate-400 font-mono">{athlete.athlete_uid}</p>
                    </div>
                  </td>
                  <td className="px-5 py-3.5">
                    <span className="px-2 py-0.5 rounded-full text-3xs font-bold bg-slate-100 text-slate-700">
                      {athlete.category}
                    </span>
                  </td>
                  <td className="px-5 py-3.5 text-slate-600">{athlete.sport_type}</td>
                  <td className="px-5 py-3.5 text-slate-600">Physiotherapy & Rehab</td>
                  <td className="px-5 py-3.5">
                    <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-3xs font-bold bg-blue-100 text-blue-800">
                      Attended Session
                    </span>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
      </div>
    </div>
  );
};
