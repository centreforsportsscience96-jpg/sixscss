import { readLocalRecords, writeLocalRecords } from './departmentHelpers';

export interface WalkinNoteEntry {
  id: string;
  note_date: string;
  specialist_name: string;
  refer_to_department?: string;
  note_text: string;
  package_breakdown?: string[];
  vip?: boolean;
}

export interface WalkinWorkflowOverride {
  id: number | string;
  counsellor_staff_id?: number | null;
  counselling_scheduled_date?: string | null;
  counselling_scheduled_time?: string | null;
  counselling_completed?: boolean;
  counselling_notes?: string;
  counselling_notes_summary?: string;
  counselling_notes_history?: WalkinNoteEntry[];
  referred_to_department?: string;
  referred_to_department_id?: number | null;
  allotted_department_id?: number | null;
  allotted_staff_id?: number | null;
  specialist_name?: string;
  appointment_status?: string;
  appointment_date?: string | null;
  appointment_time?: string | null;
  appointment_type?: 'In-Person' | 'Online';
  meeting_platform?: string;
  meeting_link?: string;
  preferred_date?: string | null;
  preferred_time_slot?: string | null;
  amount_paid?: number | null;
  vip_flag?: boolean;
  billing_category?: string;
  /** When this browser last saved the override (ms). Server rows updated later win. */
  _saved_at?: number;
}

const WALKIN_WORKFLOW_KEY = 'sixs_walkin_workflows_v1';

export function loadWalkinWorkflowOverrides(): Record<string, WalkinWorkflowOverride> {
  try {
    const raw = localStorage.getItem(WALKIN_WORKFLOW_KEY);
    if (!raw) return {};
    const parsed = JSON.parse(raw);
    return parsed && typeof parsed === 'object' ? parsed : {};
  } catch {
    return {};
  }
}

export function saveWalkinWorkflowOverride(
  regId: number | string,
  updates: Partial<WalkinWorkflowOverride>
): WalkinWorkflowOverride {
  const map = loadWalkinWorkflowOverrides();
  const key = String(regId);
  const existing = map[key] || { id: regId };
  const merged: WalkinWorkflowOverride = {
    ...existing,
    ...updates,
    id: regId,
    _saved_at: Date.now(),
  };
  map[key] = merged;
  try {
    localStorage.setItem(WALKIN_WORKFLOW_KEY, JSON.stringify(map));
  } catch (e) {
    console.warn('Could not persist walk-in workflow override:', e);
  }
  return merged;
}

export function mergeRegistrationsWithOverrides(rows: any[]): any[] {
  const map = loadWalkinWorkflowOverrides();
  const seen = new Set<string>();
  const publicRaw = readLocalRecords<any>('sixs_public_registrations', []);

  const base = [...rows];
  for (const r of base) {
    seen.add(String(r.id));
    if (r.athlete_uid) seen.add(String(r.athlete_uid));
  }
  for (const pub of publicRaw) {
    if (!seen.has(String(pub.id)) && (!pub.athlete_uid || !seen.has(String(pub.athlete_uid)))) {
      base.unshift(pub);
      seen.add(String(pub.id));
    }
  }

  return base.map((row) => {
    const override = map[String(row.id)];
    if (!override) return row;
    // registrations.updated_at is maintained by a trigger: if another desk saved the row after this
    // browser's local edit, the server copy is authoritative and the stale override is ignored.
    const serverUpdatedMs = row?.updated_at ? Date.parse(String(row.updated_at)) : NaN;
    if (Number.isFinite(serverUpdatedMs) && typeof override._saved_at === 'number' && serverUpdatedMs > override._saved_at) {
      return row;
    }
    const { _saved_at: _ignored, ...fields } = override;
    return { ...row, ...fields };
  });
}

export function formatCategoryLabel(category?: string): string {
  const raw = (category || 'Athlete').trim();
  return raw
    .replace(/_/g, ' ')
    .replace(/\b\w/g, (c) => c.toUpperCase());
}

export function getCategoryBadgeClass(category?: string): string {
  const c = (category || 'athlete').toLowerCase().trim().replace(/\s+/g, '_');
  if (c === 'athlete') return 'bg-blue-500/20 text-blue-600 border-blue-500/50';
  if (c === 'special_athlete') return 'bg-purple-500/20 text-purple-600 border-purple-500/50';
  if (c === 'intern') return 'bg-yellow-500/20 text-yellow-600 border-yellow-500/50';
  if (c === 'visitor') return 'bg-green-500/20 text-green-600 border-green-500/50';
  if (c === 'existing_registration' || c === 'existing') return 'bg-teal-500/20 text-teal-600 border-teal-500/50';
  return 'bg-blue-500/10 text-slate-600 border-gray-500/50';
}

export function formatLegacyPurposeSport(row: any): string {
  const cat = (row.category || '').toLowerCase().trim().replace(/\s+/g, '_');
  const sport = (row.sport_type || row.primary_sport || '').trim();
  const purpose = (row.visit_purpose || '').trim();
  if ((cat === 'athlete' || cat === 'special_athlete') && sport) {
    return purpose ? `${sport} - ${purpose}` : sport;
  }
  return purpose || sport || '—';
}

