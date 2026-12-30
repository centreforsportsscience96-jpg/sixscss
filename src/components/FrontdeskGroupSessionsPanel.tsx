import React, { useEffect, useMemo, useState } from 'react';
import { formatCategoryLabel } from '../lib/walkinWorkflowService';
import {
  formatMinutesTo12h,
  formatMinutesTo24h,
  parseTimeToMinutes,
} from '../lib/schedulingRules';
import { deptSessionDefaultDurationMinutes } from '../lib/departmentHelpers';
import { staffWorksInDepartment } from '../lib/staffDepartments';
import { bookGroupSession, DEFAULT_GROUP_CAPACITY } from '../lib/groupSessions';
import { closedDayError, useClosedDays } from '../lib/useClosedDays';
import { ClosedDayNotice } from './ClosedDayNotice';

export interface GroupSessionRecord {
  id: number | string;
  group_name?: string;
  name?: string;
  title?: string;
  scheduled_date?: string;
  date?: string;
  scheduled_time?: string;
  time?: string;
  department_id?: number;
  assigned_staff_id?: number | null;
  specialist_name?: string;
  coach_specialist?: string;
  lead_staff_name?: string;
  athlete_names?: string;
  athlete_count?: number;
  enrolled?: number;
  member_ids?: Array<number | string>;
  capacity?: number;
  status?: string;
}

