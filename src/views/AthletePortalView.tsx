import React, { useState } from 'react';
import { useAuth } from '../context/AuthContext';
import {
  User,
  Calendar,
  FileText,
  Clock,
  CheckCircle2,
  AlertCircle,
  Download,
  Receipt,
  Plus,
  ArrowRight,
  Activity,
  HeartHandshake
} from 'lucide-react';

interface AthleteAppointment {
  id: number;
  date: string;
  time: string;
  department: string;
  specialist_name: string;
  status: 'Confirmed' | 'Pending Allocation' | 'Completed';
  room: string;
}

const DEMO_ATHLETE_APPTS: AthleteAppointment[] = [
  {
    id: 1,
    date: '2026-11-12',
    time: '10:30 AM',
    department: 'Physiotherapy',
    specialist_name: 'Dr. Sarah Jenkins',
    status: 'Confirmed',
    room: 'Rehab Suite 3',
  },
  {
    id: 2,
    date: '2026-11-15',
    time: '02:00 PM',
    department: 'Strength & Conditioning',
    specialist_name: 'Marcus Vance',
    status: 'Confirmed',
    room: 'High Performance Gym',
  },
  {
    id: 3,
    date: '2026-11-18',
    time: '11:00 AM',
    department: 'Nutrition',
    specialist_name: 'Dr. Elena Rostova',
    status: 'Pending Allocation',
    room: 'Consultation Room B',
  },
];

