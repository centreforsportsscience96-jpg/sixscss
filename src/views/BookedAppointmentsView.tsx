import React, { useEffect, useMemo, useState } from 'react';
import { Calendar, Search, X } from 'lucide-react';
import { useAuth } from '../context/AuthContext';
import {
  DEMO_ATHLETES,
  DEMO_DEPARTMENTS,
  filterStaffByExistingUsers,
  usersToStaffList,
} from '../lib/supabase';
import { apiGetTableResult } from '../lib/db';
import { mergeRegistrationsWithOverrides, saveWalkinWorkflowOverride } from '../lib/walkinWorkflowService';
import { AppointmentRef, canChangeAppointments, cancelAppointment, clearPatientBooking } from '../lib/appointmentChanges';
import { CancelAppointmentModal, ChangeSpecialistModal } from '../components/AppointmentChangeModals';
import { localToday } from '../lib/closedDays';
import { sessionStatus } from '../lib/schedulingRules';
import { isSupabaseConfigured } from '../lib/supabase';

interface BookedAppointmentItem {
  id: number | string;
  registration_id?: number | string;
  athlete_name: string;
  contact: string;
  session_count: number;
  department_name: string;
  requested_date: string;
  slot_label: string;
  end_time?: string | null;
  status: string;
  specialist_name: string;
  created_at: string;
  /** 'request' rows are not appointments yet; 'patient' rows exist only on the patient's record */
  source: 'request' | 'appointment' | 'patient';
  staff_id?: number | null;
  department_id?: number | null;
  cancellation_reason?: string;
}

const ASSIGNED = ['assigned', 'auto_assigned', 'confirmed', 'scheduled', 'booked', 'allotted', 'in_progress', 'completed'];

/** Without a specialist the booking still needs action, so it stays "waiting" after its time has passed. */
function bookingStatus(r: BookedAppointmentItem): { kind: 'cancelled' | 'waiting' | 'over' | 'assigned'; label: string } {
  const timing = sessionStatus({ status: r.status, scheduled_date: r.requested_date, scheduled_time: r.slot_label, end_time: r.end_time, department_name: r.department_name });
  if (timing === 'cancelled') return { kind: 'cancelled', label: 'Cancelled' };
  if (!ASSIGNED.includes(r.status.toLowerCase().trim())) return { kind: 'waiting', label: 'Waiting for specialist' };
  if (timing === 'over') return { kind: 'over', label: 'Session over' };
  return { kind: 'assigned', label: `Assigned to ${r.specialist_name || 'specialist'}` };
}