export function formatLegacyDateRegistered(dateInput?: string | null): string {
  if (!dateInput) return '—';
  const normalized = dateInput.length === 10 ? `${dateInput}T09:00:00` : dateInput;
  const d = new Date(normalized);
  if (isNaN(d.getTime())) return String(dateInput);
  const datePart = d.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
  const timePart = d.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit', hour12: true });
  return `${datePart} ${timePart}`;
}

export function formatLegacyDayAndSlot(row: any): string {
  const prefDate = row.preferred_date || row.appointment_date || '';
  const prefSlot = row.preferred_time_slot || row.appointment_time || '';
  if (prefDate && prefDate !== '0000-00-00') {
    const d = new Date(prefDate.length === 10 ? `${prefDate}T00:00:00` : prefDate);
    if (!isNaN(d.getTime())) {
      const dayName = d.toLocaleDateString('en-US', { weekday: 'long' });
      return prefSlot ? `${dayName} · ${prefSlot}` : dayName;
    }
  }
  if (prefSlot) return String(prefSlot);
  return '—';
}

function parseSlotStartTimestamp(dateStr?: string | null, slotStr?: string | null): number | null {
  if (!dateStr || dateStr === '0000-00-00') return null;
  const timeToken = (slotStr || '').split('-')[0]?.trim() || '09:00';
  const candidate = new Date(`${dateStr} ${timeToken}`);
  if (!isNaN(candidate.getTime())) return candidate.getTime();
  const dateOnly = new Date(`${dateStr}T09:00:00`);
  return isNaN(dateOnly.getTime()) ? null : dateOnly.getTime();
}

export function getWalkinRowState(row: any, nowMs: number = Date.now()) {
  const hasCounsellor = Number(row.counsellor_staff_id) > 0;
  const apptStatus = (row.appointment_status || '').toLowerCase().trim();
  const isAllottedStatus = ['allotted', 'allocated to dept', 'extended', 'scheduled'].includes(apptStatus);
  const counsellingCompleted = Boolean(row.counselling_completed);

  const hasInitialBooking =
    Number(row.allotted_department_id) > 0 ||
    Number(row.allotted_staff_id) > 0 ||
    isAllottedStatus ||
    (Boolean(row.appointment_date) && row.appointment_date !== '0000-00-00') ||
    (Boolean(row.appointment_time) && row.appointment_time !== '00:00:00');

  const isUnattended = !counsellingCompleted && !hasCounsellor && !isAllottedStatus && !hasInitialBooking;

  const selectedApptTs = parseSlotStartTimestamp(row.preferred_date, row.preferred_time_slot);
  const rawCreated = row.reg_date || row.created_at;
  const regTs = rawCreated ? new Date(rawCreated.length === 10 ? `${rawCreated}T00:00:00` : rawCreated).getTime() : NaN;

  let waitMins = 0;
  if (isUnattended) {
    const baseTs = selectedApptTs !== null ? selectedApptTs : (isFinite(regTs) ? regTs : NaN);
    if (isFinite(baseTs) && nowMs > baseTs) {
      waitMins = Math.floor((nowMs - baseTs) / 60000);
    }
  }

  const isUrgent = isUnattended && waitMins > 10;
  const hasPayment = Number(row.amount_paid) > 0;
  const isVip =
    row.vip_flag === true ||
    String(row.billing_category || '').toUpperCase() === 'VIP' ||
    String(row.category || '').toUpperCase() === 'VIP';

  return {
    hasCounsellor,
    isAllottedStatus,
    counsellingCompleted,
    hasInitialBooking,
    isUnattended,
    waitMins,
    isUrgent,
    hasPayment,
    isVip,
  };
}

export function generateAppointmentSlots(
  stepMinutes: number = 30,
  selectedDate?: string,
  unlockPrevious: boolean = false
): Array<{ value: string; label: string; isPast: boolean }> {
  const slots: Array<{ value: string; label: string; isPast: boolean }> = [];
  const now = new Date();
  const todayStr = now.toISOString().slice(0, 10);
  const isToday = !selectedDate || selectedDate === todayStr;
  const currentMins = now.getHours() * 60 + now.getMinutes();

  for (let mins = 9 * 60; mins <= 18 * 60 + 30; mins += stepMinutes) {
    const h = Math.floor(mins / 60);
    const m = mins % 60;
    const value = `${String(h).padStart(2, '0')}:${String(m).padStart(2, '0')}`;
    const ampm = h >= 12 ? 'PM' : 'AM';
    const h12 = h % 12 === 0 ? 12 : h % 12;
    const label = `${h12}:${String(m).padStart(2, '0')} ${ampm}`;
    const isPast = isToday && mins <= currentMins;
    if (!isPast || unlockPrevious) {
      slots.push({ value, label, isPast });
    }
  }
  return slots;
}
