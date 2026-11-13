/**
 * Unified Patient & Athlete Registration Service
 * Handles persistence, Supabase synchronization, local offline caching,
 * and column normalization between DB and client models.
 */

import { AthleteRegistration } from '../types';
import { readLocalRecords, writeLocalRecords, STORAGE_KEYS } from './departmentHelpers';
import { isSupabaseConfigured, supabase } from './supabase';
import { logAuditEvent } from './auditLogger';

export interface CreateRegistrationInput {
  full_name: string;
  dob?: string;
  gender?: string;
  phone: string;
  email?: string;
  category?: 'Athlete' | 'Visitor' | 'VIP' | 'DYES' | 'Intern' | string;
  billing_category?: 'Regular' | 'VIP' | 'DYES' | 'GETHNA' | string;
  sport_type?: string;
  blood_group?: string;
  dominant_side?: string;
  current_role?: string;
  visit_purpose?: string;
  coach_name?: string;
  coach_phone?: string;
  coach_email?: string;
  payment_mode?: string;
  allotted_department_id?: number | null;
  address?: string;
  city?: string;
  state?: string;
  postal_code?: string;
  college?: string;
  course_type?: string;
  degree_year?: string;
  coord_name?: string;
  coord_phone?: string;
  coord_email?: string;
}

export const SEEDED_DEFAULT_ATHLETES: AthleteRegistration[] = [
  {
    id: 101,
    athlete_uid: 'ATH-2026-101',
    full_name: 'Aarav Sharma',
    dob: '2006-05-14',
    gender: 'Male',
    phone: '+91 98450 11223',
    email: 'aarav.sharma@css.org',
    category: 'Athlete',
    billing_category: 'Regular',
    sport_type: 'Athletics (400m Sprint)',
    blood_group: 'O+',
    dominant_side: 'Right',
    current_role: 'National Sprinter',
    visit_purpose: 'ACL Rehabilitation',
    created_at: '2026-01-15'
  },
  {
    id: 102,
    athlete_uid: 'ATH-2026-102',
    full_name: 'Suresh Kumar',
    dob: '2005-08-22',
    gender: 'Male',
    phone: '+91 98450 22334',
    email: 'suresh.k@css.org',
    category: 'Athlete',
    billing_category: 'Regular',
    sport_type: 'Kabaddi',
    blood_group: 'B+',
    dominant_side: 'Right',
    current_role: 'Raider',
    visit_purpose: 'Shoulder Impingement',
    created_at: '2026-02-01'
  },
  {
    id: 103,
    athlete_uid: 'ATH-2026-103',
    full_name: 'Pooja Verma',
    dob: '2007-02-18',
    gender: 'Female',
    phone: '+91 98450 33445',
    email: 'pooja.verma@css.org',
    category: 'Athlete',
    billing_category: 'VIP',
    sport_type: 'Badminton',
    blood_group: 'A+',
    dominant_side: 'Right',
    current_role: 'Singles National Junior',
    visit_purpose: 'Patellar Tendinopathy',
    vip_flag: true,
    created_at: '2026-02-10'
  }
];

export function normalizeRegistrationRecord(raw: any, fallbackIndex?: number): AthleteRegistration {
  const isVip =
    raw.billing_category === 'VIP' ||
    raw.category === 'VIP' ||
    raw.vip_flag === true ||
    raw.reg_type === 'VIP';

  const numId = Number(raw.id) || (fallbackIndex ? fallbackIndex : Date.now());
  const uid =
    raw.athlete_uid ||
    raw.uhid ||
    (raw.id
      ? `ATH-${String(raw.id).padStart(4, '0')}`
      : fallbackIndex
      ? `ATH-${String(fallbackIndex).padStart(4, '0')}`
      : `ATH-${Date.now().toString().slice(-4)}`);

  return {
    id: numId,
    athlete_uid: uid,
    full_name: (raw.full_name || 'Patient').trim(),
    dob: raw.dob || raw.date_of_birth || '2000-01-01',
    gender: raw.gender || 'Male',
    phone: raw.phone || '',
    email: raw.email || '',
    category: (raw.category || 'Athlete') as any,
    billing_category: (isVip ? 'VIP' : raw.billing_category || 'Regular') as any,
    sport_type: raw.sport_type || raw.primary_sport || 'General Athletics',
    blood_group: raw.blood_group || 'O+',
    dominant_side: raw.dominant_side || 'Right',
    current_role: raw.current_role || '',
    visit_purpose: raw.visit_purpose || '',
    coach_name: raw.coach_name || '',
    coach_phone: raw.coach_phone || '',
    payment_mode: raw.payment_mode || 'UPI',
    allotted_department_id: raw.allotted_department_id ? Number(raw.allotted_department_id) : null,
    created_at: raw.created_at ? String(raw.created_at).split('T')[0] : new Date().toISOString().split('T')[0],
    vip_flag: isVip,
    medical_history_docs: Array.isArray(raw.medical_history_docs) ? raw.medical_history_docs : []
  };
}

/**
 * Load all registered athletes/patients across Supabase and local cache.
 */