export const BookedAppointmentsView: React.FC = () => {
  const { departmentsList, usersList, role } = useAuth();
  const [dateFilter, setDateFilter] = useState<string>('');
  const [searchQuery, setSearchQuery] = useState<string>('');
  const [items, setItems] = useState<BookedAppointmentItem[]>([]);
  const [loading, setLoading] = useState<boolean>(false);
  const [version, setVersion] = useState(0);
  const [notice, setNotice] = useState<string | null>(null);
  const [dialog, setDialog] = useState<{ kind: 'change' | 'cancel'; item: BookedAppointmentItem } | null>(null);
  const canChange = canChangeAppointments(role);

  const departments = departmentsList.length > 0 ? departmentsList : DEMO_DEPARTMENTS;
  const todayStr = localToday();

  useEffect(() => {
    let active = true;

    const loadBookedAppointments = async () => {
      setLoading(true);
      try {
        let regs: any[] = mergeRegistrationsWithOverrides(DEMO_ATHLETES);
        let allocations: any[] = [];
        let reqs: any[] = [];
        let staffRows: any[] = usersToStaffList(usersList);

        const [regRes, saRes, stRes, arRes] = await Promise.all([
          apiGetTableResult<any>('registrations', { orderBy: 'created_at', ascending: false }),
          apiGetTableResult<any>('session_allocations', { orderBy: 'created_at', ascending: false }),
          apiGetTableResult<any>('staff'),
          apiGetTableResult<any>('appointment_requests', { orderBy: 'created_at', ascending: false }),
        ]);

        if (regRes.success) {
          // Only what is saved: a booking remembered by this browser alone holds no slot
          regs = isSupabaseConfigured ? regRes.data : mergeRegistrationsWithOverrides(regRes.data);
        }
        if (saRes.success) {
          allocations = saRes.data;
        }
        if (stRes.success && stRes.data.length > 0) {
          const validStaff = filterStaffByExistingUsers(stRes.data, usersList);
          if (validStaff.length > 0) staffRows = validStaff;
        }
        if (arRes.success) {
          reqs = arRes.data;
        }

        if (!active) return;

        const lookupReg = (rid: any) =>
          regs.find((r) => String(r.id) === String(rid));
        const lookupDept = (did: any, fallback?: string) =>
          departments.find((d) => String(d.id) === String(did))?.name || fallback || '—';
        const lookupStaff = (sid: any, fallback?: string) => {
          if (fallback && String(fallback).trim()) return String(fallback).trim();
          const st = staffRows.find((s) => String(s.id ?? s.staff_id) === String(sid));
          if (st?.full_name) return st.full_name;
          const u = usersList.find((usr) => String(usr.id) === String(sid));
          return u?.full_name || '';
        };

        const combined: BookedAppointmentItem[] = [];
        const seenKeys = new Set<string>();

        // 1. Primary appointment_requests rows
        for (const r of reqs) {
          const reg = lookupReg(r.registration_id);
          const contact = String(reg?.phone || reg?.email || '—').trim() || '—';
          const ss = typeof r.slot_start_time === 'string' ? r.slot_start_time.slice(0, 5) : '';
          const se = typeof r.slot_end_time === 'string' ? r.slot_end_time.slice(0, 5) : '';
          const slotLabel = ss ? (se ? `${ss} - ${se}` : ss) : String(r.slot_label || '—');
          const key = `ar_${r.id}`;
          seenKeys.add(key);

          combined.push({
            source: 'request',
            id: r.id,
            registration_id: r.registration_id,
            athlete_name: reg?.full_name || r.athlete_name || '—',
            contact,
            session_count: Number(r.session_count || 1),
            department_name: lookupDept(r.department_id, r.department_name),
            requested_date: String(r.requested_date || '').slice(0, 10),
            slot_label: slotLabel,
            end_time: r.slot_end_time,
            status: String(r.status || 'pending'),
            specialist_name: lookupStaff(r.assigned_staff_id, r.specialist_name),
            created_at: String(r.created_at || r.requested_date || '').slice(0, 19).replace('T', ' '),
          });
        }

        // 2. Session allocations (scheduled / completed / pending assignment)
        const sessionCounters = new Map<string, number>();
        const orderedAllocs = [...allocations].reverse();
        for (const sa of orderedAllocs) {
          const cntKey = `${sa.registration_id}_${sa.department_id}`;
          const nextNum = (sessionCounters.get(cntKey) || 0) + 1;
          sessionCounters.set(cntKey, nextNum);

          const reg = lookupReg(sa.registration_id);
          const contact = String(reg?.phone || reg?.email || '—').trim() || '—';
          const spec = lookupStaff(sa.staff_id, sa.specialist_name);
          const rawStatus = String(sa.status || (spec ? 'assigned' : 'pending')).toLowerCase();
          const normalizedStatus =
            rawStatus === 'scheduled' && spec ? 'assigned' : rawStatus;

          combined.unshift({
            source: 'appointment',
            staff_id: Number(sa.staff_id) || null,
            department_id: Number(sa.department_id) || null,
            cancellation_reason: sa.cancellation_reason || '',
            id: sa.id,
            registration_id: sa.registration_id,
            athlete_name: reg?.full_name || sa.athlete_name || '—',
            contact,
            session_count: nextNum,
            department_name: lookupDept(sa.department_id, sa.department_name),
            requested_date: String(sa.scheduled_date || '').slice(0, 10),
            slot_label: String(sa.scheduled_time || '—').slice(0, 16),
            end_time: sa.end_time,
            status: normalizedStatus,
            specialist_name: spec,
            created_at: String(sa.created_at || sa.scheduled_date || '').slice(0, 19).replace('T', ' '),
          });
        }

        // 3. Walk-in initial bookings created locally via Front Desk workflow overrides
        for (const reg of regs) {
          const hasBooking =
            Boolean(reg.appointment_date && reg.appointment_date !== '0000-00-00') &&
            Number(reg.allotted_department_id) > 0;
          if (!hasBooking) continue;

          const dup = combined.some(
            (c) =>
              String(c.registration_id) === String(reg.id) &&
              c.requested_date === String(reg.appointment_date).slice(0, 10)
          );
          if (dup) continue;

          const spec = lookupStaff(reg.allotted_staff_id, reg.specialist_name);
          combined.push({
            source: 'patient',
            id: reg.id,
            registration_id: reg.id,
            athlete_name: reg.full_name || '—',
            contact: String(reg.phone || reg.email || '—').trim() || '—',
            session_count: 1,
            department_name: lookupDept(reg.allotted_department_id, reg.referred_to_department),
            requested_date: String(reg.appointment_date || '').slice(0, 10),
            slot_label: String(reg.appointment_time || '—').slice(0, 16),
            status: spec ? 'assigned' : String(reg.appointment_status || 'pending').toLowerCase(),
            specialist_name: spec,
            created_at: String(reg.reg_date || reg.created_at || reg.appointment_date || '')
              .slice(0, 19)
              .replace('T', ' '),
          });
        }

        setItems(combined);
      } catch (err) {
        console.warn('BookedAppointmentsView load notice:', err);
      } finally {
        if (active) setLoading(false);
      }
    };

    void loadBookedAppointments();
    return () => {
      active = false;
    };
  }, [departments.length, usersList.length, version]);

  const todayCount = useMemo(
    () =>
      items.filter((r) => {
        const st = r.status.toLowerCase();
        return r.requested_date === todayStr && st !== 'cancelled' && st !== 'rejected';
      }).length,
    [items, todayStr]
  );

  const filteredItems = useMemo(() => {
    const q = searchQuery.trim().toLowerCase();
    return items.filter((r) => {
      if (dateFilter && r.requested_date !== dateFilter) return false;
      if (!q) return true;
      const haystack = [
        String(r.id),
        r.athlete_name,
        r.contact,
        r.department_name,
        r.requested_date,
        r.slot_label,
        bookingStatus(r).label,
        r.specialist_name,
      ]
        .join(' ')
        .toLowerCase();
      return haystack.includes(q);
    });
  }, [items, dateFilter, searchQuery]);

  const refOf = (r: BookedAppointmentItem): AppointmentRef => ({
    id: Number(r.id),
    patient: r.athlete_name,
    date: r.requested_date,
    time: r.slot_label,
    staffId: r.staff_id ?? null,
    specialist: r.specialist_name,
    departmentId: r.department_id ?? null,
    department: r.department_name,
  });

  const handleCancel = async (r: BookedAppointmentItem, reason: string): Promise<string | null> => {
    const { error } =
      r.source === 'patient'
        ? await clearPatientBooking(Number(r.registration_id), r.requested_date, reason)
        : await cancelAppointment(Number(r.id), reason);
    if (error) return error;
    if (r.source === 'patient') {
      // This booking may also be remembered in this browser
      saveWalkinWorkflowOverride(Number(r.registration_id), { appointment_date: null, appointment_time: null, appointment_status: 'Cancelled' });
    }
    setNotice(`The appointment of ${r.athlete_name} on ${r.requested_date} is cancelled.`);
    setVersion((v) => v + 1);
    return null;
  };

  return (
    <div className="space-y-6 animate-in fade-in duration-300">
      {notice && (
        <div role="status" className="flex items-center justify-between rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-semibold text-emerald-800">
          <span>{notice}</span>
          <button type="button" aria-label="Close message" onClick={() => setNotice(null)}><X size={14} /></button>
        </div>
      )}
      {dialog?.kind === 'change' && (
        <ChangeSpecialistModal
          appointment={refOf(dialog.item)}
          departments={departments.filter((d) => d.name.toLowerCase() !== 'it support').map((d) => ({ id: Number(d.id), name: d.name }))}
          onClose={() => setDialog(null)}
          onDone={(message) => {
            setNotice(message);
            setVersion((v) => v + 1);
          }}
        />
      )}
      {dialog?.kind === 'cancel' && (
        <CancelAppointmentModal
          appointment={refOf(dialog.item)}
          onConfirm={(reason) => handleCancel(dialog.item, reason)}
          onClose={() => setDialog(null)}
        />
      )}

      {/* Header matching legacy-php/frontdesk_appointment_requests.php lines 214-240 */}
      <div className="bg-white/80 backdrop-blur border border-slate-200/80 rounded-2xl p-5 flex flex-wrap items-center justify-between gap-4 shadow-sm">
        <div>
          <h2 className="text-xl md:text-2xl font-black text-[#0a192f]">Booked Appointments</h2>
          <p className="text-xs text-slate-500 mt-1">
            Athlete booking requests. Rows in{' '}
            <span className="text-red-600 font-semibold">red</span> are still waiting for the
            department HOD to assign a specialist.
          </p>
        </div>

        <div className="flex items-center gap-3 w-full md:w-auto">
          <div className="relative shrink-0">
            <input
              type="date"
              value={dateFilter}
              onChange={(e) => setDateFilter(e.target.value)}
              className="pl-3 pr-8 py-2 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:bg-white focus:border-blue-500 outline-none shadow-sm cursor-pointer text-slate-600 font-semibold"
            />
            {dateFilter && (
              <button
                type="button"
                onClick={() => setDateFilter('')}
                className="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 font-bold text-xs"
                title="Clear date filter"
              >
                <X size={13} />
              </button>
            )}
          </div>

          <div className="relative flex-1 md:w-72">
            <Search
              size={15}
              className="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400"
            />
            <input
              type="text"
              value={searchQuery}
              onChange={(e) => setSearchQuery(e.target.value)}
              placeholder="Search athlete, ID, department or specialist..."
              className="w-full pl-9 pr-4 py-2 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:bg-white focus:border-blue-500 outline-none shadow-sm"
            />
          </div>
        </div>
      </div>

      {/* KPI Section matching legacy-php/frontdesk_appointment_requests.php lines 245-259 */}
      <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div className="bg-white/90 backdrop-blur p-4 rounded-2xl border border-slate-200/70 shadow-sm flex items-center gap-4 hover:shadow-md transition-all">
          <div className="p-3 bg-blue-50 text-blue-600 rounded-xl">
            <Calendar size={22} />
          </div>
          <div>
            <p className="text-[10px] font-bold text-slate-400 uppercase tracking-widest">
              Today&apos;s Bookings
            </p>
            <p className="text-2xl font-black text-[#0a192f]">{todayCount}</p>
          </div>
        </div>
      </div>

      {/* Requests Table matching legacy-php/frontdesk_appointment_requests.php lines 261-332 */}
      <div className="bg-white/95 border border-slate-200/80 rounded-2xl shadow-sm overflow-hidden">
        <div className="overflow-x-auto">
          <table className="min-w-full text-left text-sm">
            <thead className="bg-slate-50 text-slate-600 text-xs uppercase tracking-wider border-b border-slate-100">
              <tr>
                <th className="px-4 py-3 font-semibold">ID</th>
                <th className="px-4 py-3 font-semibold">Athlete</th>
                <th className="px-4 py-3 font-semibold">Contact</th>
                <th className="px-4 py-3 font-semibold">Session #</th>
                <th className="px-4 py-3 font-semibold">Department</th>
                <th className="px-4 py-3 font-semibold">Requested date</th>
                <th className="px-4 py-3 font-semibold">Time slot</th>
                <th className="px-4 py-3 font-semibold">Status</th>
                <th className="px-4 py-3 font-semibold">Assigned specialist</th>
                <th className="px-4 py-3 font-semibold">Submitted</th>
                {canChange && <th className="px-4 py-3 font-semibold">Actions</th>}
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {loading ? (
                <tr>
                  <td colSpan={11} className="px-4 py-12 text-center text-slate-400 font-semibold">
                    Loading booked appointments...
                  </td>
                </tr>
              ) : filteredItems.length === 0 ? (
                <tr>
                  <td colSpan={11} className="px-4 py-12 text-center text-slate-500">
                    No Booked Appointments yet.
                  </td>
                </tr>
              ) : (
                filteredItems.map((r) => {
                  const st = r.status.toLowerCase().trim();
                  const { kind, label } = bookingStatus(r);
                  const isCancelled = kind === 'cancelled';

                  const isOpen = !isCancelled && st !== 'completed' && r.source !== 'request';
                  const canMove = isOpen && r.source === 'appointment' && st !== 'in_progress' && r.requested_date >= todayStr;

                  const rowClass = isCancelled
                    ? 'bg-red-50/90 hover:bg-red-50'
                    : kind !== 'waiting'
                    ? 'hover:bg-slate-50/80'
                    : 'appt-row-needs-assignment';

                  return (
                    <tr key={`${r.source}-${r.id}`} className={`${rowClass} transition-colors`}>
                      <td className="px-4 py-3 font-mono text-xs">{r.id}</td>
                      <td className="px-4 py-3 font-semibold text-[#0a192f]">{r.athlete_name}</td>
                      <td className="px-4 py-3 text-slate-600">{r.contact}</td>
                      <td className="px-4 py-3 font-bold text-blue-600">
                        <span className="px-2 py-0.5 rounded bg-blue-50 border border-blue-100">
                          #{r.session_count}
                        </span>
                      </td>
                      <td className="px-4 py-3 text-slate-700">{r.department_name}</td>
                      <td className="px-4 py-3 whitespace-nowrap text-slate-700">
                        {r.requested_date || '—'}
                      </td>
                      <td className="px-4 py-3 whitespace-nowrap text-slate-700">{r.slot_label}</td>
                      <td className="px-4 py-3">
                        {isCancelled ? (
                          <>
                            <span className="text-red-600 font-bold">{label}</span>
                            {r.cancellation_reason && <span className="block text-xs text-slate-600">{r.cancellation_reason}</span>}
                          </>
                        ) : (
                          <span
                            className={
                              kind === 'over' ? 'text-slate-600 font-bold'
                                : kind === 'assigned' ? 'text-emerald-600 font-bold'
                                : 'text-red-600 font-bold'
                            }
                          >
                            {label}
                          </span>
                        )}
                      </td>
                      <td className="px-4 py-3 text-slate-700">
                        {r.specialist_name || '—'}
                      </td>
                      <td className="px-4 py-3 text-slate-500 text-xs whitespace-nowrap">
                        {r.created_at || '—'}
                      </td>
                      {canChange && (
                        <td className="px-4 py-3">
                          <div className="flex flex-col items-start gap-1.5 whitespace-nowrap">
                            {canMove && (
                              <button
                                type="button"
                                onClick={() => setDialog({ kind: 'change', item: r })}
                                className="px-3 py-1.5 rounded-lg border border-blue-200 bg-blue-50 text-xs font-bold text-blue-700 hover:bg-blue-100"
                              >
                                Change specialist
                              </button>
                            )}
                            {isOpen && (
                              <button
                                type="button"
                                onClick={() => setDialog({ kind: 'cancel', item: r })}
                                className="px-3 py-1.5 rounded-lg border border-rose-200 bg-rose-50 text-xs font-bold text-rose-700 hover:bg-rose-100"
                              >
                                Cancel
                              </button>
                            )}
                            {!isOpen && <span className="text-xs text-slate-500">{r.source === 'request' ? 'Request only' : '—'}</span>}
                          </div>
                        </td>
                      )}
                    </tr>
                  );
                })
              )}
            </tbody>
          </table>
        </div>
      </div>

      {/* Pulse animation matching legacy-php/frontdesk_appointment_requests.php lines 200-207 */}
      <style>{`
        @keyframes apptRowAlert {
          0%, 100% { box-shadow: inset 0 0 0 1px rgba(220, 38, 38, 0.45); }
          50% { box-shadow: inset 0 0 0 2px rgba(220, 38, 38, 0.75); }
        }
        .appt-row-needs-assignment {
          animation: apptRowAlert 2s ease-in-out infinite;
          background-color: rgba(254, 242, 242, 0.95);
        }
      `}</style>
    </div>
  );
};
