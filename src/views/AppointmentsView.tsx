import React, { useState } from 'react';
import { useAuth } from '../context/AuthContext';
import { SessionAllocation, GroupSession } from '../types';
import { 
  DEMO_SESSIONS, 
  DEMO_STAFF, 
  DEMO_DEPARTMENTS, 
  DEMO_ATHLETES, 
  DEMO_GROUP_SESSIONS,
  supabase, 
  isSupabaseConfigured 
} from '../lib/supabase';
import { 
  Calendar, 
  Clock, 
  Plus, 
  CheckCircle, 
  XCircle, 
  Play, 
  User, 
  MapPin, 
  Video, 
  Filter,
  X,
  Users,
  Building,
  ExternalLink,
  Search,
  AlertCircle
} from 'lucide-react';

export const AppointmentsView: React.FC = () => {
  const { departmentsList } = useAuth();
  const allDepartments = departmentsList && departmentsList.length > 0 ? departmentsList : DEMO_DEPARTMENTS;
  const [activeTab, setActiveTab] = useState<'individual' | 'group' | 'requests' | 'telehealth'>('individual');
  const [sessions, setSessions] = useState<SessionAllocation[]>(DEMO_SESSIONS);
  const [groupSessions, setGroupSessions] = useState<GroupSession[]>(DEMO_GROUP_SESSIONS);
  const [departmentFilter, setDepartmentFilter] = useState('All');
  const [statusFilter, setStatusFilter] = useState('All');
  const [showBookModal, setShowBookModal] = useState(false);
  const [showGroupModal, setShowGroupModal] = useState(false);

  // Pending frontdesk booking requests
  const [pendingRequests, setPendingRequests] = useState<any[]>([]);

  // Booking Form State
  const [bookingForm, setBookingForm] = useState({
    athlete_id: DEMO_ATHLETES[0]?.id || 1,
    department_id: 1,
    staff_id: 1,
    scheduled_date: '2026-11-12',
    scheduled_time: '11:00 AM',
    session_type: 'Physiotherapy Rehabilitation',
    appointment_type: 'In-Person' as 'In-Person' | 'Online',
    meeting_platform: 'Google Meet',
    meeting_link: '',
    resource_name: 'Physio Bay 1',
    notes: ''
  });

  // Group Session Form State
  const [groupForm, setGroupForm] = useState({
    title: '',
    coach_name: 'Coach Vikram',
    department_name: 'Strength & Conditioning',
    scheduled_date: '2026-11-14',
    scheduled_time: '08:00 AM',
    location: 'High Performance Turf Zone',
    selected_athletes: [] as string[],
    max_capacity: 8
  });

  const handleBook = async (e: React.FormEvent) => {
    e.preventDefault();
    const athlete = DEMO_ATHLETES.find(a => a.id === Number(bookingForm.athlete_id)) || {
      id: 0,
      full_name: 'Walk-in Athlete',
      athlete_uid: 'ATH-WALKIN',
      sport_type: 'General Conditioning'
    };
    const dept = allDepartments.find(d => d.id === Number(bookingForm.department_id)) || allDepartments[0];
    const staff = DEMO_STAFF.find(s => s.id === Number(bookingForm.staff_id)) || DEMO_STAFF[0];

    const newSession: SessionAllocation = {
      id: sessions.length + 1,
      registration_id: athlete.id,
      athlete_name: athlete.full_name,
      athlete_uid: athlete.athlete_uid,
      sport_type: athlete.sport_type,
      staff_id: staff.id,
      specialist_name: staff.full_name,
      department_id: dept.id,
      department_name: dept.name,
      scheduled_date: bookingForm.scheduled_date,
      scheduled_time: bookingForm.scheduled_time,
      session_type: bookingForm.session_type,
      appointment_type: bookingForm.appointment_type,
      meeting_platform: bookingForm.meeting_platform,
      meeting_link: bookingForm.appointment_type === 'Online' ? (bookingForm.meeting_link || 'https://meet.google.com/sixs-telehealth') : undefined,
      resource_name: bookingForm.resource_name,
      status: 'scheduled',
      notes: bookingForm.notes
    };

    if (isSupabaseConfigured) {
      try {
        await supabase.from('session_allocations').insert([newSession]);
      } catch (err) {
        console.warn('Supabase sync note:', err);
      }
    }

    setSessions([newSession, ...sessions]);
    setShowBookModal(false);
  };

  const handleCreateGroupSession = (e: React.FormEvent) => {
    e.preventDefault();
    if (!groupForm.title) return;

    const newGrp: GroupSession = {
      id: groupSessions.length + 1,
      title: groupForm.title,
      coach_name: groupForm.coach_name,
      department_name: groupForm.department_name,
      scheduled_date: groupForm.scheduled_date,
      scheduled_time: groupForm.scheduled_time,
      location: groupForm.location,
      athletes: groupForm.selected_athletes,
      max_capacity: Number(groupForm.max_capacity),
      status: 'Scheduled'
    };

    setGroupSessions([...groupSessions, newGrp]);
    setShowGroupModal(false);
    setGroupForm({
      title: '',
      coach_name: 'Coach Vikram',
      department_name: 'Strength & Conditioning',
      scheduled_date: '2026-11-14',
      scheduled_time: '08:00 AM',
      location: 'High Performance Turf Zone',
      selected_athletes: [],
      max_capacity: 8
    });
  };

  const assignPendingRequest = (reqId: number) => {
    const req = pendingRequests.find(r => r.id === reqId);
    if (!req) return;

    const newSession: SessionAllocation = {
      id: sessions.length + 1,
      registration_id: 100 + reqId,
      athlete_name: req.athlete_name,
      athlete_uid: `ATH-2026-REQ${reqId}`,
      sport_type: req.sport,
      staff_id: 1,
      specialist_name: 'Dr. Arunkumar',
      department_id: 1,
      department_name: req.dept,
      scheduled_date: req.preferred_date,
      scheduled_time: '04:00 PM',
      session_type: 'Initial Consultation',
      appointment_type: 'In-Person',
      resource_name: 'Physio Bay 2',
      status: 'scheduled',
      notes: req.notes
    };

    setSessions([newSession, ...sessions]);
    setPendingRequests(pendingRequests.filter(r => r.id !== reqId));
    alert(`Request approved! Slot booked for ${req.athlete_name} on ${req.preferred_date} at 04:00 PM.`);
  };

  const updateStatus = (id: number, newStatus: 'in_progress' | 'completed' | 'cancelled') => {
    setSessions(sessions.map(s => s.id === id ? { ...s, status: newStatus } : s));
  };

  const filteredSessions = sessions.filter(s => {
    const matchDept = departmentFilter === 'All' || s.department_name.includes(departmentFilter);
    const matchStatus = statusFilter === 'All' || s.status === statusFilter;
    return matchDept && matchStatus;
  });

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h1 className="text-xl font-extrabold text-slate-900 tracking-tight flex items-center gap-2">
            <Calendar className="w-5 h-5 text-blue-600" />
            Appointments, Scheduling & Resource Matrix
          </h1>
          <p className="text-2xs text-slate-500 mt-0.5">
            Coordinate specialist consultations, squad group training, telehealth video slots, and pending frontdesk booking requests
          </p>
        </div>

        <div className="flex items-center gap-2">
          <button
            onClick={() => setShowGroupModal(true)}
            className="px-3.5 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-bold transition flex items-center gap-1.5"
          >
            <Users className="w-3.5 h-3.5" />
            + Squad Session
          </button>
          <button
            onClick={() => setShowBookModal(true)}
            className="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold shadow-sm transition flex items-center gap-1.5"
          >
            <Plus className="w-4 h-4" />
            Book Consultation
          </button>
        </div>
      </div>

      {/* Navigation Sub-Tabs (Legacy PHP style) */}
      <div>
        <div className="inline-flex bg-white/90 backdrop-blur-2xl border border-white/50 rounded-xl p-1 gap-1 shadow-xs">
          <button
            onClick={() => setActiveTab('individual')}
            className={`px-4 py-2 rounded-lg text-xs font-bold uppercase tracking-wider transition flex items-center gap-2 ${
              activeTab === 'individual'
                ? 'bg-[#005af5] text-white shadow-sm'
                : 'text-slate-600 hover:text-[#005af5] hover:bg-white/80'
            }`}
          >
            <Calendar className="w-3.5 h-3.5" />
            Individual ({sessions.length})
          </button>

          <button
            onClick={() => setActiveTab('group')}
            className={`px-4 py-2 rounded-lg text-xs font-bold uppercase tracking-wider transition flex items-center gap-2 ${
              activeTab === 'group'
                ? 'bg-[#005af5] text-white shadow-sm'
                : 'text-slate-600 hover:text-[#005af5] hover:bg-white/80'
            }`}
          >
            <Users className="w-3.5 h-3.5" />
            Squad Groups ({groupSessions.length})
          </button>

          <button
            onClick={() => setActiveTab('requests')}
            className={`px-4 py-2 rounded-lg text-xs font-bold uppercase tracking-wider transition flex items-center gap-2 ${
              activeTab === 'requests'
                ? 'bg-[#005af5] text-white shadow-sm'
                : 'text-slate-600 hover:text-[#005af5] hover:bg-white/80'
            }`}
          >
            <AlertCircle className="w-3.5 h-3.5" />
            Booking Queue ({pendingRequests.length})
          </button>

          <button
            onClick={() => setActiveTab('telehealth')}
            className={`px-4 py-2 rounded-lg text-xs font-bold uppercase tracking-wider transition flex items-center gap-2 ${
              activeTab === 'telehealth'
                ? 'bg-[#005af5] text-white shadow-sm'
                : 'text-slate-600 hover:text-[#005af5] hover:bg-white/80'
            }`}
          >
            <Video className="w-3.5 h-3.5" />
            Telehealth Slots
          </button>
        </div>
      </div>

      {/* ------------------------------------------------------------- */}
      {/* TAB 1: INDIVIDUAL APPOINTMENTS */}
      {/* ------------------------------------------------------------- */}
      {activeTab === 'individual' && (
        <div className="space-y-4">
          {/* Filters Bar */}
          <div className="bg-white/90 backdrop-blur-2xl p-4 rounded-2xl border border-white/50 shadow-sm flex flex-wrap items-center justify-between gap-4">
            <div className="flex flex-wrap items-center gap-3">
              <div className="flex items-center gap-1.5 text-xs text-slate-500 font-bold uppercase">
                <Filter className="w-3.5 h-3.5" />
                Department:
              </div>
              <select
                value={departmentFilter}
                onChange={(e) => setDepartmentFilter(e.target.value)}
                className="bg-slate-50 border border-slate-200 rounded-xl px-3 py-1.5 text-xs font-bold text-slate-700 outline-none"
              >
                <option value="All">All Departments</option>
                {allDepartments.map(d => (
                  <option key={d.id} value={d.name}>{d.name}</option>
                ))}
              </select>

              <div className="flex items-center gap-1.5 text-xs text-slate-500 font-bold uppercase ml-2">
                Status:
              </div>
              <select
                value={statusFilter}
                onChange={(e) => setStatusFilter(e.target.value)}
                className="bg-slate-50 border border-slate-200 rounded-xl px-3 py-1.5 text-xs font-bold text-slate-700 outline-none"
              >
                <option value="All">All Statuses</option>
                <option value="scheduled">Scheduled</option>
                <option value="in_progress">In Progress</option>
                <option value="completed">Completed</option>
                <option value="cancelled">Cancelled</option>
              </select>
            </div>

            <span className="text-2xs font-bold text-slate-400">
              Showing {filteredSessions.length} consultations
            </span>
          </div>

          {/* Appointments Grid */}
          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            {filteredSessions.length === 0 ? (
              <div className="col-span-full py-12 text-center text-slate-400 bg-white rounded-2xl border border-slate-200/80">
                <Calendar className="w-8 h-8 text-slate-300 stroke-[1.5] mx-auto mb-2" />
                <p className="text-sm font-semibold text-slate-600">No scheduled appointments</p>
                <p className="text-xs text-slate-400 mt-0.5">Click "+ Book Appointment" above to schedule a patient consultation.</p>
              </div>
            ) : (
              filteredSessions.map(session => (
              <div
                key={session.id}
                className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs hover:shadow-md transition flex flex-col justify-between space-y-4"
              >
                <div className="space-y-3">
                  <div className="flex items-center justify-between">
                    <span className={`px-2.5 py-1 rounded-lg text-3xs font-extrabold uppercase tracking-wider ${
                      session.status === 'in_progress' ? 'bg-emerald-100 text-emerald-800 animate-pulse' :
                      session.status === 'completed' ? 'bg-blue-100 text-blue-800' :
                      session.status === 'cancelled' ? 'bg-rose-100 text-rose-800' :
                      'bg-slate-100 text-slate-700'
                    }`}>
                      {session.status.replace('_', ' ')}
                    </span>
                    <span className="text-3xs font-mono font-bold text-slate-400">
                      {session.scheduled_date}
                    </span>
                  </div>

                  <div>
                    <h3 className="font-extrabold text-slate-900 text-sm">{session.athlete_name}</h3>
                    <p className="text-3xs text-slate-400 font-mono">{session.athlete_uid} • {session.sport_type}</p>
                  </div>

                  <div className="space-y-1 text-xs">
                    <div className="flex items-center gap-2 text-slate-600">
                      <Clock className="w-3.5 h-3.5 text-slate-400" />
                      <span className="font-mono font-bold text-slate-800">{session.scheduled_time}</span>
                    </div>
                    <div className="flex items-center gap-2 text-slate-600">
                      <User className="w-3.5 h-3.5 text-slate-400" />
                      <span>{session.specialist_name}</span>
                    </div>
                    <div className="flex items-center gap-2 text-slate-600">
                      <MapPin className="w-3.5 h-3.5 text-slate-400" />
                      <span className="text-2xs font-semibold">{session.resource_name || session.department_name}</span>
                    </div>
                  </div>

                  {session.appointment_type === 'Online' && (
                    <div className="p-2.5 bg-blue-50/70 border border-blue-200 rounded-xl flex items-center justify-between text-xs">
                      <span className="text-blue-800 font-bold flex items-center gap-1.5">
                        <Video className="w-3.5 h-3.5 text-blue-600" /> Telehealth Video
                      </span>
                      <a
                        href={session.meeting_link || '#'}
                        target="_blank"
                        rel="noreferrer"
                        className="text-blue-600 hover:underline font-bold text-2xs inline-flex items-center gap-1"
                      >
                        Join Room <ExternalLink className="w-3 h-3" />
                      </a>
                    </div>
                  )}

                  {session.notes && (
                    <p className="text-3xs text-slate-500 italic bg-slate-50 p-2 rounded-lg">
                      "{session.notes}"
                    </p>
                  )}
                </div>

                {/* Card Action Strip */}
                <div className="pt-3 border-t border-slate-100 flex items-center justify-between text-2xs">
                  {session.status === 'scheduled' && (
                    <button
                      onClick={() => updateStatus(session.id, 'in_progress')}
                      className="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg font-bold transition flex items-center gap-1"
                    >
                      <Play className="w-3 h-3" /> Start Consultation
                    </button>
                  )}
                  {session.status === 'in_progress' && (
                    <button
                      onClick={() => updateStatus(session.id, 'completed')}
                      className="px-3 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-lg font-bold transition flex items-center gap-1"
                    >
                      <CheckCircle className="w-3 h-3" /> Mark Completed
                    </button>
                  )}
                  {session.status !== 'cancelled' && session.status !== 'completed' && (
                    <button
                      onClick={() => updateStatus(session.id, 'cancelled')}
                      className="text-rose-500 hover:text-rose-700 font-semibold"
                    >
                      Cancel Slot
                    </button>
                  )}
                </div>
              </div>
            )))}
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* TAB 2: SQUAD GROUP SESSIONS */}
      {/* ------------------------------------------------------------- */}
      {activeTab === 'group' && (
        <div className="space-y-4">
          <div className="flex items-center justify-between">
            <h3 className="font-extrabold text-sm text-slate-900">High-Performance Squad Conditioning & Camps</h3>
            <button
              onClick={() => setShowGroupModal(true)}
              className="px-3.5 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-1"
            >
              <Plus className="w-3.5 h-3.5" /> Create Squad Session
            </button>
          </div>

          <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
            {groupSessions.map(grp => (
              <div key={grp.id} className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs space-y-4">
                <div className="flex items-center justify-between">
                  <span className="px-2.5 py-1 bg-purple-50 text-purple-700 font-bold rounded-lg text-3xs border border-purple-200">
                    {grp.department_name}
                  </span>
                  <span className="font-mono text-2xs text-slate-500 font-bold">{grp.scheduled_date} • {grp.scheduled_time}</span>
                </div>

                <div>
                  <h4 className="font-extrabold text-slate-900 text-base">{grp.title}</h4>
                  <p className="text-xs text-slate-600 mt-0.5">Lead Coach: <span className="font-bold text-slate-800">{grp.coach_name}</span></p>
                  <p className="text-2xs text-slate-500 flex items-center gap-1 mt-1">
                    <MapPin className="w-3 h-3 text-slate-400" /> {grp.location}
                  </p>
                </div>

                <div className="space-y-1.5 pt-2 border-t border-slate-100">
                  <div className="flex justify-between text-2xs font-bold text-slate-600">
                    <span>Enrolled Athletes ({grp.athletes.length}/{grp.max_capacity})</span>
                    <span className="text-emerald-600">{grp.max_capacity - grp.athletes.length} Slots Left</span>
                  </div>
                  <div className="flex flex-wrap gap-1.5">
                    {grp.athletes.map((name, i) => (
                      <span key={i} className="px-2.5 py-1 bg-slate-100 text-slate-800 text-3xs font-bold rounded-lg">
                        {name}
                      </span>
                    ))}
                  </div>
                </div>

                <div className="pt-3 border-t border-slate-100 flex justify-between items-center text-xs">
                  <span className="px-2 py-0.5 bg-emerald-100 text-emerald-800 text-3xs font-bold rounded">
                    {grp.status}
                  </span>
                  <button
                    onClick={() => alert(`Roster for "${grp.title}" exported to attendance sheet.`)}
                    className="text-blue-600 hover:underline font-bold text-2xs"
                  >
                    Export Attendance Sheet
                  </button>
                </div>
              </div>
            ))}
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* TAB 3: FRONTDESK PENDING BOOKING REQUESTS */}
      {/* ------------------------------------------------------------- */}
      {activeTab === 'requests' && (
        <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden p-5 space-y-4">
          <div className="border-b border-slate-100 pb-3">
            <h3 className="font-extrabold text-sm text-slate-900">Frontdesk Online & Phone Booking Queue</h3>
            <p className="text-3xs text-slate-400">Incoming appointment requests requiring specialist allocation and confirmed bay assignment</p>
          </div>

          {pendingRequests.length === 0 ? (
            <p className="text-xs text-slate-400 py-8 text-center">No pending booking requests in the queue.</p>
          ) : (
            <table className="w-full text-left text-xs">
              <thead className="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200">
                <tr>
                  <th className="p-3">Athlete</th>
                  <th className="p-3">Sport</th>
                  <th className="p-3">Contact</th>
                  <th className="p-3">Requested Department</th>
                  <th className="p-3">Preferred Date</th>
                  <th className="p-3">Notes</th>
                  <th className="p-3 text-right">Action</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {pendingRequests.map(req => (
                  <tr key={req.id} className="hover:bg-slate-50/50">
                    <td className="p-3 font-bold text-slate-900">{req.athlete_name}</td>
                    <td className="p-3 text-slate-700">{req.sport}</td>
                    <td className="p-3 font-mono text-slate-600">{req.phone}</td>
                    <td className="p-3 font-bold text-blue-600">{req.dept}</td>
                    <td className="p-3 font-mono text-slate-700">{req.preferred_date}</td>
                    <td className="p-3 text-slate-500 italic max-w-xs">{req.notes}</td>
                    <td className="p-3 text-right">
                      <button
                        onClick={() => assignPendingRequest(req.id)}
                        className="px-3 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold transition shadow-2xs"
                      >
                        Assign Specialist & Slot
                      </button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* TAB 4: TELEHEALTH VIDEO ROOMS */}
      {/* ------------------------------------------------------------- */}
      {activeTab === 'telehealth' && (
        <div className="bg-white p-6 rounded-2xl border border-slate-200/80 shadow-xs space-y-6">
          <div className="border-b border-slate-100 pb-3">
            <h3 className="font-extrabold text-sm text-slate-900">Telehealth Video Call Infrastructure & Slots</h3>
            <p className="text-3xs text-slate-400">Virtual sports medicine and performance consultations for remote athletes and traveling teams</p>
          </div>

          <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div className="p-5 bg-blue-50/60 rounded-2xl border border-blue-200 space-y-2">
              <div className="flex items-center justify-between">
                <span className="text-2xs font-black uppercase text-blue-800">Telehealth Room 1 (Main Stream)</span>
                <span className="w-2.5 h-2.5 rounded-full bg-emerald-500 animate-pulse" />
              </div>
              <h4 className="font-extrabold text-slate-900 text-sm">General Sports Medicine & Follow-up</h4>
              <p className="text-xs text-slate-600 font-mono">https://meet.google.com/sixs-sports-med</p>
              <div className="pt-2 flex justify-between items-center text-xs">
                <span className="text-2xs font-bold text-slate-500">Host: Dr. Ramanathan</span>
                <a
                  href="https://meet.google.com/sixs-sports-med"
                  target="_blank"
                  rel="noreferrer"
                  className="px-3 py-1 bg-blue-600 text-white font-bold rounded-lg text-2xs hover:bg-blue-700"
                >
                  Join Google Meet
                </a>
              </div>
            </div>

            <div className="p-5 bg-purple-50/60 rounded-2xl border border-purple-200 space-y-2">
              <div className="flex items-center justify-between">
                <span className="text-2xs font-black uppercase text-purple-800">Telehealth Room 2 (Psychology & Nutrition)</span>
                <span className="w-2.5 h-2.5 rounded-full bg-emerald-500 animate-pulse" />
              </div>
              <h4 className="font-extrabold text-slate-900 text-sm">Nutrition Consultation & Mindset Coaching</h4>
              <p className="text-xs text-slate-600 font-mono">https://meet.google.com/sixs-nutri-psych</p>
              <div className="pt-2 flex justify-between items-center text-xs">
                <span className="text-2xs font-bold text-slate-500">Host: Dr. Sneha & Dr. Priya</span>
                <a
                  href="https://meet.google.com/sixs-nutri-psych"
                  target="_blank"
                  rel="noreferrer"
                  className="px-3 py-1 bg-purple-600 text-white font-bold rounded-lg text-2xs hover:bg-purple-700"
                >
                  Join Google Meet
                </a>
              </div>
            </div>
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* MODAL 1: BOOK CONSULTATION */}
      {/* ------------------------------------------------------------- */}
      {showBookModal && (
        <div className="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl space-y-4 animate-in zoom-in-95 duration-200">
            <div className="flex items-center justify-between border-b border-slate-100 pb-3">
              <h3 className="font-extrabold text-sm text-slate-900 flex items-center gap-2">
                <Calendar className="w-4 h-4 text-blue-600" />
                Book Specialist Consultation
              </h3>
              <button onClick={() => setShowBookModal(false)} className="text-slate-400 hover:text-slate-600">
                <X className="w-5 h-5" />
              </button>
            </div>

            <form onSubmit={handleBook} className="space-y-3 text-xs">
              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Select Athlete</label>
                <select
                  value={bookingForm.athlete_id}
                  onChange={(e) => setBookingForm({ ...bookingForm, athlete_id: Number(e.target.value) })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl"
                >
                  {DEMO_ATHLETES.length === 0 ? (
                    <option value="0">No registered athletes — please register an athlete first</option>
                  ) : (
                    DEMO_ATHLETES.map(a => (
                      <option key={a.id} value={a.id}>{a.full_name} ({a.athlete_uid})</option>
                    ))
                  )}
                </select>
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Department</label>
                  <select
                    value={bookingForm.department_id}
                    onChange={(e) => setBookingForm({ ...bookingForm, department_id: Number(e.target.value) })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl"
                  >
                    {allDepartments.map(d => (
                      <option key={d.id} value={d.id}>{d.name}</option>
                    ))}
                  </select>
                </div>

                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Specialist</label>
                  <select
                    value={bookingForm.staff_id}
                    onChange={(e) => setBookingForm({ ...bookingForm, staff_id: Number(e.target.value) })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl"
                  >
                    {DEMO_STAFF.map(s => (
                      <option key={s.id} value={s.id}>{s.full_name}</option>
                    ))}
                  </select>
                </div>
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Date</label>
                  <input
                    type="date"
                    required
                    value={bookingForm.scheduled_date}
                    onChange={(e) => setBookingForm({ ...bookingForm, scheduled_date: e.target.value })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl"
                  />
                </div>

                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Time Slot</label>
                  <select
                    value={bookingForm.scheduled_time}
                    onChange={(e) => setBookingForm({ ...bookingForm, scheduled_time: e.target.value })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl"
                  >
                    <option value="09:00 AM">09:00 AM</option>
                    <option value="10:00 AM">10:00 AM</option>
                    <option value="11:30 AM">11:30 AM</option>
                    <option value="02:00 PM">02:00 PM</option>
                    <option value="03:30 PM">03:30 PM</option>
                    <option value="05:00 PM">05:00 PM</option>
                  </select>
                </div>
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Appointment Type</label>
                  <select
                    value={bookingForm.appointment_type}
                    onChange={(e) => setBookingForm({ ...bookingForm, appointment_type: e.target.value as any })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl"
                  >
                    <option value="In-Person">In-Person (Clinic)</option>
                    <option value="Online">Online (Telehealth)</option>
                  </select>
                </div>

                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Clinic Resource / Bay</label>
                  <input
                    type="text"
                    value={bookingForm.resource_name}
                    onChange={(e) => setBookingForm({ ...bookingForm, resource_name: e.target.value })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold"
                  />
                </div>
              </div>

              {bookingForm.appointment_type === 'Online' && (
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Google Meet URL</label>
                  <input
                    type="text"
                    placeholder="https://meet.google.com/..."
                    value={bookingForm.meeting_link}
                    onChange={(e) => setBookingForm({ ...bookingForm, meeting_link: e.target.value })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-mono"
                  />
                </div>
              )}

              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Clinical Notes / Intake Summary</label>
                <textarea
                  rows={2}
                  value={bookingForm.notes}
                  onChange={(e) => setBookingForm({ ...bookingForm, notes: e.target.value })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl"
                />
              </div>

              <div className="flex justify-end gap-2 pt-2">
                <button
                  type="button"
                  onClick={() => setShowBookModal(false)}
                  className="px-4 py-2 bg-slate-100 text-slate-700 text-xs font-bold rounded-xl"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="px-4 py-2 bg-blue-600 text-white text-xs font-bold rounded-xl hover:bg-blue-700 shadow-sm"
                >
                  Confirm Appointment
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* MODAL 2: CREATE SQUAD SESSION */}
      {/* ------------------------------------------------------------- */}
      {showGroupModal && (
        <div className="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl space-y-4 animate-in zoom-in-95 duration-200">
            <div className="flex items-center justify-between border-b border-slate-100 pb-3">
              <h3 className="font-extrabold text-sm text-slate-900 flex items-center gap-2">
                <Users className="w-4 h-4 text-blue-600" />
                Schedule Squad Group Session
              </h3>
              <button onClick={() => setShowGroupModal(false)} className="text-slate-400 hover:text-slate-600">
                <X className="w-5 h-5" />
              </button>
            </div>

            <form onSubmit={handleCreateGroupSession} className="space-y-3 text-xs">
              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Session Title</label>
                <input
                  type="text"
                  required
                  placeholder="e.g. State Track & Field Sprint Acceleration Drills"
                  value={groupForm.title}
                  onChange={(e) => setGroupForm({ ...groupForm, title: e.target.value })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold"
                />
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Lead Coach / Specialist</label>
                  <input
                    type="text"
                    value={groupForm.coach_name}
                    onChange={(e) => setGroupForm({ ...groupForm, coach_name: e.target.value })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold"
                  />
                </div>
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Max Capacity</label>
                  <input
                    type="number"
                    value={groupForm.max_capacity}
                    onChange={(e) => setGroupForm({ ...groupForm, max_capacity: Number(e.target.value) })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold"
                  />
                </div>
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Date</label>
                  <input
                    type="date"
                    value={groupForm.scheduled_date}
                    onChange={(e) => setGroupForm({ ...groupForm, scheduled_date: e.target.value })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl"
                  />
                </div>
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Time</label>
                  <input
                    type="text"
                    value={groupForm.scheduled_time}
                    onChange={(e) => setGroupForm({ ...groupForm, scheduled_time: e.target.value })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl"
                  />
                </div>
              </div>

              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Location / Bay</label>
                <input
                  type="text"
                  value={groupForm.location}
                  onChange={(e) => setGroupForm({ ...groupForm, location: e.target.value })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl"
                />
              </div>

              <div className="flex justify-end gap-2 pt-2">
                <button
                  type="button"
                  onClick={() => setShowGroupModal(false)}
                  className="px-4 py-2 bg-slate-100 text-slate-700 text-xs font-bold rounded-xl"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="px-4 py-2 bg-blue-600 text-white text-xs font-bold rounded-xl hover:bg-blue-700 shadow-sm"
                >
                  Schedule Squad
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
};
