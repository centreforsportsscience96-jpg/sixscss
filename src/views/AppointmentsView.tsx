import React, { useState } from 'react';
import { SessionAllocation } from '../types';
import { DEMO_SESSIONS, DEMO_STAFF, DEMO_DEPARTMENTS, DEMO_ATHLETES, supabase, isSupabaseConfigured } from '../lib/supabase';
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
  X
} from 'lucide-react';

export const AppointmentsView: React.FC = () => {
  const [sessions, setSessions] = useState<SessionAllocation[]>(DEMO_SESSIONS);
  const [departmentFilter, setDepartmentFilter] = useState('All');
  const [statusFilter, setStatusFilter] = useState('All');
  const [showBookModal, setShowBookModal] = useState(false);

  // New Booking State
  const [bookingForm, setBookingForm] = useState({
    athlete_id: DEMO_ATHLETES[0].id,
    department_id: 1,
    staff_id: 1,
    scheduled_date: '2026-11-12',
    scheduled_time: '11:00 AM',
    session_type: 'Physiotherapy Consultation',
    appointment_type: 'In-Person' as 'In-Person' | 'Online',
    meeting_platform: 'Google Meet',
    meeting_link: '',
    notes: ''
  });

  const handleBook = async (e: React.FormEvent) => {
    e.preventDefault();
    const athlete = DEMO_ATHLETES.find(a => a.id === Number(bookingForm.athlete_id)) || DEMO_ATHLETES[0];
    const dept = DEMO_DEPARTMENTS.find(d => d.id === Number(bookingForm.department_id)) || DEMO_DEPARTMENTS[0];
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
      meeting_link: bookingForm.appointment_type === 'Online' ? (bookingForm.meeting_link || 'https://meet.google.com/css-telehealth') : undefined,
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
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h1 className="text-xl font-extrabold text-slate-900 tracking-tight flex items-center gap-2">
            <Calendar className="w-5 h-5 text-blue-600" />
            Appointments & Multi-Department Scheduler
          </h1>
          <p className="text-2xs text-slate-500 mt-0.5">
            Coordinate specialist consultations, rehab appointments, and online telehealth sessions
          </p>
        </div>

        <button
          onClick={() => setShowBookModal(true)}
          className="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold shadow-sm transition flex items-center gap-1.5"
        >
          <Plus className="w-4 h-4" />
          Book Appointment
        </button>
      </div>

      {/* Filters Bar */}
      <div className="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-2xs flex flex-wrap gap-4 items-center justify-between">
        <div className="flex items-center gap-3 flex-wrap">
          <div className="flex items-center gap-2">
            <Filter className="w-3.5 h-3.5 text-slate-400" />
            <span className="text-2xs font-semibold text-slate-500">Department:</span>
            <select
              value={departmentFilter}
              onChange={(e) => setDepartmentFilter(e.target.value)}
              className="bg-slate-50 border border-slate-200 rounded-xl px-3 py-1.5 text-xs text-slate-800 font-medium focus:ring-2 focus:ring-blue-500"
            >
              <option value="All">All Departments</option>
              <option value="Physiotherapy">Physiotherapy</option>
              <option value="Biomechanics">Biomechanics</option>
              <option value="Strength">Strength & Conditioning</option>
              <option value="Nutrition">Sports Nutrition</option>
              <option value="Psychology">Sports Psychology</option>
            </select>
          </div>

          <div className="flex items-center gap-2">
            <span className="text-2xs font-semibold text-slate-500">Status:</span>
            <select
              value={statusFilter}
              onChange={(e) => setStatusFilter(e.target.value)}
              className="bg-slate-50 border border-slate-200 rounded-xl px-3 py-1.5 text-xs text-slate-800 font-medium focus:ring-2 focus:ring-blue-500"
            >
              <option value="All">All Statuses</option>
              <option value="scheduled">Scheduled</option>
              <option value="in_progress">In Progress</option>
              <option value="completed">Completed</option>
              <option value="cancelled">Cancelled</option>
            </select>
          </div>
        </div>

        <div className="text-2xs font-bold text-slate-500">
          Showing {filteredSessions.length} appointments
        </div>
      </div>

      {/* Sessions Grid */}
      <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
        {filteredSessions.map((session) => (
          <div
            key={session.id}
            className={`bg-white rounded-2xl p-5 border transition-all shadow-2xs hover:shadow-md flex flex-col justify-between ${
              session.status === 'in_progress' ? 'border-amber-300 ring-2 ring-amber-100' : 'border-slate-200/80'
            }`}
          >
            <div>
              <div className="flex items-center justify-between mb-3">
                <span className="text-3xs font-mono font-bold text-slate-400">
                  {session.athlete_uid}
                </span>
                <span className={`px-2.5 py-0.5 rounded-full text-3xs font-bold uppercase tracking-wider ${
                  session.status === 'in_progress'
                    ? 'bg-amber-100 text-amber-800 animate-pulse'
                    : session.status === 'completed'
                    ? 'bg-emerald-100 text-emerald-800'
                    : session.status === 'cancelled'
                    ? 'bg-red-100 text-red-700'
                    : 'bg-blue-100 text-blue-800'
                }`}>
                  {session.status.replace('_', ' ')}
                </span>
              </div>

              <h3 className="text-sm font-bold text-slate-900">{session.athlete_name}</h3>
              <p className="text-2xs text-blue-600 font-medium">{session.sport_type}</p>

              <div className="mt-3 pt-3 border-t border-slate-100 space-y-2 text-xs">
                <div className="flex items-center gap-2 text-slate-600">
                  <Calendar className="w-3.5 h-3.5 text-slate-400" />
                  <span>{session.scheduled_date}</span>
                  <span className="font-bold text-slate-900">{session.scheduled_time}</span>
                </div>

                <div className="flex items-center gap-2 text-slate-600">
                  <User className="w-3.5 h-3.5 text-slate-400" />
                  <span>Specialist: <strong className="text-slate-800">{session.specialist_name}</strong></span>
                </div>

                <div className="flex items-center gap-2 text-slate-600">
                  {session.appointment_type === 'Online' ? (
                    <Video className="w-3.5 h-3.5 text-purple-500" />
                  ) : (
                    <MapPin className="w-3.5 h-3.5 text-slate-400" />
                  )}
                  <span>{session.appointment_type} ({session.department_name})</span>
                </div>

                {session.meeting_link && (
                  <div className="mt-1">
                    <a
                      href={session.meeting_link}
                      target="_blank"
                      rel="noreferrer"
                      className="text-2xs text-purple-700 bg-purple-50 hover:bg-purple-100 px-2 py-1 rounded-lg inline-flex items-center gap-1 font-semibold"
                    >
                      <Video className="w-3 h-3" /> Join Google Meet
                    </a>
                  </div>
                )}

                {session.notes && (
                  <p className="text-3xs text-slate-500 bg-slate-50 p-2 rounded-lg mt-2">
                    {session.notes}
                  </p>
                )}
              </div>
            </div>

            {/* Action Buttons */}
            <div className="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between gap-2">
              {session.status === 'scheduled' && (
                <button
                  onClick={() => updateStatus(session.id, 'in_progress')}
                  className="px-3 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-2xs font-bold flex items-center gap-1 transition"
                >
                  <Play className="w-3 h-3" /> Start Session
                </button>
              )}

              {session.status === 'in_progress' && (
                <button
                  onClick={() => updateStatus(session.id, 'completed')}
                  className="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-2xs font-bold flex items-center gap-1 transition"
                >
                  <CheckCircle className="w-3 h-3" /> Mark Completed
                </button>
              )}

              {session.status !== 'cancelled' && session.status !== 'completed' && (
                <button
                  onClick={() => updateStatus(session.id, 'cancelled')}
                  className="px-2.5 py-1.5 text-red-600 hover:bg-red-50 rounded-lg text-2xs font-semibold transition ml-auto"
                >
                  Cancel
                </button>
              )}
            </div>
          </div>
        ))}
      </div>

      {/* Book Appointment Modal */}
      {showBookModal && (
        <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl border border-slate-200">
            <div className="flex items-center justify-between pb-3 border-b border-slate-100 mb-4">
              <h3 className="text-base font-bold text-slate-900 flex items-center gap-2">
                <Calendar className="w-4 h-4 text-blue-600" />
                Schedule Specialist Appointment
              </h3>
              <button onClick={() => setShowBookModal(false)} className="text-slate-400 hover:text-slate-600">
                <X className="w-5 h-5" />
              </button>
            </div>

            <form onSubmit={handleBook} className="space-y-4 text-xs">
              <div>
                <label className="block text-slate-600 font-semibold mb-1">Select Athlete *</label>
                <select
                  value={bookingForm.athlete_id}
                  onChange={(e) => setBookingForm({ ...bookingForm, athlete_id: Number(e.target.value) })}
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:outline-none"
                >
                  {DEMO_ATHLETES.map(a => (
                    <option key={a.id} value={a.id}>{a.full_name} ({a.sport_type} • {a.athlete_uid})</option>
                  ))}
                </select>
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-slate-600 font-semibold mb-1">Department *</label>
                  <select
                    value={bookingForm.department_id}
                    onChange={(e) => setBookingForm({ ...bookingForm, department_id: Number(e.target.value) })}
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:outline-none"
                  >
                    {DEMO_DEPARTMENTS.map(d => (
                      <option key={d.id} value={d.id}>{d.name}</option>
                    ))}
                  </select>
                </div>

                <div>
                  <label className="block text-slate-600 font-semibold mb-1">Assigned Specialist *</label>
                  <select
                    value={bookingForm.staff_id}
                    onChange={(e) => setBookingForm({ ...bookingForm, staff_id: Number(e.target.value) })}
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:outline-none"
                  >
                    {DEMO_STAFF.map(s => (
                      <option key={s.id} value={s.id}>{s.full_name} ({s.designation.split('&')[0]})</option>
                    ))}
                  </select>
                </div>
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-slate-600 font-semibold mb-1">Date *</label>
                  <input
                    type="date"
                    required
                    value={bookingForm.scheduled_date}
                    onChange={(e) => setBookingForm({ ...bookingForm, scheduled_date: e.target.value })}
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:outline-none"
                  />
                </div>

                <div>
                  <label className="block text-slate-600 font-semibold mb-1">Time Slot *</label>
                  <select
                    value={bookingForm.scheduled_time}
                    onChange={(e) => setBookingForm({ ...bookingForm, scheduled_time: e.target.value })}
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:outline-none"
                  >
                    <option value="09:00 AM">09:00 AM</option>
                    <option value="10:00 AM">10:00 AM</option>
                    <option value="11:00 AM">11:00 AM</option>
                    <option value="11:30 AM">11:30 AM</option>
                    <option value="02:00 PM">02:00 PM</option>
                    <option value="03:30 PM">03:30 PM</option>
                    <option value="04:30 PM">04:30 PM</option>
                  </select>
                </div>
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-slate-600 font-semibold mb-1">Appointment Type</label>
                  <select
                    value={bookingForm.appointment_type}
                    onChange={(e) => setBookingForm({ ...bookingForm, appointment_type: e.target.value as any })}
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:outline-none"
                  >
                    <option value="In-Person">In-Person at Clinic</option>
                    <option value="Online">Online Video Call</option>
                  </select>
                </div>

                <div>
                  <label className="block text-slate-600 font-semibold mb-1">Session Protocol</label>
                  <input
                    type="text"
                    value={bookingForm.session_type}
                    onChange={(e) => setBookingForm({ ...bookingForm, session_type: e.target.value })}
                    placeholder="e.g. Assessment, Rehab, Jump Test"
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:outline-none"
                  />
                </div>
              </div>

              {bookingForm.appointment_type === 'Online' && (
                <div>
                  <label className="block text-slate-600 font-semibold mb-1">Google Meet Link</label>
                  <input
                    type="url"
                    value={bookingForm.meeting_link}
                    onChange={(e) => setBookingForm({ ...bookingForm, meeting_link: e.target.value })}
                    placeholder="https://meet.google.com/..."
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:outline-none"
                  />
                </div>
              )}

              <div>
                <label className="block text-slate-600 font-semibold mb-1">Clinical Notes / Instructions</label>
                <textarea
                  rows={2}
                  value={bookingForm.notes}
                  onChange={(e) => setBookingForm({ ...bookingForm, notes: e.target.value })}
                  placeholder="Focus areas or pre-session instructions"
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:outline-none"
                />
              </div>

              <div className="pt-3 border-t border-slate-100 flex items-center justify-end gap-2">
                <button
                  type="button"
                  onClick={() => setShowBookModal(false)}
                  className="px-4 py-2 border border-slate-200 text-slate-600 rounded-xl hover:bg-slate-50 font-semibold"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="px-5 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl font-bold shadow-sm"
                >
                  Confirm Appointment
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
};
