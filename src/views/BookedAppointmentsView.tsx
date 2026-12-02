import React, { useEffect, useMemo, useState } from 'react';
import { Calendar, Search, X } from 'lucide-react';
import { useAuth } from '../context/AuthContext';
import {
  DEMO_ATHLETES,
  DEMO_DEPARTMENTS,
  DEMO_STAFF,
  isSupabaseConfigured,
  supabase,
} from '../lib/supabase';
import { mergeRegistrationsWithOverrides } from '../lib/walkinWorkflowService';

interface BookedAppointmentItem {
  id: number | string;
  registration_id?: number | string;
  athlete_name: string;
  contact: string;
  session_count: number;
  department_name: string;
  requested_date: string;
  slot_label: string;
  status: string;
  specialist_name: string;
  created_at: string;
}

export const BookedAppointmentsView: React.FC = () => {
  const { departmentsList, usersList } = useAuth();
  const [dateFilter, setDateFilter] = useState<string>('');
  const [searchQuery, setSearchQuery] = useState<string>('');
  const [items, setItems] = useState<BookedAppointmentItem[]>([]);
  const [loading, setLoading] = useState<boolean>(false);

  const departments = departmentsList.length > 0 ? departmentsList : DEMO_DEPARTMENTS;
  const todayStr = new Date().toISOString().slice(0, 10);

  useEffect(() => {
    let active = true;

    const loadBookedAppointments = async () => {
      setLoading(true);
      try {
        let regs: any[] = mergeRegistrationsWithOverrides(DEMO_ATHLETES);
        let allocations: any[] = [];
        let reqs: any[] = [];
        let staffRows: any[] = DEMO_STAFF;

        if (isSupabaseConfigured) {
          const [regRes, saRes, stRes] = await Promise.all([
            supabase.from('registrations').select('*'),
            supabase.from('session_allocations').select('*').order('created_at', { ascending: false }),
            supabase.from('staff').select('*'),
          ]);

          if (regRes.data) {
            regs = mergeRegistrationsWithOverrides(regRes.data);
          }
          if (saRes.data) {
            allocations = saRes.data;
          }
          if (stRes.data && stRes.data.length > 0) {
            staffRows = stRes.data;
          }

          // Optional appointment_requests table if present in Supabase
          try {
            const { data: arData, error: arErr } = await supabase
              .from('appointment_requests')
              .select('*')
              .order('created_at', { ascending: false });
            if (!arErr && arData) {
              reqs = arData;
            }
          } catch {
            // Table may not exist in minimal schemas; handled via allocations + registration bookings
          }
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
            id: r.id,
            registration_id: r.registration_id,
            athlete_name: reg?.full_name || r.athlete_name || '—',
            contact,
            session_count: Number(r.session_count || 1),
            department_name: lookupDept(r.department_id, r.department_name),
            requested_date: String(r.requested_date || '').slice(0, 10),
            slot_label: slotLabel,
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
            id: sa.id,
            registration_id: sa.registration_id,
            athlete_name: reg?.full_name || sa.athlete_name || '—',
            contact,
            session_count: nextNum,
            department_name: lookupDept(sa.department_id, sa.department_name),
            requested_date: String(sa.scheduled_date || '').slice(0, 10),
            slot_label: String(sa.scheduled_time || '—').slice(0, 16),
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
  }, [departments.length, usersList.length]);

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
        r.status,
        r.specialist_name,
      ]
        .join(' ')
        .toLowerCase();
      return haystack.includes(q);
    });
  }, [items, dateFilter, searchQuery]);

  return (
    <div className="space-y-6 animate-in fade-in duration-300">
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
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {loading ? (
                <tr>
                  <td colSpan={10} className="px-4 py-12 text-center text-slate-400 font-semibold">
                    Loading booked appointments...
                  </td>
                </tr>
              ) : filteredItems.length === 0 ? (
                <tr>
                  <td colSpan={10} className="px-4 py-12 text-center text-slate-500">
                    No Booked Appointments yet.
                  </td>
                </tr>
              ) : (
                filteredItems.map((r) => {
                  const st = r.status.toLowerCase().trim();
                  const isCancelled = st === 'cancelled' || st === 'rejected';
                  const isAssigned = [
                    'assigned',
                    'auto_assigned',
                    'confirmed',
                    'scheduled',
                    'booked',
                    'allotted',
                    'completed',
                  ].includes(st);

                  const rowClass = isCancelled
                    ? 'bg-red-50/90 hover:bg-red-50'
                    : isAssigned
                    ? 'hover:bg-slate-50/80'
                    : 'appt-row-needs-assignment';

                  return (
                    <tr key={`${r.id}-${r.requested_date}-${r.slot_label}`} className={`${rowClass} transition-colors`}>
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
                          <span className="text-red-600 font-bold">Cancelled</span>
                        ) : isAssigned ? (
                          <span className="text-emerald-600 font-bold">
                            Assigned to {r.specialist_name || 'specialist'}
                          </span>
                        ) : (
                          <span className="text-orange-500 italic font-medium">
                            Pending assignment
                          </span>
                        )}
                      </td>
                      <td className="px-4 py-3 text-slate-700">
                        {r.specialist_name || '—'}
                      </td>
                      <td className="px-4 py-3 text-slate-500 text-xs whitespace-nowrap">
                        {r.created_at || '—'}
                      </td>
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
