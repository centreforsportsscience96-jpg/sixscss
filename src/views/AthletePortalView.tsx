import React, { useCallback, useEffect, useMemo, useState } from 'react';
import { useAuth } from '../context/AuthContext';
import { authFetch } from '../lib/db';
import { sessionStatus, sessionStatusLabel } from '../lib/schedulingRules';
import {
  User,
  Calendar,
  FileText,
  Clock,
  CheckCircle2,
  AlertCircle,
  Plus,
  Activity,
  HeartHandshake,
  Loader2,
  KeyRound,
} from 'lucide-react';

/**
 * Athlete / Visitor portal (legacy athlete_dashboard.php). All data comes from /api/portal/*, which is scoped
 * server-side to the signed-in athlete's own registration.
 */

interface PortalSummary {
  role: string;
  registration: Record<string, any>;
  queue_slot: null | {
    appointment_date: string;
    appointment_time: string;
    appointment_status: string;
    specialist_name: string;
    department_name: string;
  };
  appointments: Array<{
    id: number;
    scheduled_date: string;
    scheduled_time: string;
    end_time?: string | null;
    status: string;
    session_type?: string;
    appointment_type?: string;
    meeting_link?: string | null;
    department_name: string;
    specialist_name: string;
  }>;
  requests: Array<{
    id: number;
    requested_date: string;
    slot_start_time: string;
    slot_end_time?: string;
    status: string;
    created_at?: string;
    department_name: string;
    specialist_name: string;
  }>;
  pending_extensions: Array<{
    id: number;
    original_start: string;
    original_end: string;
    extended_start: string;
    extended_end: string;
    department_name?: string;
    specialist_name: string;
  }>;
  packages: Array<{
    id: number;
    package_name: string;
    total_sessions: number;
    sessions_completed: number;
    status?: string;
    start_date?: string;
    expiry_date?: string;
  }>;
  credits: { total: number; used: number; remaining: number };
  booking: { limit_reached: boolean; allowed_department_ids: number[]; departments: Array<{ id: number; name: string }> };
  reports: Array<{ id: number; type: string; created_at: string; department: string; specialist_name: string; summary: string }>;
  counselling_notes: Array<{ id: number; note_date: string; note_text: string; referred_department: string; counsellor_name: string }>;
}

type PortalTab = 'appointments' | 'book' | 'scheduler' | 'reports' | 'profile';

const fmtDate = (v?: string | null) => {
  if (!v) return '—';
  const d = new Date(String(v).length <= 10 ? `${v}T00:00:00` : String(v));
  return Number.isNaN(d.getTime()) ? String(v) : d.toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' });
};
const fmtTime = (v?: string | null) => (v ? String(v).slice(0, 5) : '—');
const fmtDateTimeLocal = (v?: string | null) => (v ? `${String(v).slice(0, 10)} ${String(v).slice(11, 16)}` : '—');
const todayIso = () => {
  const d = new Date();
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
};

const STATUS_STYLES: Record<string, string> = {
  scheduled: 'bg-emerald-100 text-emerald-700',
  over: 'bg-slate-100 text-slate-600',
  completed: 'bg-slate-100 text-slate-600',
  pending: 'bg-amber-100 text-amber-700',
  auto_assigned: 'bg-emerald-100 text-emerald-700',
  assigned: 'bg-emerald-100 text-emerald-700',
  booked: 'bg-emerald-100 text-emerald-700',
  cancelled: 'bg-red-100 text-red-700',
};
const statusClass = (s?: string) => STATUS_STYLES[String(s || '').toLowerCase()] || 'bg-blue-100 text-blue-700';

async function portalFetch<T>(path: string, init?: RequestInit): Promise<{ ok: boolean; data: T | null; message?: string }> {
  try {
    const res = await authFetch(path, init);
    const data = await res.json().catch(() => null);
    if (!res.ok || !data?.success) return { ok: false, data: null, message: data?.message || `Request failed (${res.status})` };
    return { ok: true, data: data as T };
  } catch (err: any) {
    return { ok: false, data: null, message: err?.message || 'Network error' };
  }
}

