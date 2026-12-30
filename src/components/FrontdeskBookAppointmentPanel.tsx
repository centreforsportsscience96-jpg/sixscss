import React, { useEffect, useMemo, useState } from 'react';
import { formatCategoryLabel, saveWalkinWorkflowOverride } from '../lib/walkinWorkflowService';
import {
  formatMinutesTo12h,
  formatMinutesTo24h,
  parseTimeToMinutes,
} from '../lib/schedulingRules';
import { deptSessionDefaultDurationMinutes } from '../lib/departmentHelpers';
import { DEMO_DEPARTMENTS, isSupabaseConfigured } from '../lib/supabase';
import { staffWorksInDepartment } from '../lib/staffDepartments';
import { useSpecialistStaff } from '../lib/useSpecialistStaff';
import { apiInsertRecord, apiUpdateRecord } from '../lib/db';
import { bookGroupSession, DEFAULT_GROUP_CAPACITY } from '../lib/groupSessions';
import { closedDayError, useClosedDays } from '../lib/useClosedDays';
import { ClosedDayNotice } from './ClosedDayNotice';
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
  const { departmentsList } = useAuth();
  const { staffList, loaded: staffLoaded } = useSpecialistStaff();
  const todayStr = new Date().toISOString().slice(0, 10);

  const [bookingMode, setBookingMode] = useState<'single' | 'group'>('single');
  const [appointmentType, setAppointmentType] = useState<'In-Person' | 'Online'>('In-Person');
  const [meetingPlatform, setMeetingPlatform] = useState<string>('Google Meet');
  const [meetingLink, setMeetingLink] = useState<string>('');
  const [searchQuery, setSearchQuery] = useState('');
  const [selectedPerson, setSelectedPerson] = useState<{ id: number | string; name: string } | null>(
    null
  );
  const [groupMembers, setGroupMembers] = useState<Array<{ id: number | string; name: string }>>([]);
  const [capacity, setCapacity] = useState(DEFAULT_GROUP_CAPACITY);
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

  const { closedMessage } = useClosedDays();
  const closedReason = closedMessage(bookDate);

  const departments = useMemo(() => {
    const base = departmentsList.length > 0 ? departmentsList : DEMO_DEPARTMENTS;
    return base.filter((d) => String(d.name || '').toLowerCase() !== 'it support');
  }, [departmentsList]);

  const deptObj = useMemo(
    () => departments.find((d) => String(d.id) === deptId),
    [departments, deptId]
  );

  const specialists = useMemo(
    () => staffList.filter((s) => staffWorksInDepartment(s, deptId)),
    [deptId, staffList]
  );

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
    if (!deptId || !bookDate || !deptObj || closedReason) {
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
  }, [deptId, bookDate, deptObj, unlockSlots, todayStr, closedReason]);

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
    !closedReason &&
    !isSubmitting;

  const handleBook = async () => {
    if (!canSubmit) return;
    setIsSubmitting(true);
    const closed = await closedDayError(bookDate);
    if (closed) {
      setFeedback({ text: closed, ok: false });
      setIsSubmitting(false);
      return;
    }
    if (bookingMode === 'group') {
      const saved = await bookGroupSession({
        departmentId: Number(deptId),
        staffId,
        date: bookDate,
        time: selectedTime,
        patientIds: groupMembers.map((m) => m.id),
        capacity,
      });
      setIsSubmitting(false);
      if (saved.error) {
        setFeedback({ text: saved.error, ok: false });
        return;
      }
      setFeedback({ text: `Booked a group session for ${groupMembers.length} patient(s) with ${staffName} on ${bookDate} at ${selectedTime}.`, ok: true });
      setGroupMembers([]);
      onBooked?.();
      return;
    }

    const targets = selectedPerson ? [selectedPerson] : [];
    const isOnline = appointmentType === 'Online';
    const resolvedLink = isOnline
      ? (meetingLink.trim() || 'https://meet.google.com/sixs-telehealth')
      : undefined;

    const notSaved: string[] = [];
    let saveError = '';
    for (const member of targets) {
      if (Number(member.id) > 0) {
        const saved = await apiInsertRecord('session_allocations', {
          registration_id: Number(member.id),
          staff_id: staffId,
          department_id: Number(deptId),
          scheduled_date: bookDate,
          scheduled_time: selectedTime,
          session_type: deptObj?.name || 'Consultation',
          appointment_type: isOnline ? 'Online' : 'In-Person',
          meeting_platform: isOnline ? meetingPlatform : 'Google Meet',
          meeting_link: resolvedLink || null,
          status: 'scheduled',
        });
        if (isSupabaseConfigured && !saved.success) {
          notSaved.push(member.name);
          saveError = saved.error || 'Please try again.';
          continue;
        }
      }
      saveWalkinWorkflowOverride(member.id, {
        allotted_department_id: Number(deptId),
        allotted_staff_id: staffId,
        specialist_name: staffName,
        appointment_date: bookDate,
        appointment_time: selectedTime,
        appointment_status: 'Allotted',
        appointment_type: isOnline ? 'Online' : 'In-Person',
        meeting_platform: isOnline ? meetingPlatform : undefined,
        meeting_link: resolvedLink,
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
      }
    }

    if (notSaved.length > 0) {
      setFeedback({ text: `Not booked: ${notSaved.join(', ')}. ${saveError}`, ok: false });
      setIsSubmitting(false);
      if (notSaved.length < targets.length) onBooked?.();
      return;
    }

    setFeedback({
      text: `Booked ${targets.length} ${isOnline ? 'online ' : 'in-person '}appointment(s) with ${staffName} on ${bookDate} at ${selectedTime}.`,
      ok: true,
    });
    setSelectedPerson(null);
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
        {bookingMode === 'group' && (
          <label className="mt-3 block text-sm font-semibold text-slate-600">
            Maximum patients
            <input
              type="number"
              min={1}
              max={200}
              value={capacity || ''}
              onChange={(e) => setCapacity(Number(e.target.value))}
              className="mt-2 block w-full border border-slate-200 rounded-xl px-4 py-3 text-sm bg-white focus:border-blue-500 outline-none shadow-sm"
            />
          </label>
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

      {deptId && staffLoaded && specialists.length === 0 && (
        <p className="text-sm text-amber-700 bg-amber-50 border border-amber-200 rounded-xl px-4 py-3">
          No specialist is assigned to {deptObj?.name || 'this department'} yet. IT can add one in User &amp; Access.
        </p>
      )}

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
      <ClosedDayNotice message={closedReason} />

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
            {closedReason ? 'No slots on a closed day.' : deptId ? 'No open slots left today. Check Unlock above.' : 'Choose department and date to load available slots.'}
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

      {bookingMode === 'single' && (
        <div className="space-y-3 p-4 rounded-xl bg-slate-50 border border-slate-200">
          <label className="block text-sm font-semibold text-slate-700">Meeting Mode (In-Person or Online)</label>
          <div className="grid grid-cols-2 gap-2">
            <button
              type="button"
              onClick={() => {
                setAppointmentType('In-Person');
                setMeetingLink('');
              }}
              className={`px-3 py-2.5 rounded-xl border text-xs font-bold transition ${
                appointmentType === 'In-Person'
                  ? 'bg-emerald-50 border-emerald-500 text-emerald-800 shadow-sm'
                  : 'bg-white border-slate-200 text-slate-600 hover:bg-slate-50'
              }`}
            >
              🏢 In-Person Clinic Visit
            </button>
            <button
              type="button"
              onClick={() => setAppointmentType('Online')}
              className={`px-3 py-2.5 rounded-xl border text-xs font-bold transition ${
                appointmentType === 'Online'
                  ? 'bg-violet-50 border-violet-500 text-violet-800 shadow-sm'
                  : 'bg-white border-slate-200 text-slate-600 hover:bg-slate-50'
              }`}
            >
              📹 Online (Video Call)
            </button>
          </div>

          {appointmentType === 'Online' && (
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
              <div>
                <label className="block text-xs font-bold text-violet-700 mb-1">Video Platform</label>
                <select
                  value={meetingPlatform}
                  onChange={(e) => setMeetingPlatform(e.target.value)}
                  className="w-full border border-violet-200 rounded-xl px-3 py-2 text-xs font-semibold bg-white"
                >
                  <option value="Google Meet">Google Meet</option>
                  <option value="Zoom">Zoom</option>
                  <option value="Microsoft Teams">Microsoft Teams</option>
                </select>
              </div>
              <div>
                <label className="block text-xs font-bold text-violet-700 mb-1">Meeting Link (Host/Join)</label>
                <input
                  type="url"
                  value={meetingLink}
                  onChange={(e) => setMeetingLink(e.target.value)}
                  placeholder="https://meet.google.com/..."
                  className="w-full border border-violet-200 rounded-xl px-3 py-2 text-xs bg-white"
                />
              </div>
            </div>
          )}
        </div>
      )}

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