export async function loadRegistrations(): Promise<AthleteRegistration[]> {
  const local = readLocalRecords<any>(STORAGE_KEYS.REGISTRATIONS, []);
  
  // Also check if any exist in legacy public key
  try {
    const pubRaw = localStorage.getItem('sixs_public_registrations');
    if (pubRaw) {
      const pubList = JSON.parse(pubRaw);
      if (Array.isArray(pubList) && pubList.length > 0) {
        for (const pub of pubList) {
          if (!local.some((l) => l.athlete_uid === pub.athlete_uid)) {
            local.unshift(pub);
          }
        }
      }
    }
  } catch (e) {
    // Ignore parse error
  }

  let finalRows: AthleteRegistration[] = local.map(normalizeRegistrationRecord);

  if (isSupabaseConfigured) {
    try {
      const { data, error } = await supabase
        .from('registrations')
        .select('*')
        .order('created_at', { ascending: false });

      if (!error && Array.isArray(data) && data.length > 0) {
        const remoteMapped = data.map(normalizeRegistrationRecord);
        // Merge remote and local (remote takes precedence by athlete_uid or id)
        const mergedMap = new Map<string, AthleteRegistration>();
        for (const r of remoteMapped) {
          mergedMap.set(r.athlete_uid || String(r.id), r);
        }
        for (const l of finalRows) {
          const key = l.athlete_uid || String(l.id);
          if (!mergedMap.has(key)) {
            mergedMap.set(key, l);
          }
        }
        finalRows = Array.from(mergedMap.values());
      }
    } catch (err) {
      console.warn('loadRegistrations Supabase note:', err);
    }
  }

  if (finalRows.length === 0) {
    finalRows = [...SEEDED_DEFAULT_ATHLETES];
  }

  // Persist merged cache locally
  writeLocalRecords(STORAGE_KEYS.REGISTRATIONS, finalRows);
  return finalRows;
}

/**
 * Register a new athlete/patient with database persistence and offline fallback.
 */
export async function registerAthlete(
  input: CreateRegistrationInput,
  actorName: string = 'System Admin',
  actorRole: string = 'admin'
): Promise<{ success: boolean; record: AthleteRegistration; message?: string }> {
  const existing = await loadRegistrations();

  // Generate unique UID (e.g. ATH-2026-104)
  const currentYear = new Date().getFullYear();
  const nextSeq = existing.length + 101;
  const prefix = input.category === 'Visitor' ? 'VIS' : 'ATH';
  const athlete_uid = `${prefix}-${currentYear}-${String(nextSeq).padStart(3, '0')}`;

  const isVip = input.billing_category === 'VIP' || input.category === 'VIP';

  // Strict database payload (ONLY valid Supabase registrations columns)
  const dbPayload: Record<string, any> = {
    athlete_uid,
    full_name: input.full_name.trim(),
    dob: input.dob || '2004-01-01',
    gender: input.gender || 'Male',
    phone: input.phone.trim(),
    email: input.email ? input.email.trim() : null,
    address: input.address || null,
    city: input.city || null,
    state: input.state || null,
    postal_code: input.postal_code || null,
    blood_group: input.blood_group || 'O+',
    category: input.category || 'Athlete',
    billing_category: isVip ? 'VIP' : (input.billing_category || 'Regular'),
    sport_type: input.sport_type || 'General Athletics',
    dominant_side: input.dominant_side || 'Right',
    current_role: input.current_role || null,
    visit_purpose: input.visit_purpose || null,
    college: input.college || null,
    course_type: input.course_type || null,
    degree_year: input.degree_year || null,
    coord_name: input.coord_name || null,
    coord_phone: input.coord_phone || null,
    coord_email: input.coord_email || null,
    coach_name: input.coach_name || null,
    coach_phone: input.coach_phone || null,
    coach_email: input.coach_email || null,
    payment_mode: input.payment_mode || 'UPI',
    allotted_department_id: input.allotted_department_id || null
  };

  let createdId = Date.now();
  let createdDate = new Date().toISOString().split('T')[0];

  if (isSupabaseConfigured) {
    try {
      const { data, error } = await supabase
        .from('registrations')
        .insert([dbPayload])
        .select();

      if (!error && Array.isArray(data) && data.length > 0) {
        createdId = data[0].id;
        if (data[0].created_at) {
          createdDate = data[0].created_at.split('T')[0];
        }
      } else if (error) {
        console.warn('Supabase registration insert note:', error.message);
      }
    } catch (err: any) {
      console.warn('Supabase registration insert exception:', err?.message || err);
    }
  }

  const newRecord: AthleteRegistration = {
    id: createdId,
    athlete_uid,
    full_name: dbPayload.full_name,
    dob: dbPayload.dob,
    gender: dbPayload.gender,
    phone: dbPayload.phone,
    email: dbPayload.email || '',
    category: dbPayload.category as any,
    billing_category: dbPayload.billing_category as any,
    sport_type: dbPayload.sport_type,
    blood_group: dbPayload.blood_group,
    dominant_side: dbPayload.dominant_side,
    current_role: dbPayload.current_role || '',
    visit_purpose: dbPayload.visit_purpose || '',
    coach_name: dbPayload.coach_name || '',
    coach_phone: dbPayload.coach_phone || '',
    payment_mode: dbPayload.payment_mode,
    allotted_department_id: dbPayload.allotted_department_id,
    created_at: createdDate,
    vip_flag: isVip,
    medical_history_docs: []
  };

  const updatedList = [newRecord, ...existing];
  writeLocalRecords(STORAGE_KEYS.REGISTRATIONS, updatedList);

  await logAuditEvent({
    actor_name: actorName,
    actor_role: actorRole,
    action_type: 'specialist_created',
    affected_record_type: 'registrations',
    affected_record_id: newRecord.id,
    new_value: { athlete_uid, full_name: newRecord.full_name, phone: newRecord.phone }
  });

  return {
    success: true,
    record: newRecord,
    message: `Patient ${newRecord.full_name} (${newRecord.athlete_uid}) registered successfully.`
  };
}