export const AthletePortalView: React.FC = () => {
  const { user, changePassword } = useAuth();
  const [activeTab, setActiveTab] = useState<PortalTab>('appointments');
  const [summary, setSummary] = useState<PortalSummary | null>(null);
  const [loading, setLoading] = useState(true);
  const [loadError, setLoadError] = useState('');
  const [banner, setBanner] = useState<{ type: 'success' | 'error'; text: string } | null>(null);

  // Booking form
  const [bookDept, setBookDept] = useState('');
  const [bookDate, setBookDate] = useState(todayIso());
  const [slots, setSlots] = useState<Array<{ start: string; end: string; label: string }>>([]);
  const [slotsLoading, setSlotsLoading] = useState(false);
  const [closedMessage, setClosedMessage] = useState('');
  const [selectedSlot, setSelectedSlot] = useState('');
  const [submitting, setSubmitting] = useState(false);

  // Extension decline form
  const [declineFor, setDeclineFor] = useState<number | null>(null);
  const [declineReason, setDeclineReason] = useState<'not_extended' | 'other'>('not_extended');
  const [declineNote, setDeclineNote] = useState('');
  const [extBusy, setExtBusy] = useState<number | null>(null);

  // Self-cancel of the allotted session (legacy cancel_session_allocation.php)
  const [cancelOpen, setCancelOpen] = useState(false);
  const [cancelReason, setCancelReason] = useState('');
  const [cancelBusy, setCancelBusy] = useState(false);
  const [cancelError, setCancelError] = useState('');

  // Password form
  const [pwCurrent, setPwCurrent] = useState('');
  const [pwNew, setPwNew] = useState('');
  const [pwConfirm, setPwConfirm] = useState('');
  const [pwBusy, setPwBusy] = useState(false);
  const [pwMsg, setPwMsg] = useState<{ ok: boolean; text: string } | null>(null);

  const loadSummary = useCallback(async () => {
    const res = await portalFetch<PortalSummary>('/api/portal/summary');
    if (res.ok && res.data) {
      setSummary(res.data);
      setLoadError('');
    } else {
      setLoadError(res.message || 'Could not load your portal.');
    }
    setLoading(false);
  }, []);

  useEffect(() => {
    void loadSummary();
  }, [loadSummary]);

  const bookableDepartments = useMemo(() => {
    if (!summary) return [];
    const allowed = new Set(summary.booking.allowed_department_ids.map(Number));
    return summary.booking.departments.filter((d) => allowed.has(Number(d.id)));
  }, [summary]);

  useEffect(() => {
    if (!bookDept && bookableDepartments.length === 1) setBookDept(String(bookableDepartments[0].id));
  }, [bookableDepartments, bookDept]);

  useEffect(() => {
    let active = true;
    setSelectedSlot('');
    setSlots([]);
    setClosedMessage('');
    if (!bookDept || !bookDate) return;
    setSlotsLoading(true);
    portalFetch<{ slots: Array<{ start: string; end: string; label: string }>; closed_message?: string }>(
      `/api/portal/slots?department_id=${encodeURIComponent(bookDept)}&date=${encodeURIComponent(bookDate)}`
    ).then((res) => {
      if (!active) return;
      setSlotsLoading(false);
      if (res.ok && res.data) {
        setSlots(res.data.slots);
        setClosedMessage(res.data.closed_message || '');
      } else setBanner({ type: 'error', text: res.message || 'Could not load available slots.' });
    });
    return () => {
      active = false;
    };
  }, [bookDept, bookDate]);

  const handleSubmitRequest = async (e: React.FormEvent) => {
    e.preventDefault();
    const slot = slots.find((s) => s.start === selectedSlot);
    if (!bookDept || !bookDate || !slot) {
      setBanner({ type: 'error', text: 'Choose a department, date and time slot.' });
      return;
    }
    setSubmitting(true);
    const res = await portalFetch<{ message: string }>('/api/portal/appointment-request', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ department_id: Number(bookDept), requested_date: bookDate, slot_start: slot.start, slot_end: slot.end }),
    });
    setSubmitting(false);
    if (!res.ok) {
      setBanner({ type: 'error', text: res.message || 'Failed to submit request' });
      return;
    }
    setBanner({ type: 'success', text: res.data?.message || 'Request submitted.' });
    setSelectedSlot('');
    setActiveTab('appointments');
    await loadSummary();
  };

  const respondExtension = async (id: number, decision: 'approved' | 'rejected') => {
    setExtBusy(id);
    const res = await portalFetch<{ message: string }>('/api/portal/extension-response', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        extension_id: id,
        decision,
        reason: decision === 'rejected' ? declineReason : undefined,
        note: decision === 'rejected' ? declineNote : undefined,
      }),
    });
    setExtBusy(null);
    if (!res.ok) {
      setBanner({ type: 'error', text: res.message || 'Could not record your response.' });
      return;
    }
    setDeclineFor(null);
    setDeclineNote('');
    setBanner({ type: 'success', text: res.data?.message || 'Response recorded.' });
    await loadSummary();
  };

  const cancelAllotted = async () => {
    const reason = cancelReason.trim();
    if (!reason) {
      setCancelError('Reason is required.');
      return;
    }
    setCancelBusy(true);
    setCancelError('');
    const res = await portalFetch<{ message: string }>('/api/portal/cancel', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ reason }),
    });
    setCancelBusy(false);
    if (!res.ok) {
      setCancelError(res.message || 'Could not cancel.');
      return;
    }
    setCancelOpen(false);
    setCancelReason('');
    setBanner({ type: 'success', text: res.data?.message || 'Session cancelled.' });
    await loadSummary();
  };

  const handlePasswordChange = async (e: React.FormEvent) => {
    e.preventDefault();
    setPwMsg(null);
    if (pwNew.length < 6) return setPwMsg({ ok: false, text: 'New password must be at least 6 characters.' });
    if (pwNew !== pwConfirm) return setPwMsg({ ok: false, text: 'New passwords do not match.' });
    setPwBusy(true);
    const res = await changePassword(pwCurrent, pwNew);
    setPwBusy(false);
    setPwMsg({ ok: res.success, text: res.success ? 'Password updated.' : res.message || 'Password change failed.' });
    if (res.success) {
      setPwCurrent('');
      setPwNew('');
      setPwConfirm('');
    }
  };

  // Next 7 days of the athlete's own sessions for the scheduler tab
  const schedulerDays = useMemo(() => {
    const days: Array<{ iso: string; label: string; items: PortalSummary['appointments'] }> = [];
    const base = new Date();
    for (let i = 0; i < 7; i += 1) {
      const d = new Date(base.getFullYear(), base.getMonth(), base.getDate() + i);
      const iso = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
      days.push({
        iso,
        label: d.toLocaleDateString('en-IN', { weekday: 'short', day: '2-digit', month: 'short' }),
        items: (summary?.appointments || [])
          .filter((a) => String(a.scheduled_date).slice(0, 10) === iso)
          .sort((a, b) => String(a.scheduled_time).localeCompare(String(b.scheduled_time))),
      });
    }
    return days;
  }, [summary]);

  if (loading) {
    return (
      <div className="flex items-center justify-center py-24 text-slate-500 text-sm gap-2">
        <Loader2 className="w-4 h-4 animate-spin" /> Loading your portal…
      </div>
    );
  }

  if (!summary) {
    return (
      <div className="bg-white rounded-2xl border border-slate-200 p-8 text-center space-y-3">
        <AlertCircle className="w-8 h-8 text-amber-500 mx-auto" />
        <p className="text-sm font-bold text-slate-800">{loadError}</p>
        <button
          onClick={() => {
            setLoading(true);
            void loadSummary();
          }}
          className="px-4 py-2 rounded-xl bg-blue-600 text-white text-xs font-bold hover:bg-blue-700"
        >
          Try again
        </button>
      </div>
    );
  }

  const reg = summary.registration;
  const displayName = reg.full_name || user?.full_name || user?.email || 'Athlete';
  const categoryLabel = String(reg.category || summary.role).replace(/_/g, ' ');
  const tabs: Array<{ key: PortalTab; label: string; icon: React.ElementType }> = [
    { key: 'appointments', label: 'Appointments', icon: Calendar },
    { key: 'book', label: 'Book Appointment', icon: Plus },
    { key: 'scheduler', label: 'Scheduler', icon: Clock },
    { key: 'reports', label: 'Reports', icon: FileText },
    { key: 'profile', label: 'My Profile', icon: User },
  ];

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="bg-white rounded-2xl border border-slate-200/80 p-6 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div className="flex items-center gap-4">
          <div className="w-14 h-14 rounded-2xl bg-gradient-to-br from-blue-600 to-indigo-600 text-white font-black text-2xl flex items-center justify-center shadow-md shadow-blue-500/20">
            {String(displayName).charAt(0).toUpperCase()}
          </div>
          <div>
            <div className="flex items-center gap-2 flex-wrap">
              <h1 className="text-xl font-black text-slate-800 tracking-tight">{displayName}</h1>
              <span className="px-2.5 py-0.5 rounded-full text-3xs font-black uppercase tracking-wider bg-blue-100 text-blue-700">
                {categoryLabel}
              </span>
            </div>
            <p className="text-xs text-slate-500 mt-0.5">
              {reg.athlete_uid ? <>ID <b>{reg.athlete_uid}</b> · </> : null}
              {reg.sport_type || 'Centre for Sports Science'}
            </p>
          </div>
        </div>
        <button
          onClick={() => setActiveTab('book')}
          disabled={summary.booking.limit_reached}
          className="px-4 py-2.5 rounded-xl bg-blue-600 text-white text-xs font-bold hover:bg-blue-700 transition flex items-center gap-2 shadow-sm disabled:opacity-50 disabled:cursor-not-allowed"
        >
          <Plus className="w-4 h-4" />
          Request New Session
        </button>
      </div>

      {banner && (
        <div
          className={`p-3 rounded-xl border text-xs font-semibold flex items-center justify-between gap-3 ${
            banner.type === 'success' ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-red-50 border-red-200 text-red-700'
          }`}
        >
          <span className="flex items-center gap-2">
            {banner.type === 'success' ? <CheckCircle2 className="w-4 h-4" /> : <AlertCircle className="w-4 h-4" />}
            {banner.text}
          </span>
          <button onClick={() => setBanner(null)} className="font-bold opacity-70 hover:opacity-100">
            Dismiss
          </button>
        </div>
      )}

      {/* Session extension confirmations (legacy respond_session_extension.php) */}
      {summary.pending_extensions.map((ext) => (
        <div key={ext.id} className="p-4 bg-amber-50 border border-amber-200 rounded-2xl space-y-3 shadow-xs">
          <div className="flex items-start gap-3">
            <span className="p-2 bg-amber-100 text-amber-700 rounded-xl">
              <Clock className="w-5 h-5" />
            </span>
            <div>
              <p className="text-xs font-bold text-amber-900">Session extension confirmation</p>
              <p className="text-2xs text-amber-800 mt-0.5">
                {ext.specialist_name || 'Your specialist'}
                {ext.department_name ? ` (${ext.department_name})` : ''} extended your session from{' '}
                <b>{fmtDateTimeLocal(ext.extended_start)}</b> to <b>{fmtTime(ext.extended_end?.slice(11))}</b>. Was your
                session extended?
              </p>
            </div>
          </div>
          {declineFor === ext.id ? (
            <div className="flex flex-col sm:flex-row gap-2 sm:items-end">
              <label className="text-2xs font-bold text-amber-900 flex flex-col gap-1">
                Reason
                <select
                  value={declineReason}
                  onChange={(e) => setDeclineReason(e.target.value as 'not_extended' | 'other')}
                  className="px-3 py-1.5 rounded-lg border border-amber-300 bg-white text-xs"
                >
                  <option value="not_extended">My session was not extended</option>
                  <option value="other">Other</option>
                </select>
              </label>
              {declineReason === 'other' && (
                <input
                  value={declineNote}
                  onChange={(e) => setDeclineNote(e.target.value)}
                  placeholder="Please enter a reason"
                  className="flex-1 px-3 py-1.5 rounded-lg border border-amber-300 bg-white text-xs"
                />
              )}
              <button
                onClick={() => respondExtension(ext.id, 'rejected')}
                disabled={extBusy === ext.id}
                className="px-4 py-1.5 bg-red-600 hover:bg-red-700 text-white rounded-xl text-xs font-bold disabled:opacity-50"
              >
                Submit
              </button>
              <button onClick={() => setDeclineFor(null)} className="px-3 py-1.5 text-xs font-bold text-amber-900">
                Back
              </button>
            </div>
          ) : (
            <div className="flex items-center gap-2">
              <button
                onClick={() => respondExtension(ext.id, 'approved')}
                disabled={extBusy === ext.id}
                className="px-4 py-1.5 bg-amber-600 hover:bg-amber-700 text-white rounded-xl text-xs font-bold transition disabled:opacity-50"
              >
                Yes, confirm extension
              </button>
              <button
                onClick={() => setDeclineFor(ext.id)}
                className="px-3 py-1.5 border border-amber-300 text-amber-800 rounded-xl text-xs font-bold hover:bg-amber-100 transition"
              >
                No
              </button>
            </div>
          )}
        </div>
      ))}

      {/* Tabs */}
      <div className="flex border-b border-slate-200 bg-white rounded-t-2xl px-4 pt-3 overflow-x-auto gap-2">
        {tabs.map(({ key, label, icon: Icon }) => (
          <button
            key={key}
            onClick={() => setActiveTab(key)}
            className={`px-4 py-2.5 text-xs font-bold border-b-2 transition flex items-center gap-2 whitespace-nowrap ${
              activeTab === key ? 'border-blue-600 text-blue-600' : 'border-transparent text-slate-500 hover:text-slate-800'
            }`}
          >
            <Icon className="w-4 h-4" />
            <span>{label}</span>
          </button>
        ))}
      </div>

      {activeTab === 'appointments' && (
        <div className="bg-white rounded-b-2xl border border-t-0 border-slate-200/80 shadow-xs p-6 space-y-6">
          {summary.queue_slot && (
            <div className="p-4 rounded-xl bg-blue-50 border border-blue-100 text-xs text-blue-900">
              <p className="font-bold">Current allocation: {summary.queue_slot.appointment_status}</p>
              <p className="mt-0.5">
                {fmtDate(summary.queue_slot.appointment_date)} at {fmtTime(summary.queue_slot.appointment_time)}
                {summary.queue_slot.department_name ? ` · ${summary.queue_slot.department_name}` : ''}
                {summary.queue_slot.specialist_name ? ` · ${summary.queue_slot.specialist_name}` : ''}
              </p>
              {(() => {
                const start = Date.parse(
                  `${String(summary.queue_slot.appointment_date || '').slice(0, 10)}T${String(summary.queue_slot.appointment_time || '').slice(0, 5)}:00+05:30`
                );
                // Same rule as legacy: cancellable until 120 minutes before the session starts.
                const cancellable = Number.isFinite(start) && Date.now() <= start - 120 * 60000;
                return (
                  <div className="mt-3">
                    <button
                      type="button"
                      disabled={!cancellable}
                      onClick={() => { setCancelOpen(true); setCancelError(''); }}
                      className="px-4 py-2 rounded-xl bg-red-500 hover:bg-red-600 text-white text-xs font-bold disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                      Cancel session
                    </button>
                    {!cancellable && (
                      <p className="mt-1 text-3xs text-blue-800">Sessions can be cancelled up to 2 hours before they start.</p>
                    )}
                  </div>
                );
              })()}
            </div>
          )}

          {cancelOpen && (
            <div className="fixed inset-0 z-50 bg-slate-900/40 flex items-center justify-center p-4" onClick={() => !cancelBusy && setCancelOpen(false)}>
              <div className="bg-white rounded-2xl max-w-sm w-full p-6 space-y-3" onClick={(e) => e.stopPropagation()}>
                <h3 className="text-sm font-black text-slate-800">Cancel your session?</h3>
                <label className="block text-xs font-bold text-slate-600" htmlFor="portal-cancel-reason">Reason for cancelling</label>
                <textarea
                  id="portal-cancel-reason"
                  value={cancelReason}
                  onChange={(e) => setCancelReason(e.target.value)}
                  rows={3}
                  className="w-full text-xs p-2 border border-slate-200 rounded-xl focus:ring-2 focus:ring-red-400 outline-none"
                />
                {cancelError && <p className="text-xs text-red-600">{cancelError}</p>}
                <div className="flex gap-2 justify-end">
                  <button type="button" disabled={cancelBusy} onClick={() => setCancelOpen(false)} className="px-4 py-2 rounded-xl border border-slate-200 text-xs font-bold text-slate-600">Keep session</button>
                  <button type="button" disabled={cancelBusy} onClick={cancelAllotted} className="px-4 py-2 rounded-xl bg-red-500 text-white text-xs font-bold disabled:opacity-50">
                    {cancelBusy ? 'Cancelling…' : 'Confirm cancel'}
                  </button>
                </div>
              </div>
            </div>
          )}

          <section className="space-y-3">
            <h3 className="text-sm font-bold text-slate-800">Your appointments</h3>
            {summary.appointments.length === 0 ? (
              <div className="p-8 text-center bg-slate-50/50 rounded-xl border border-dashed border-slate-200">
                <Calendar className="w-8 h-8 text-slate-300 mx-auto mb-2" />
                <p className="text-xs font-semibold text-slate-500">No scheduled sessions found</p>
              </div>
            ) : (
              summary.appointments.map((appt) => (
                <div
                  key={appt.id}
                  className="p-4 rounded-xl border border-slate-200/80 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
                >
                  <div className="flex items-center gap-3">
                    <div className="w-14 h-12 rounded-xl bg-blue-50 text-blue-600 flex flex-col items-center justify-center font-bold">
                      <span className="text-3xs uppercase text-slate-400">{fmtDate(appt.scheduled_date).split(' ')[1]}</span>
                      <span className="text-base font-black text-blue-600">{fmtDate(appt.scheduled_date).split(' ')[0]}</span>
                    </div>
                    <div>
                      <h4 className="text-xs font-bold text-slate-800">
                        {appt.department_name || 'Session'} {appt.session_type ? `· ${appt.session_type}` : ''}
                      </h4>
                      <p className="text-2xs text-slate-500 mt-0.5">
                        {appt.specialist_name ? (
                          <>
                            With <b>{appt.specialist_name}</b> ·{' '}
                          </>
                        ) : null}
                        {fmtTime(appt.scheduled_time)}
                        {appt.end_time ? ` – ${fmtTime(appt.end_time)}` : ''}
                        {appt.appointment_type ? ` · ${appt.appointment_type}` : ''}
                      </p>
                      {appt.meeting_link && (
                        <a href={appt.meeting_link} target="_blank" rel="noreferrer" className="text-2xs font-bold text-blue-600">
                          Join online session
                        </a>
                      )}
                    </div>
                  </div>
                  <span className={`px-2.5 py-0.5 rounded-full text-3xs font-black uppercase self-start sm:self-auto ${statusClass(sessionStatus(appt))}`}>
                    {sessionStatusLabel(appt)}
                  </span>
                </div>
              ))
            )}
          </section>

          <section className="space-y-3">
            <h3 className="text-sm font-bold text-slate-800">Booking requests</h3>
            {summary.requests.length === 0 ? (
              <p className="text-xs text-slate-500">You have not requested any appointments yet.</p>
            ) : (
              <div className="overflow-x-auto">
                <table className="w-full text-xs">
                  <thead>
                    <tr className="text-left text-3xs uppercase tracking-wider text-slate-400">
                      <th className="py-2 pr-4">Date</th>
                      <th className="py-2 pr-4">Time</th>
                      <th className="py-2 pr-4">Department</th>
                      <th className="py-2 pr-4">Specialist</th>
                      <th className="py-2">Status</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {summary.requests.map((r) => (
                      <tr key={r.id}>
                        <td className="py-2 pr-4 font-semibold text-slate-700">{fmtDate(r.requested_date)}</td>
                        <td className="py-2 pr-4">
                          {fmtTime(r.slot_start_time)}
                          {r.slot_end_time ? ` – ${fmtTime(r.slot_end_time)}` : ''}
                        </td>
                        <td className="py-2 pr-4">{r.department_name || '—'}</td>
                        <td className="py-2 pr-4">{r.specialist_name || 'Awaiting HOD'}</td>
                        <td className="py-2">
                          <span className={`px-2 py-0.5 rounded-full text-3xs font-black uppercase ${statusClass(r.status)}`}>
                            {String(r.status).replace(/_/g, ' ')}
                          </span>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </section>
        </div>
      )}

      {activeTab === 'book' && (
        <div className="bg-white rounded-b-2xl border border-t-0 border-slate-200/80 shadow-xs p-6 space-y-4 max-w-2xl">
          <h3 className="text-sm font-bold text-slate-800">Book an appointment</h3>
          {summary.booking.limit_reached ? (
            <div className="p-4 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900 font-semibold">
              All sessions in your package are completed ({summary.credits.used}/{summary.credits.total}). New appointment
              booking is disabled. Please contact the front desk to renew your package.
            </div>
          ) : bookableDepartments.length === 0 ? (
            <div className="p-4 rounded-xl bg-slate-50 border border-slate-200 text-xs text-slate-600">
              You can book once the front desk refers you to a department or allocates a specialist.
            </div>
          ) : (
            <form onSubmit={handleSubmitRequest} className="space-y-4">
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <label className="text-2xs font-bold text-slate-500 uppercase tracking-wider flex flex-col gap-1">
                  Department
                  <select
                    value={bookDept}
                    onChange={(e) => setBookDept(e.target.value)}
                    className="px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-xs font-semibold text-slate-800 normal-case tracking-normal"
                  >
                    <option value="">Select department</option>
                    {bookableDepartments.map((d) => (
                      <option key={d.id} value={d.id}>
                        {d.name}
                      </option>
                    ))}
                  </select>
                </label>
                <label className="text-2xs font-bold text-slate-500 uppercase tracking-wider flex flex-col gap-1">
                  Date
                  <input
                    type="date"
                    min={todayIso()}
                    value={bookDate}
                    onChange={(e) => setBookDate(e.target.value)}
                    className="px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-xs font-semibold text-slate-800"
                  />
                </label>
              </div>
              <div>
                <p className="text-2xs font-bold text-slate-500 uppercase tracking-wider mb-2">Available slots</p>
                {!bookDept ? (
                  <p className="text-xs text-slate-500">Select a department to see open slots.</p>
                ) : slotsLoading ? (
                  <p className="text-xs text-slate-500 flex items-center gap-2">
                    <Loader2 className="w-3.5 h-3.5 animate-spin" /> Loading slots…
                  </p>
                ) : slots.length === 0 ? (
                  <p className="text-xs text-slate-500">
                    {closedMessage || 'No open slots on this date. Please choose another day.'}
                  </p>
                ) : (
                  <div className="grid grid-cols-2 sm:grid-cols-4 gap-2">
                    {slots.map((s) => (
                      <button
                        type="button"
                        key={s.start}
                        onClick={() => setSelectedSlot(s.start)}
                        className={`px-2 py-2 rounded-lg border text-xs font-bold transition ${
                          selectedSlot === s.start
                            ? 'bg-blue-600 border-blue-600 text-white'
                            : 'bg-white border-slate-200 text-slate-700 hover:border-blue-400'
                        }`}
                      >
                        {s.label}
                      </button>
                    ))}
                  </div>
                )}
              </div>
              <button
                type="submit"
                disabled={submitting || !selectedSlot}
                className="px-5 py-2.5 rounded-xl bg-blue-600 text-white text-xs font-bold hover:bg-blue-700 disabled:opacity-50 flex items-center gap-2"
              >
                {submitting && <Loader2 className="w-3.5 h-3.5 animate-spin" />}
                Submit request
              </button>
            </form>
          )}
        </div>
      )}

      {activeTab === 'scheduler' && (
        <div className="bg-white rounded-b-2xl border border-t-0 border-slate-200/80 shadow-xs p-6 space-y-4">
          <h3 className="text-sm font-bold text-slate-800">My scheduler — next 7 days</h3>
          <div className="grid grid-cols-1 md:grid-cols-7 gap-3">
            {schedulerDays.map((day) => (
              <div key={day.iso} className="p-3 bg-slate-50 rounded-xl border border-slate-200 space-y-2">
                <p className="text-xs font-bold text-slate-800">{day.label}</p>
                {day.items.length === 0 ? (
                  <p className="text-3xs text-slate-400">No sessions</p>
                ) : (
                  day.items.map((a) => (
                    <div key={a.id} className="p-2 bg-white border border-blue-100 rounded-lg text-3xs">
                      <p className="font-bold text-blue-700">{fmtTime(a.scheduled_time)}</p>
                      <p className="text-slate-600">{a.department_name || a.session_type}</p>
                      {a.specialist_name && <p className="text-slate-400">{a.specialist_name}</p>}
                    </div>
                  ))
                )}
              </div>
            ))}
          </div>
        </div>
      )}

      {activeTab === 'reports' && (
        <div className="bg-white rounded-b-2xl border border-t-0 border-slate-200/80 shadow-xs p-6 space-y-6">
          <section className="space-y-3">
            <h3 className="text-sm font-bold text-slate-800 flex items-center gap-2">
              <Activity className="w-4 h-4 text-blue-600" /> Active plan &amp; credits
            </h3>
            {summary.packages.length === 0 ? (
              <p className="text-xs text-slate-500">No package has been assigned yet.</p>
            ) : (
              <>
                <p className="text-xs text-slate-600">
                  Sessions used <b>{summary.credits.used}</b> of <b>{summary.credits.total}</b> · remaining{' '}
                  <b>{summary.credits.remaining}</b>
                </p>
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                  {summary.packages.map((p) => (
                    <div key={p.id} className="p-3 rounded-xl border border-slate-200">
                      <p className="text-xs font-bold text-slate-800">{p.package_name}</p>
                      <p className="text-2xs text-slate-500 mt-0.5">
                        {p.sessions_completed}/{p.total_sessions} sessions · {p.status || 'active'}
                        {p.expiry_date ? ` · valid till ${fmtDate(p.expiry_date)}` : ''}
                      </p>
                    </div>
                  ))}
                </div>
              </>
            )}
          </section>

          <section className="space-y-3">
            <h3 className="text-sm font-bold text-slate-800 flex items-center gap-2">
              <FileText className="w-4 h-4 text-blue-600" /> Specialist reports
            </h3>
            {summary.reports.length === 0 ? (
              <p className="text-xs text-slate-500">No specialist reports are available yet.</p>
            ) : (
              summary.reports.map((r) => (
                <div key={`${r.type}-${r.id}`} className="p-3 rounded-xl border border-slate-200 space-y-1">
                  <div className="flex items-center justify-between gap-2">
                    <p className="text-xs font-bold text-slate-800">{r.department}</p>
                    <span className="text-3xs font-mono text-slate-400">{fmtDate(r.created_at)}</span>
                  </div>
                  <p className="text-2xs text-slate-500">
                    {r.type}
                    {r.specialist_name ? <> · Signed by <b>{r.specialist_name}</b></> : null}
                  </p>
                  {r.summary && <p className="text-2xs text-slate-600 bg-slate-50 rounded-lg p-2">{r.summary}</p>}
                </div>
              ))
            )}
          </section>

          <section className="space-y-3">
            <h3 className="text-sm font-bold text-slate-800 flex items-center gap-2">
              <HeartHandshake className="w-4 h-4 text-blue-600" /> Counselling notes
            </h3>
            {summary.counselling_notes.length === 0 ? (
              <p className="text-xs text-slate-500">No counselling notes yet.</p>
            ) : (
              summary.counselling_notes.map((n) => (
                <div key={n.id} className="p-3 rounded-xl border border-slate-200 space-y-1">
                  <p className="text-2xs text-slate-400">
                    {fmtDate(n.note_date)}
                    {n.counsellor_name ? ` · ${n.counsellor_name}` : ''}
                    {n.referred_department ? ` · Referred to ${n.referred_department}` : ''}
                  </p>
                  <p className="text-xs text-slate-700 whitespace-pre-line">{n.note_text || '—'}</p>
                </div>
              ))
            )}
          </section>
        </div>
      )}

      {activeTab === 'profile' && (
        <div className="bg-white rounded-b-2xl border border-t-0 border-slate-200/80 shadow-xs p-6 grid grid-cols-1 lg:grid-cols-2 gap-8">
          <section className="space-y-3">
            <h3 className="text-sm font-bold text-slate-800">Personal details</h3>
            {[
              ['Full name', reg.full_name],
              ['Athlete ID', reg.athlete_uid],
              ['Category', categoryLabel],
              ['Sport', reg.sport_type],
              ['Date of birth', reg.dob ? fmtDate(reg.dob) : ''],
              ['Gender', reg.gender],
              ['Blood group', reg.blood_group],
              ['Phone', reg.phone],
              ['Email', reg.email],
              ['City / State', [reg.city, reg.state].filter(Boolean).join(', ')],
              ['Visit purpose', reg.visit_purpose],
              ['Registered on', fmtDate(reg.reg_date || reg.created_at)],
            ].map(([label, value]) => (
              <div key={String(label)}>
                <p className="text-3xs uppercase font-bold text-slate-400">{label}</p>
                <p className="text-xs font-semibold text-slate-800 mt-0.5">{value || '—'}</p>
              </div>
            ))}
          </section>

          <section className="space-y-3">
            <h3 className="text-sm font-bold text-slate-800 flex items-center gap-2">
              <KeyRound className="w-4 h-4 text-blue-600" /> Change password
            </h3>
            <form onSubmit={handlePasswordChange} className="space-y-3 max-w-sm">
              {[
                ['Current password', pwCurrent, setPwCurrent, 'current-password'],
                ['New password', pwNew, setPwNew, 'new-password'],
                ['Confirm new password', pwConfirm, setPwConfirm, 'new-password'],
              ].map(([label, value, setter, auto]) => (
                <label key={String(label)} className="text-2xs font-bold text-slate-500 flex flex-col gap-1">
                  {label as string}
                  <input
                    type="password"
                    autoComplete={auto as string}
                    value={value as string}
                    onChange={(e) => (setter as (v: string) => void)(e.target.value)}
                    className="px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 text-xs"
                    required
                  />
                </label>
              ))}
              {pwMsg && <p className={`text-xs font-semibold ${pwMsg.ok ? 'text-emerald-700' : 'text-red-600'}`}>{pwMsg.text}</p>}
              <button
                type="submit"
                disabled={pwBusy}
                className="px-4 py-2 rounded-xl bg-blue-600 text-white text-xs font-bold hover:bg-blue-700 disabled:opacity-50"
              >
                {pwBusy ? 'Updating…' : 'Update password'}
              </button>
            </form>
          </section>
        </div>
      )}
    </div>
  );
};