export const AthletePortalView: React.FC = () => {
  const { user } = useAuth();
  const [activeTab, setActiveTab] = useState<'profile' | 'appointments' | 'scheduler' | 'reports'>('appointments');
  const [appts, setAppts] = useState<AthleteAppointment[]>(DEMO_ATHLETE_APPTS);
  const [hasPendingExtension, setHasPendingExtension] = useState(true);

  return (
    <div className="space-y-6">
      {/* Header Banner */}
      <div className="bg-white rounded-2xl border border-slate-200/80 p-6 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div className="flex items-center gap-4">
          <div className="w-14 h-14 rounded-2xl bg-gradient-to-br from-blue-600 to-indigo-600 text-white font-black text-2xl flex items-center justify-center shadow-md shadow-blue-500/20">
            {(user?.full_name || user?.name || 'Arjun Patel').charAt(0)}
          </div>
          <div>
            <div className="flex items-center gap-2">
              <h1 className="text-xl font-black text-slate-800 tracking-tight">{user?.full_name || user?.name || 'Arjun Patel'}</h1>
              <span className="px-2.5 py-0.5 rounded-full text-3xs font-black uppercase tracking-wider bg-blue-100 text-blue-700">
                Registered Athlete
              </span>
            </div>
            <p className="text-xs text-slate-500 mt-0.5">
              Athlete Portal · Centre for Sports Science · Category: <b>High Performance Athlete</b>
            </p>
          </div>
        </div>

        <button
          onClick={() => alert('Booking request initiated for next consultation!')}
          className="px-4 py-2.5 rounded-xl bg-blue-600 text-white text-xs font-bold hover:bg-blue-700 transition flex items-center gap-2 shadow-sm"
        >
          <Plus className="w-4 h-4" />
          Request New Session
        </button>
      </div>

      {/* Persistent Extension Alert prompt from legacy PHP */}
      {hasPendingExtension && (
        <div className="p-4 bg-amber-50 border border-amber-200 rounded-2xl flex flex-col sm:flex-row sm:items-center justify-between gap-3 shadow-xs">
          <div className="flex items-center gap-3">
            <span className="p-2 bg-amber-100 text-amber-700 rounded-xl">
              <Clock className="w-5 h-5" />
            </span>
            <div>
              <p className="text-xs font-bold text-amber-900">Session Extension Request Awaiting Response</p>
              <p className="text-2xs text-amber-700 mt-0.5">
                Dr. Sarah Jenkins has requested an extra 15-minute manual therapy extension on your current rehab slot.
              </p>
            </div>
          </div>
          <div className="flex items-center gap-2">
            <button
              onClick={() => {
                alert('Session extension accepted.');
                setHasPendingExtension(false);
              }}
              className="px-4 py-1.5 bg-amber-600 hover:bg-amber-700 text-white rounded-xl text-xs font-bold transition"
            >
              Accept Extension (+15m)
            </button>
            <button
              onClick={() => setHasPendingExtension(false)}
              className="px-3 py-1.5 border border-amber-300 text-amber-800 rounded-xl text-xs font-bold hover:bg-amber-100 transition"
            >
              Decline
            </button>
          </div>
        </div>
      )}

      {/* Tabs */}
      <div className="flex border-b border-slate-200 bg-white rounded-t-2xl px-4 pt-3 overflow-x-auto gap-2">
        <button
          onClick={() => setActiveTab('appointments')}
          className={`px-4 py-2.5 text-xs font-bold border-b-2 transition flex items-center gap-2 ${
            activeTab === 'appointments'
              ? 'border-blue-600 text-blue-600'
              : 'border-transparent text-slate-500 hover:text-slate-800'
          }`}
        >
          <Calendar className="w-4 h-4" />
          <span>Appointments</span>
        </button>

        <button
          onClick={() => setActiveTab('scheduler')}
          className={`px-4 py-2.5 text-xs font-bold border-b-2 transition flex items-center gap-2 ${
            activeTab === 'scheduler'
              ? 'border-blue-600 text-blue-600'
              : 'border-transparent text-slate-500 hover:text-slate-800'
          }`}
        >
          <Clock className="w-4 h-4" />
          <span>Scheduler</span>
        </button>

        <button
          onClick={() => setActiveTab('reports')}
          className={`px-4 py-2.5 text-xs font-bold border-b-2 transition flex items-center gap-2 ${
            activeTab === 'reports'
              ? 'border-blue-600 text-blue-600'
              : 'border-transparent text-slate-500 hover:text-slate-800'
          }`}
        >
          <FileText className="w-4 h-4" />
          <span>Reports & Prescriptions</span>
        </button>

        <button
          onClick={() => setActiveTab('profile')}
          className={`px-4 py-2.5 text-xs font-bold border-b-2 transition flex items-center gap-2 ${
            activeTab === 'profile'
              ? 'border-blue-600 text-blue-600'
              : 'border-transparent text-slate-500 hover:text-slate-800'
          }`}
        >
          <User className="w-4 h-4" />
          <span>My Profile</span>
        </button>
      </div>

      {/* Tab 1: Appointments */}
      {activeTab === 'appointments' && (
        <div className="bg-white rounded-b-2xl border border-t-0 border-slate-200/80 shadow-xs p-6 space-y-4">
          <h3 className="text-sm font-bold text-slate-800">Your Scheduled Therapy & Conditioning Sessions</h3>
          <div className="space-y-3">
            {appts.map((appt) => (
              <div
                key={appt.id}
                className="p-4 rounded-xl border border-slate-200/80 flex flex-col sm:flex-row sm:items-center justify-between gap-3 hover:bg-slate-50 transition"
              >
                <div className="flex items-center gap-3">
                  <div className="w-12 h-12 rounded-xl bg-blue-50 text-blue-600 flex flex-col items-center justify-center font-bold">
                    <span className="text-3xs uppercase text-slate-400">{new Date(appt.date).toLocaleString('default', { month: 'short' })}</span>
                    <span className="text-base font-black text-blue-600">{new Date(appt.date).getDate()}</span>
                  </div>
                  <div>
                    <h4 className="text-xs font-bold text-slate-800">{appt.department} Consultation</h4>
                    <p className="text-2xs text-slate-500 mt-0.5">
                      With <b>{appt.specialist_name}</b> · {appt.time} ({appt.room})
                    </p>
                  </div>
                </div>

                <div className="flex items-center gap-3">
                  <span
                    className={`px-2.5 py-0.5 rounded-full text-3xs font-black uppercase ${
                      appt.status === 'Confirmed'
                        ? 'bg-emerald-100 text-emerald-700'
                        : 'bg-amber-100 text-amber-700'
                    }`}
                  >
                    {appt.status}
                  </span>
                  <button
                    onClick={() => alert(`Reschedule request opened for ${appt.department}`)}
                    className="text-xs font-bold text-blue-600 hover:text-blue-800"
                  >
                    Reschedule
                  </button>
                </div>
              </div>
            ))}
          </div>
        </div>
      )}

      {/* Tab 2: Scheduler */}
      {activeTab === 'scheduler' && (
        <div className="bg-white rounded-b-2xl border border-t-0 border-slate-200/80 shadow-xs p-6 space-y-4">
          <h3 className="text-sm font-bold text-slate-800">Weekly Clinical Availability & Consultation Slots</h3>
          <div className="grid grid-cols-1 md:grid-cols-5 gap-3">
            {['Mon, Nov 10', 'Tue, Nov 11', 'Wed, Nov 12', 'Thu, Nov 13', 'Fri, Nov 14'].map((day, idx) => (
              <div key={idx} className="p-3 bg-slate-50 rounded-xl border border-slate-200 space-y-2">
                <p className="text-xs font-bold text-slate-800">{day}</p>
                <div className="space-y-1.5">
                  <div className="p-2 bg-blue-100/70 border border-blue-200 rounded-lg text-3xs font-bold text-blue-800">
                    10:30 AM Physio (Confirmed)
                  </div>
                  <div className="p-2 bg-white border border-slate-200 rounded-lg text-3xs font-medium text-slate-500">
                    03:00 PM Open Slot
                  </div>
                </div>
              </div>
            ))}
          </div>
        </div>
      )}

      {/* Tab 3: Reports & Prescriptions */}
      {activeTab === 'reports' && (
        <div className="bg-white rounded-b-2xl border border-t-0 border-slate-200/80 shadow-xs p-6 space-y-4">
          <h3 className="text-sm font-bold text-slate-800">Clinical SOAP Notes, Prescribed Home Drills, & Invoices</h3>
          <div className="space-y-3">
            {[
              {
                title: 'Physiotherapy Evaluation & Progress Note #SOAP-042',
                specialist: 'Dr. Sarah Jenkins',
                date: '2026-11-08',
                type: 'SOAP Report',
                exercises: 'Eccentric hamstring sliders, Quad foam rolling 2x daily',
              },
              {
                title: 'Strength & Conditioning Assessment #SNC-019',
                specialist: 'Marcus Vance',
                date: '2026-11-04',
                type: 'Performance Report',
                exercises: 'Trap bar deadlift 3x5 @ 70%, Single leg Bulgarian split squat',
              },
              {
                title: 'Official Tax Invoice #INV-2026-0881',
                specialist: 'Front Desk Accounts',
                date: '2026-11-01',
                type: 'Tax Invoice',
                exercises: '10-Session Comprehensive Rehab Package · Paid in Full',
              },
            ].map((rep, i) => (
              <div key={i} className="p-4 rounded-xl border border-slate-200/80 space-y-2 hover:bg-slate-50 transition">
                <div className="flex items-center justify-between">
                  <div className="flex items-center gap-2">
                    <FileText className="w-4 h-4 text-blue-600" />
                    <h4 className="text-xs font-bold text-slate-800">{rep.title}</h4>
                  </div>
                  <span className="text-3xs font-mono text-slate-400">{rep.date}</span>
                </div>
                <p className="text-2xs text-slate-500">
                  Signed by <b>{rep.specialist}</b> · <span className="text-blue-700 font-semibold">{rep.type}</span>
                </p>
                <div className="p-2.5 bg-slate-50 rounded-lg text-2xs text-slate-600">
                  <b>Prescription / Plan:</b> {rep.exercises}
                </div>
                <div className="flex items-center justify-end gap-2 pt-1">
                  <button
                    onClick={() => alert(`Downloading ${rep.title} PDF`)}
                    className="px-3 py-1 bg-white border border-slate-200 rounded-lg text-3xs font-bold text-slate-700 hover:bg-slate-100 flex items-center gap-1.5 transition"
                  >
                    <Download className="w-3.5 h-3.5" />
                    Download PDF
                  </button>
                </div>
              </div>
            ))}
          </div>
        </div>
      )}

      {/* Tab 4: Profile */}
      {activeTab === 'profile' && (
        <div className="bg-white rounded-b-2xl border border-t-0 border-slate-200/80 shadow-xs p-6 space-y-4 max-w-xl">
          <h3 className="text-sm font-bold text-slate-800">Athlete Profile & Medical Records</h3>
          <div className="space-y-3">
            <div>
              <label className="text-3xs uppercase font-bold text-slate-400">Full Name</label>
              <p className="text-xs font-bold text-slate-800 mt-0.5">Arjun Patel</p>
            </div>
            <div>
              <label className="text-3xs uppercase font-bold text-slate-400">Sport Discipline</label>
              <p className="text-xs font-semibold text-slate-800 mt-0.5">Cricket (Fast Bowler)</p>
            </div>
            <div>
              <label className="text-3xs uppercase font-bold text-slate-400">Primary Injury / Chief Complaint</label>
              <p className="text-xs font-semibold text-slate-800 mt-0.5">Lumbar stress reaction rehab (L4-L5)</p>
            </div>
            <div>
              <label className="text-3xs uppercase font-bold text-slate-400">Emergency Contact</label>
              <p className="text-xs font-semibold text-slate-800 mt-0.5">+91 98450 99887 (Father: Ramesh Patel)</p>
            </div>
          </div>
        </div>
      )}
    </div>
  );
};

