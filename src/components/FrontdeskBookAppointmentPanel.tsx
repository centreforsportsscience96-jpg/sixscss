import React, { useEffect, useMemo, useState } from 'react';
import { formatCategoryLabel, saveWalkinWorkflowOverride } from '../lib/walkinWorkflowService';
import {
  formatMinutesTo12h,
  formatMinutesTo24h,
  parseTimeToMinutes,
} from '../lib/schedulingRules';
import { deptSessionDefaultDurationMinutes } from '../lib/departmentHelpers';
import { DEMO_DEPARTMENTS, usersToStaffList } from '../lib/supabase';
import { apiInsertRecord, apiUpdateRecord } from '../lib/db';
import { useAuth } from '../context/AuthContext';

interface FrontdeskBookAppointmentPanelProps {
  athletesList: any[];
  onBooked?: () => void;
}

interface SlotOption {
  index: number;
  originalStartMins: number;
  originalEndMins: number;
  startMins: number;
  endMins: number;
  time: string;
  label: string;
}

export const FrontdeskBookAppointmentPanel: React.FC<FrontdeskBookAppointmentPanelProps> = ({
  athletesList,
  onBooked,
}) => {
  const { departmentsList, usersList } = useAuth();
  const todayStr = new Date().toISOString().slice(0, 10);

  const [bookingMode, setBookingMode] = useState<'single' | 'group'>('single');
  const [searchQuery, setSearchQuery] = useState('');
  const [selectedPerson, setSelectedPerson] = useState<{ id: number | string; name: string } | null>(
    null
  );
  const [groupMembers, setGroupMembers] = useState<Array<{ id: number | string; name: string }>>([]);
  const [deptId, setDeptId] = useState('');
  const [bookDate, setBookDate] = useState(todayStr);
  const [unlockSlots, setUnlockSlots] = useState(false);
  const [staffId, setStaffId] = useState(0);
  const [staffName, setStaffName] = useState('');
  const [slots, setSlots] = useState<SlotOption[]>([]);
  const [selectedSlotIdx, setSelectedSlotIdx] = useState<number | null>(null);
  const [selectedTime, setSelectedTime] = useState('');
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [feedback, setFeedback] = useState<{ text: string; ok: boolean } | null>(null);

  const departments = useMemo(() => {
    const base = departmentsList.length > 0 ? departmentsList : DEMO_DEPARTMENTS;
    return base.filter((d) => String(d.name || '').toLowerCase() !== 'it support');
  }, [departmentsList]);

  const deptObj = useMemo(
    () => departments.find((d) => String(d.id) === deptId),
    [departments, deptId]
  );

  const specialists = useMemo(() => {
    if (!deptId) return [];
    const dName = String(deptObj?.name || '').toLowerCase();
    const matched = usersToStaffList(usersList).filter(
      (s) =>
        String(s.primary_department_id) === deptId ||
        (s.mapped_department_ids && s.mapped_department_ids.map(String).includes(deptId)) ||
        (dName && String(s.department_name || '').toLowerCase() === dName)
    ).map((s) => ({ id: Number(s.id), full_name: s.full_name }));

    if (matched.length > 0) return matched;

    return usersList
      .filter((u) => {
        const r = (u.role || '').toLowerCase();
        return r.includes('specialist') || r.includes('centre head');
      })
      .map((u, i) => ({ id: Number(u.id) || 600 + i, full_name: u.full_name || u.username }));
  }, [deptId, deptObj, usersList]);

  const searchMatches = useMemo(() => {
    const q = searchQuery.trim().toLowerCase();
    if (q.length < 2) return [];
    return athletesList
      .filter((a) => {
        const cat = String(a.category || '').toLowerCase();
        if (cat.includes('intern')) return false;
        return (
          String(a.full_name || '').toLowerCase().includes(q) ||
          String(a.phone || '').toLowerCase().includes(q) ||
          String(a.athlete_uid || '').toLowerCase().includes(q)
        );
      })
      .slice(0, 12);
  }, [searchQuery, athletesList]);

  useEffect(() => {
    if (!deptId || !bookDate || !deptObj) {
      setSlots([]);
      setSelectedSlotIdx(null);
      setSelectedTime('');
      return;
    }

    const duration = deptSessionDefaultDurationMinutes(deptObj.name);
    const buffer = deptObj.name.toLowerCase().includes('physio') ? 5 : 10;
    const step = Math.max(30, duration + buffer);
    const now = new Date();
    const isToday = bookDate === todayStr;
    const nowMins = now.getHours() * 60 + now.getMinutes();

    const list: SlotOption[] = [];
    let idx = 0;
    for (let start = 9 * 60; start + duration <= 19 * 60; start += step) {
      const end = start + duration;
      const isPast = isToday && start <= nowMins + 41;
      if (!isPast || unlockSlots) {
        list.push({
          index: idx,
          originalStartMins: start,
          originalEndMins: end,
          startMins: start,
          endMins: end,
          time: formatMinutesTo24h(start),
          label: `${formatMinutesTo12h(start)} - ${formatMinutesTo12h(end)}`,
        });
        idx += 1;
      }
    }
    setSlots(list);
    setSelectedSlotIdx(null);
    setSelectedTime('');
  }, [deptId, bookDate, deptObj, unlockSlots, todayStr]);

  const handleTimeInput = (newTime: string) => {
    setSelectedTime(newTime);
    if (!newTime || slots.length === 0) return;
    const newStart = parseTimeToMinutes(newTime);
    if (newStart < 0) return;
    const anchorIdx = selectedSlotIdx !== null ? selectedSlotIdx : 0;
    if (selectedSlotIdx === null) setSelectedSlotIdx(0);

    setSlots((prev) => {
      if (prev.length === 0) return prev;
      const copy = prev.map((s) => ({ ...s }));
      const anchor = copy[anchorIdx];
      if (!anchor) return prev;
      const dur = anchor.endMins - anchor.startMins;
      anchor.startMins = newStart;
      anchor.endMins = newStart + dur;
      anchor.time = formatMinutesTo24h(anchor.startMins);
      anchor.label = `${formatMinutesTo12h(anchor.startMins)} - ${formatMinutesTo12h(anchor.endMins)}`;
      for (let j = anchorIdx + 1; j < copy.length; j += 1) {
        const p = copy[j - 1];
        const c = copy[j];
        const gap = c.originalStartMins - p.originalEndMins;
        const cDur = c.originalEndMins - c.originalStartMins;
        c.startMins = p.endMins + gap;
        c.endMins = c.startMins + cDur;
        c.time = formatMinutesTo24h(c.startMins);
        c.label = `${formatMinutesTo12h(c.startMins)} - ${formatMinutesTo12h(c.endMins)}`;
      }
      return copy;
    });
  };

  const canSubmit =
    Boolean(deptId && bookDate && selectedTime && staffId > 0) &&
    (bookingMode === 'single' ? Boolean(selectedPerson) : groupMembers.length > 0) &&
    !isSubmitting;

  const handleBook = async () => {
    if (!canSubmit) return;
    setIsSubmitting(true);
    const targets = bookingMode === 'single' && selectedPerson ? [selectedPerson] : groupMembers;

    for (const member of targets) {
      saveWalkinWorkflowOverride(member.id, {
        allotted_department_id: Number(deptId),
        allotted_staff_id: staffId,
        specialist_name: staffName,
        appointment_date: bookDate,
        appointment_time: selectedTime,
        appointment_status: 'Allotted',
      });

      if (Number(member.id) > 0) {
        await apiUpdateRecord('registrations', Number(member.id), {
          allotted_department_id: Number(deptId),
          allotted_staff_id: staffId,
          specialist_name: staffName,
          appointment_date: bookDate,
          appointment_time: selectedTime,
          appointment_status: 'Allotted',
        });
        await apiInsertRecord('session_allocations', {
          registration_id: Number(member.id),
          staff_id: staffId,
          department_id: Number(deptId),
          scheduled_date: bookDate,
          scheduled_time: selectedTime,
          session_type:
            bookingMode === 'group'
              ? `Group Session - ${bookDate} ${selectedTime}`
              : deptObj?.name || 'Consultation',
          status: 'scheduled',
        });
      }
    }

    setFeedback({
      text: `Booked ${targets.length} ${bookingMode === 'group' ? 'group ' : ''}appointment(s) with ${staffName} on ${bookDate} at ${selectedTime}.`,
      ok: true,
    });
    setSelectedPerson(null);
    setGroupMembers([]);
    setIsSubmitting(false);
    onBooked?.();
  };

  return (
    <div className="max-w-2xl mx-auto bg-white/90 backdrop-blur-2xl border border-slate-200/80 rounded-2xl shadow-sm p-6 md:p-8 space-y-6">
      <div className="flex justify-between items-center border-b border-slate-100 pb-4">
        <h3 className="text-lg font-bold text-slate-700">
          {bookingMode === 'single' ? 'Single Session Booking' : 'Group Session Booking'}
        </h3>
        <button
          type="button"
          onClick={() => {
            setBookingMode((prev) => (prev === 'single' ? 'group' : 'single'));
            setSelectedPerson(null);
            setGroupMembers([]);
          }}
          className="bg-blue-50 text-blue-600 hover:bg-blue-100 px-4 py-2 rounded-xl text-xs font-bold transition shadow-sm border border-blue-200"
        >
          {bookingMode === 'single' ? 'Book Group sessions' : 'Book Single Session'}
        </button>
      </div>

      {feedback && (
        <div
          className={`rounded-xl px-4 py-3 text-sm font-medium border ${
            feedback.ok
              ? 'bg-emerald-50 text-emerald-800 border-emerald-200'
              : 'bg-red-50 text-red-800 border-red-200'
          }`}
        >
          {feedback.text}
        </div>
      )}

      <div>
        <label className="block text-sm font-semibold text-slate-600 mb-2">
          {bookingMode === 'single' ? 'Person' : 'People'}
        </label>
        <input
          type="text"
          value={searchQuery}
          onChange={(e) => setSearchQuery(e.target.value)}
          placeholder="Type name (min. 2 characters)…"
          className="w-full border border-slate-200 rounded-xl px-4 py-3 text-sm text-[#0a192f] focus:border-blue-500 outline-none shadow-sm"
        />

        {searchMatches.length > 0 && (
          <ul className="mt-2 border border-slate-200 rounded-xl bg-white shadow-lg max-h-48 overflow-y-auto">
            {searchMatches.map((c) => (
              <li
                key={String(c.id)}
                onClick={() => {
                  if (bookingMode === 'single') {
                    setSelectedPerson({ id: c.id, name: c.full_name });
                  } else if (!groupMembers.some((m) => String(m.id) === String(c.id))) {
                    setGroupMembers((prev) => [...prev, { id: c.id, name: c.full_name }]);
                  }
                  setSearchQuery('');
                }}
                className="px-4 py-2.5 hover:bg-blue-50 cursor-pointer text-sm border-b border-slate-100 last:border-0"
              >
                {c.full_name} ({formatCategoryLabel(c.category)})
              </li>
            ))}
          </ul>
        )}

        {bookingMode === 'single' && selectedPerson && (
          <p className="mt-2 text-sm text-emerald-700 font-semibold">
            Selected: {selectedPerson.name}
          </p>
        )}

        {bookingMode === 'group' && (
          <div className="flex flex-wrap gap-2 min-h-[2.5rem] p-3 mt-3 bg-slate-50 border border-slate-200 rounded-xl">
            {groupMembers.length === 0 ? (
              <span className="text-slate-400 text-xs self-center">
                No people selected yet. Search and select above.
              </span>
            ) : (
              groupMembers.map((m) => (
                <span
                  key={String(m.id)}
                  className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-blue-50 text-blue-700 border border-blue-200 text-xs font-semibold"
                >
                  {m.name}
                  <button
                    type="button"
                    onClick={() =>
                      setGroupMembers((prev) =>
                        prev.filter((x) => String(x.id) !== String(m.id))
                      )
                    }
                    className="text-blue-400 hover:text-blue-700 ml-1"
                  >
                    ✕
                  </button>
                </span>
              ))
            )}
          </div>
        )}
      </div>

      <div>
        <label className="block text-sm font-semibold text-slate-600 mb-2">Department</label>
        <select
          value={deptId}
          onChange={(e) => {
            setDeptId(e.target.value);
            setStaffId(0);
            setStaffName('');
          }}
          className="w-full border border-slate-200 rounded-xl px-4 py-3 text-sm bg-white focus:border-blue-500 outline-none shadow-sm"
        >
          <option value="">— Select department —</option>
          {departments.map((d) => (
            <option key={d.id} value={String(d.id)}>
              {d.name}
            </option>
          ))}
        </select>
      </div>

      {deptId && specialists.length > 0 && (
        <div>
          <label className="block text-sm font-semibold text-slate-600 mb-2">Specialist</label>
          <div className="flex flex-wrap gap-2">
            {specialists.map((s) => (
              <button
                key={s.id}
                type="button"
                onClick={() => {
                  setStaffId(s.id);
                  setStaffName(s.full_name);
                }}
                className={`px-3 py-2 rounded-lg border text-sm font-semibold transition ${
                  staffId === s.id
                    ? 'border-blue-500 bg-blue-100 text-blue-800'
                    : 'border-slate-300 text-slate-600 hover:border-blue-500 hover:bg-blue-50'
                }`}
              >
                {s.full_name}
              </button>
            ))}
          </div>
        </div>
      )}

      <div>
        <label className="block text-sm font-semibold text-slate-600 mb-2">Appointment date</label>
        <input
          type="date"
          min={todayStr}
          value={bookDate}
          onChange={(e) => setBookDate(e.target.value)}
          className="w-full border border-slate-200 rounded-xl px-4 py-3 text-sm bg-white focus:border-blue-500 outline-none shadow-sm"
        />
      </div>

      <div className="flex items-center gap-2">
        <input
          type="checkbox"
          id="spUnlockSlots"
          checked={unlockSlots}
          onChange={(e) => setUnlockSlots(e.target.checked)}
          className="rounded border-slate-300 text-blue-600"
        />
        <label htmlFor="spUnlockSlots" className="text-sm text-slate-600 cursor-pointer">
          Unlock closed / past same-day slots (if booking today)
        </label>
      </div>

      <div>
        <label className="block text-sm font-semibold text-slate-600 mb-2">Time slot</label>
        {slots.length > 0 ? (
          <div className="flex flex-wrap gap-2">
            {slots.map((s) => (
              <button
                key={s.index}
                type="button"
                onClick={() => {
                  setSelectedSlotIdx(s.index);
                  setSelectedTime(s.time.slice(0, 5));
                }}
                className={`px-3 py-2 rounded-lg border text-sm font-semibold transition ${
                  selectedSlotIdx === s.index
                    ? 'bg-[#005af5] text-white border-[#005af5]'
                    : 'border-slate-300 text-slate-600 hover:border-blue-500 hover:bg-blue-50'
                }`}
              >
                {s.label}
              </button>
            ))}
          </div>
        ) : (
          <p className="text-slate-500 text-sm">
            {deptId ? 'No open slots left today. Check Unlock above.' : 'Choose department and date to load available slots.'}
          </p>
        )}
      </div>

      <div>
        <label className="block text-sm font-semibold text-slate-600 mb-2">
          Start Time (editable)
        </label>
        <input
          type="time"
          value={selectedTime}
          onChange={(e) => handleTimeInput(e.target.value)}
          className="w-full border border-slate-200 rounded-xl px-4 py-3 text-sm text-[#0a192f] bg-white focus:border-blue-500 outline-none shadow-sm"
        />
      </div>

      <button
        type="button"
        disabled={!canSubmit}
        onClick={() => void handleBook()}
        className="w-full py-3 rounded-xl bg-[#005af5] hover:bg-blue-600 text-white font-bold shadow-md transition disabled:opacity-50 disabled:cursor-not-allowed text-sm"
      >
        {isSubmitting ? 'Booking appointment...' : 'Book appointment'}
      </button>
    </div>
  );
};