interface FrontdeskGroupSessionsPanelProps {
  athletesList: any[];
  departmentsList: any[];
  staffList: any[];
  groupSessionsList: GroupSessionRecord[];
  onGroupSessionCreated: (created: GroupSessionRecord, memberAllocations: any[]) => void;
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

const LOCAL_GROUP_SESSIONS_KEY = 'sixs_frontdesk_group_sessions_v1';

export function loadLocalGroupSessions(): GroupSessionRecord[] {
  try {
    const raw = localStorage.getItem(LOCAL_GROUP_SESSIONS_KEY);
    if (!raw) return [];
    const parsed = JSON.parse(raw);
    return Array.isArray(parsed) ? parsed : [];
  } catch {
    return [];
  }
}

export function saveLocalGroupSessions(rows: GroupSessionRecord[]): void {
  try {
    localStorage.setItem(LOCAL_GROUP_SESSIONS_KEY, JSON.stringify(rows));
  } catch (err) {
    console.warn('Could not persist group sessions:', err);
  }
}

export const FrontdeskGroupSessionsPanel: React.FC<FrontdeskGroupSessionsPanelProps> = ({
  athletesList,
  departmentsList,
  staffList,
  groupSessionsList,
  onGroupSessionCreated,
}) => {
  const todayStr = new Date().toISOString().slice(0, 10);

  const [searchQuery, setSearchQuery] = useState('');
  const [selectedMembers, setSelectedMembers] = useState<Array<{ id: number | string; name: string }>>([]);
  const [selectedDeptId, setSelectedDeptId] = useState<string>('');
  const [selectedDate, setSelectedDate] = useState<string>(todayStr);
  const [unlockSlots, setUnlockSlots] = useState<boolean>(false);
  const [selectedStaffId, setSelectedStaffId] = useState<number>(0);
  const [selectedStaffName, setSelectedStaffName] = useState<string>('');
  const [slots, setSlots] = useState<SlotOption[]>([]);
  const [selectedSlotIdx, setSelectedSlotIdx] = useState<number | null>(null);
  const [selectedTime, setSelectedTime] = useState<string>('');
  const [capacity, setCapacity] = useState<number>(DEFAULT_GROUP_CAPACITY);
  const [isSubmitting, setIsSubmitting] = useState<boolean>(false);
  const [feedback, setFeedback] = useState<{ text: string; ok: boolean } | null>(null);

  const availableDepartmentSpecialists = useMemo(
    () =>
      selectedDeptId
        ? staffList
            .filter((s) => s.is_active !== false && staffWorksInDepartment(s, selectedDeptId))
            .map((s) => ({ staff_id: Number(s.id), full_name: String(s.full_name || '') }))
        : [],
    [selectedDeptId, staffList]
  );

  // People search dropdown (triggered at 2+ characters like legacy PHP)
  const searchMatches = useMemo(() => {
    const q = searchQuery.trim().toLowerCase();
    if (q.length < 2) return [];
    return athletesList
      .filter((a) => {
        const name = String(a.full_name || '').toLowerCase();
        const phone = String(a.phone || '').toLowerCase();
        const uid = String(a.athlete_uid || '').toLowerCase();
        return name.includes(q) || phone.includes(q) || uid.includes(q);
      })
      .slice(0, 12);
  }, [searchQuery, athletesList]);

  const selectedDeptObj = useMemo(
    () => departmentsList.find((d) => String(d.id) === selectedDeptId),
    [departmentsList, selectedDeptId]
  );

  const { closedMessage } = useClosedDays();
  const closedReason = closedMessage(selectedDate);

  // Build available time slots whenever specialist / date / unlock changes
  useEffect(() => {
    if (!selectedStaffId || !selectedDate || !selectedDeptObj || closedReason) {
      setSlots([]);
      setSelectedSlotIdx(null);
      setSelectedTime('');
      return;
    }

    const duration = deptSessionDefaultDurationMinutes(selectedDeptObj.name);
    const buffer = selectedDeptObj.name.toLowerCase().includes('physio') ? 5 : 10;
    const step = Math.max(30, duration + buffer);
    const now = new Date();
    const isToday = selectedDate === todayStr;
    const nowMins = now.getHours() * 60 + now.getMinutes();

    const generated: SlotOption[] = [];
    let idx = 0;
    for (let start = 9 * 60; start + duration <= 19 * 60; start += step) {
      const end = start + duration;
      const isPastSameDay = isToday && start <= nowMins + 41;
      if (!isPastSameDay || unlockSlots) {
        generated.push({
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

    setSlots(generated);
    setSelectedSlotIdx(null);
    setSelectedTime('');
  }, [selectedStaffId, selectedDate, selectedDeptObj, unlockSlots, todayStr, closedReason]);

  // Reset specialist & slot when department or date changes
  const handleDeptOrDateChange = (newDeptId: string, newDate: string) => {
    setSelectedDeptId(newDeptId);
    setSelectedDate(newDate);
    setSelectedStaffId(0);
    setSelectedStaffName('');
    setSelectedSlotIdx(null);
    setSelectedTime('');
  };

  // Editable start time handler — dynamically shifts anchor + subsequent slot labels like gShiftSlots()
  const handleEditableTimeChange = (newTime: string) => {
    setSelectedTime(newTime);
    if (!newTime || slots.length === 0) return;
    const newStartMins = parseTimeToMinutes(newTime);
    if (newStartMins < 0) return;

    const anchorIdx = selectedSlotIdx !== null ? selectedSlotIdx : 0;
    if (selectedSlotIdx === null) {
      setSelectedSlotIdx(0);
    }

    setSlots((prev) => {
      if (prev.length === 0) return prev;
      const copy = prev.map((s) => ({ ...s }));
      const anchor = copy[anchorIdx];
      if (!anchor) return prev;
      const dur = anchor.endMins - anchor.startMins;
      anchor.startMins = newStartMins;
      anchor.endMins = newStartMins + dur;
      anchor.time = formatMinutesTo24h(anchor.startMins);
      anchor.label = `${formatMinutesTo12h(anchor.startMins)} - ${formatMinutesTo12h(anchor.endMins)}`;

      for (let j = anchorIdx + 1; j < copy.length; j += 1) {
        const pSlot = copy[j - 1];
        const cSlot = copy[j];
        const gap = cSlot.originalStartMins - pSlot.originalEndMins;
        const cDur = cSlot.originalEndMins - cSlot.originalStartMins;
        cSlot.startMins = pSlot.endMins + gap;
        cSlot.endMins = cSlot.startMins + cDur;
        cSlot.time = formatMinutesTo24h(cSlot.startMins);
        cSlot.label = `${formatMinutesTo12h(cSlot.startMins)} - ${formatMinutesTo12h(cSlot.endMins)}`;
      }
      return copy;
    });
  };

  const canSubmit =
    selectedMembers.length > 0 &&
    Boolean(selectedDeptId) &&
    selectedStaffId > 0 &&
    Boolean(selectedDate) &&
    Boolean(selectedTime) &&
    !closedReason &&
    !isSubmitting;

  const handleBookGroupSession = async () => {
    if (!canSubmit) return;
    setIsSubmitting(true);
    const groupName = `Group Session - ${selectedDate} ${selectedTime}`;
    setFeedback({ text: 'Creating group session...', ok: true });
    const closed = await closedDayError(selectedDate);
    if (closed) {
      setFeedback({ text: closed, ok: false });
      setIsSubmitting(false);
      return;
    }

    const saved = await bookGroupSession({
      departmentId: Number(selectedDeptId),
      staffId: selectedStaffId,
      date: selectedDate,
      time: selectedTime,
      patientIds: selectedMembers.map((m) => m.id),
      capacity,
    });
    if (saved.error || saved.id === null) {
      setFeedback({ text: saved.error || 'The group session was not saved. Please try again.', ok: false });
      setIsSubmitting(false);
      return;
    }

    onGroupSessionCreated(
      {
        id: saved.id,
        title: groupName,
        scheduled_date: selectedDate,
        scheduled_time: selectedTime,
        department_id: Number(selectedDeptId),
        lead_staff_name: selectedStaffName,
        athlete_names: selectedMembers.map((m) => m.name).join(', '),
        athlete_count: selectedMembers.length,
        capacity,
        status: 'scheduled',
      },
      selectedMembers.map((member, idx) => ({
        id: -(Date.now() + idx), // the real id arrives with the next refresh
        registration_id: Number(member.id),
        athlete_name: member.name,
        staff_id: selectedStaffId,
        specialist_name: selectedStaffName,
        department_id: Number(selectedDeptId),
        department_name: selectedDeptObj?.name || '',
        scheduled_date: selectedDate,
        scheduled_time: selectedTime,
        session_type: groupName,
        status: 'scheduled',
      }))
    );
    setFeedback({
      text: `Booked a group session for ${selectedMembers.length} patient(s) with ${selectedStaffName}.`,
      ok: true,
    });
    setSelectedMembers([]);
    setIsSubmitting(false);
  };

  const selectableDepartments = useMemo(
    () =>
      departmentsList.filter((d) => {
        const n = String(d.name || '').trim().toLowerCase();
        return n !== '' && n !== 'it support';
      }),
    [departmentsList]
  );

  return (
    <div className="divide-y divide-slate-100">
      {/* Header matching legacy-php/admin_dashboard.php lines 2368-2374 */}
      <div className="p-6">
        <h2 className="text-lg font-bold text-[#0a192f]">👥 Group Session Booking</h2>
        <p className="text-xs text-slate-500 mt-1">
          Search and select multiple people, then pick a department, specialist, date and time slot
          to book them all into the same group session at once — just like a specialist booking
          their own group session.
        </p>
      </div>

      {/* Form Body matching legacy-php/admin_dashboard.php lines 2376-2484 */}
      <div className="p-6 space-y-6">
        {feedback && (
          <div
            className={`rounded-xl px-4 py-3 text-sm font-medium whitespace-pre-line border ${
              feedback.ok
                ? 'bg-emerald-50 text-emerald-800 border-emerald-200'
                : 'bg-red-50 text-red-800 border-red-200'
            }`}
          >
            {feedback.text}
          </div>
        )}

        {/* People Search & Selected Members Pills */}
        <div>
          <label
            htmlFor="groupClientSearch"
            className="block text-sm font-semibold text-slate-600 mb-2"
          >
            People
          </label>
          <input
            type="text"
            id="groupClientSearch"
            value={searchQuery}
            onChange={(e) => setSearchQuery(e.target.value)}
            autoComplete="off"
            placeholder="Type name (min. 2 characters)…"
            className="w-full border border-slate-200 rounded-xl px-4 py-3 text-[#0a192f] focus:border-blue-500 outline-none shadow-sm text-sm"
          />

          {searchMatches.length > 0 && (
            <ul className="mt-2 border border-slate-200 rounded-xl bg-white shadow-lg max-h-48 overflow-y-auto">
              {searchMatches.map((c) => {
                const cat = c.category ? ` (${formatCategoryLabel(c.category)})` : '';
                return (
                  <li
                    key={String(c.id)}
                    onClick={() => {
                      if (!selectedMembers.some((m) => String(m.id) === String(c.id))) {
                        setSelectedMembers((prev) => [
                          ...prev,
                          { id: c.id, name: c.full_name },
                        ]);
                      }
                      setSearchQuery('');
                    }}
                    className="px-4 py-2.5 hover:bg-blue-50 cursor-pointer text-sm border-b border-slate-100 last:border-0 text-slate-700"
                  >
                    {c.full_name}
                    {cat}
                  </li>
                );
              })}
            </ul>
          )}

          <div className="flex flex-wrap gap-2 min-h-[2.75rem] p-3 mt-3 bg-slate-50 border border-slate-200 rounded-xl items-center">
            {selectedMembers.length === 0 ? (
              <span className="text-slate-400 text-xs">
                No people selected yet. Search and select above.
              </span>
            ) : (
              selectedMembers.map((m) => (
                <span
                  key={String(m.id)}
                  className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-blue-50 text-blue-700 border border-blue-200 text-xs font-semibold"
                >
                  {m.name}
                  <button
                    type="button"
                    onClick={() =>
                      setSelectedMembers((prev) =>
                        prev.filter((x) => String(x.id) !== String(m.id))
                      )
                    }
                    className="text-blue-400 hover:text-blue-600 focus:outline-none ml-1"
                  >
                    ✕
                  </button>
                </span>
              ))
            )}
          </div>
        </div>

        {/* Department & Date 2-column Grid */}
        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div>
            <label
              htmlFor="groupDepartment"
              className="block text-sm font-semibold text-slate-600 mb-2"
            >
              Department
            </label>
            <select
              id="groupDepartment"
              value={selectedDeptId}
              onChange={(e) => handleDeptOrDateChange(e.target.value, selectedDate)}
              className="w-full border border-slate-200 rounded-xl px-4 py-3 text-sm text-[#0a192f] focus:border-blue-500 outline-none shadow-sm bg-white"
            >
              <option value="">— Select department —</option>
              {selectableDepartments.map((dd) => (
                <option key={dd.id} value={String(dd.id)}>
                  {dd.name}
                </option>
              ))}
            </select>
          </div>

          <div>
            <label
              htmlFor="groupDate"
              className="block text-sm font-semibold text-slate-600 mb-2"
            >
              Date
            </label>
            <input
              type="date"
              id="groupDate"
              min={todayStr}
              value={selectedDate}
              onChange={(e) => handleDeptOrDateChange(selectedDeptId, e.target.value)}
              className="w-full border border-slate-200 rounded-xl px-4 py-3 text-sm text-[#0a192f] focus:border-blue-500 outline-none shadow-sm bg-white"
            />
          </div>
        </div>

        <ClosedDayNotice message={closedReason} />

        {/* Unlock closed/past same-day slots */}
        <div className="flex items-center gap-2">
          <input
            type="checkbox"
            id="groupUnlockSlots"
            checked={unlockSlots}
            onChange={(e) => setUnlockSlots(e.target.checked)}
            className="rounded border-slate-300 text-blue-600"
          />
          <label htmlFor="groupUnlockSlots" className="text-sm text-slate-600 cursor-pointer">
            Unlock closed/past same-day slots
          </label>
        </div>

        {/* Specialist Selector */}
        <div>
          <label className="block text-sm font-semibold text-slate-600 mb-2">Specialist</label>
          {selectedDeptId && availableDepartmentSpecialists.length > 0 ? (
            <>
              <div className="flex flex-wrap gap-2 min-h-[2.5rem]">
                {availableDepartmentSpecialists.map((sp) => {
                  const isSelected = sp.staff_id === selectedStaffId;
                  return (
                    <button
                      key={`${sp.staff_id}-${sp.full_name}`}
                      type="button"
                      onClick={() => {
                        setSelectedStaffId(sp.staff_id);
                        setSelectedStaffName(sp.full_name);
                      }}
                      className={`px-3 py-2 rounded-lg border text-sm font-semibold transition ${
                        isSelected
                          ? 'border-blue-500 bg-blue-100 text-blue-800'
                          : 'border-slate-300 text-slate-600 hover:border-blue-500 hover:bg-blue-50'
                      }`}
                    >
                      {sp.full_name}
                    </button>
                  );
                })}
              </div>
              <p className="text-slate-500 text-sm mt-2">Select a specialist:</p>
            </>
          ) : (
            <p className="text-slate-500 text-sm mt-1">
              {selectedDeptId
                ? 'No specialists found for this department.'
                : 'Choose department and date to load available specialists.'}
            </p>
          )}
        </div>

        {/* Time Slot Selector */}
        <div>
          <label className="block text-sm font-semibold text-slate-600 mb-2">Time slot</label>
          {selectedStaffId > 0 ? (
            slots.length > 0 ? (
              <>
                <div className="flex flex-wrap gap-2 min-h-[2.5rem]">
                  {slots.map((s) => {
                    const isSelected = selectedSlotIdx === s.index;
                    return (
                      <button
                        key={s.index}
                        type="button"
                        onClick={() => {
                          setSelectedSlotIdx(s.index);
                          setSelectedTime(s.time.slice(0, 5));
                        }}
                        className={`px-3 py-2 rounded-lg border text-sm font-semibold transition ${
                          isSelected
                            ? 'border-blue-500 bg-blue-100 text-blue-800'
                            : 'border-slate-300 text-slate-600 hover:border-blue-500 hover:bg-blue-50'
                        }`}
                      >
                        {s.label}
                      </button>
                    );
                  })}
                </div>
                <p className="text-slate-500 text-sm mt-2">Select a time slot:</p>
              </>
            ) : (
              <p className="text-slate-500 text-sm mt-1">
                No slots available for this date. Try another date or unlock closed slots.
              </p>
            )
          ) : (
            <p className="text-slate-500 text-sm mt-1">
              Choose a specialist to load available slots.
            </p>
          )}
        </div>

        {/* Start Time (editable) */}
        <div>
          <label
            htmlFor="groupSelectedTime"
            className="block text-sm font-semibold text-slate-600 mb-2"
          >
            Start Time (editable)
          </label>
          <input
            type="time"
            id="groupSelectedTime"
            value={selectedTime}
            onChange={(e) => handleEditableTimeChange(e.target.value)}
            className="w-full border border-slate-200 rounded-xl px-4 py-3 text-[#0a192f] focus:border-blue-500 outline-none shadow-sm bg-white text-sm"
          />
        </div>

        {/* Maximum patients */}
        <div>
          <label htmlFor="groupCapacity" className="block text-sm font-semibold text-slate-600 mb-2">
            Maximum patients
          </label>
          <input
            type="number"
            id="groupCapacity"
            min={1}
            max={200}
            value={capacity || ''}
            onChange={(e) => setCapacity(Number(e.target.value))}
            className="w-full border border-slate-200 rounded-xl px-4 py-3 text-[#0a192f] focus:border-blue-500 outline-none shadow-sm bg-white text-sm"
          />
        </div>

        {/* Book Group Session Button */}
        <button
          type="button"
          disabled={!canSubmit}
          onClick={() => void handleBookGroupSession()}
          className="w-full py-3 rounded-xl bg-[#005af5] hover:bg-blue-600 text-white font-bold shadow-md transition disabled:opacity-50 disabled:cursor-not-allowed text-sm"
        >
          {isSubmitting ? 'Booking Group Session...' : 'Book Group Session'}
        </button>
      </div>

      {/* Recent Group Sessions List matching legacy-php/admin_dashboard.php lines 2486-2548 */}
      <div className="p-6">
        <h3 className="text-xs font-black text-slate-400 uppercase tracking-widest mb-3">
          Recent Group Sessions
        </h3>
        <div className="space-y-3">
          {groupSessionsList.length === 0 ? (
            <div className="p-6 text-center text-slate-500 text-sm bg-slate-50 rounded-lg border border-slate-100">
              No group sessions yet.
            </div>
          ) : (
            groupSessionsList.map((gs) => {
              const title = gs.group_name || gs.name || gs.title || 'Group Session';
              const gsDate = gs.scheduled_date || gs.date || gs.scheduled_time || '—';
              const athleteCount = gs.athlete_count ?? gs.enrolled ?? 0;
              const rawNames = gs.athlete_names || '';
              const athleteNames =
                rawNames.length > 90 ? `${rawNames.slice(0, 90)}…` : rawNames;
              const specName = gs.specialist_name || gs.coach_specialist || gs.lead_staff_name || '';
              const isAssigned = Boolean(gs.assigned_staff_id || specName);
              const isCancelled = /^cancel/i.test(gs.status || '');

              return (
                <div
                  key={String(gs.id)}
                  className="p-4 rounded-xl border border-slate-200/80 bg-white/80 flex flex-col md:flex-row md:items-center md:justify-between gap-2"
                >
                  <div>
                    <p className="text-[#0a192f] font-bold text-sm">{title}</p>
                    <p className="text-slate-500 text-xs mt-0.5">
                      Date: {gsDate}
                      {gs.scheduled_date && gs.scheduled_time ? ` at ${gs.scheduled_time}` : ''} · Patients: {athleteCount}
                      {gs.capacity ? ` of ${gs.capacity}` : ''}
                      {athleteNames ? ` · ${athleteNames}` : ''}
                    </p>
                  </div>
                  <div>
                    {isCancelled ? (
                      <span className="inline-flex items-center px-3 py-1.5 rounded-lg bg-rose-50 border border-rose-200 text-rose-700 text-xs font-semibold">
                        Cancelled
                      </span>
                    ) : isAssigned ? (
                      <span className="inline-flex items-center gap-2 px-3 py-1.5 rounded-lg bg-emerald-500/10 border border-emerald-500/30 text-emerald-700 text-xs font-semibold">
                        ✅ {specName || 'Assigned'}
                      </span>
                    ) : (
                      <span className="inline-flex items-center gap-2 px-3 py-1.5 rounded-lg bg-amber-500/10 border border-amber-500/30 text-amber-700 text-xs font-semibold">
                        Not booked
                      </span>
                    )}
                  </div>
                </div>
              );
            })
          )}
        </div>
      </div>
    </div>
  );
};
