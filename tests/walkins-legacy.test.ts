import { describe, it, beforeEach } from 'node:test';
import assert from 'node:assert';
import {
  formatCategoryLabel,
  formatLegacyPurposeSport,
  formatLegacyDayAndSlot,
  getWalkinRowState,
  saveWalkinWorkflowOverride,
  mergeRegistrationsWithOverrides,
} from '../src/lib/walkinWorkflowService';

const store: Record<string, string> = {};
(globalThis as any).localStorage = {
  getItem: (k: string) => (k in store ? store[k] : null),
  setItem: (k: string, v: string) => { store[k] = String(v); },
  removeItem: (k: string) => { delete store[k]; },
  clear: () => { Object.keys(store).forEach(k => delete store[k]); },
};

describe('Recent Walk-ins & Registrations (Legacy PHP admin_dashboard.php Parity)', () => {
  beforeEach(() => {
    (globalThis as any).localStorage.clear();
  });

  it('formats category and purpose/sport identically to legacy PHP', () => {
    assert.strictEqual(formatCategoryLabel('special_athlete'), 'Special Athlete');
    assert.strictEqual(formatCategoryLabel('athlete'), 'Athlete');
    assert.strictEqual(
      formatLegacyPurposeSport({ category: 'Athlete', sport_type: 'Athletics (400m)', visit_purpose: 'Rehab' }),
      'Athletics (400m) - Rehab'
    );
    assert.strictEqual(
      formatLegacyPurposeSport({ category: 'Visitor', sport_type: '', visit_purpose: 'Facility Tour' }),
      'Facility Tour'
    );
  });

  it('formats Day & Slot like weekday · slot', () => {
    assert.strictEqual(
      formatLegacyDayAndSlot({ preferred_date: '2026-11-13', preferred_time_slot: '09:30 AM' }),
      'Friday · 09:30 AM'
    );
    assert.strictEqual(formatLegacyDayAndSlot({}), '—');
  });

  it('computes urgent wait status (>10 mins unattended) and action transitions cleanly', () => {
    const now = new Date('2026-12-02T10:30:00').getTime();
    const unattendedOld = {
      id: 1,
      created_at: '2026-12-02T10:00:00',
      counselling_completed: false,
      counsellor_staff_id: null,
      allotted_department_id: null,
    };
    const state1 = getWalkinRowState(unattendedOld, now);
    assert.strictEqual(state1.isUnattended, true);
    assert.strictEqual(state1.waitMins, 30);
    assert.strictEqual(state1.isUrgent, true);

    const assignedCounsellor = { ...unattendedOld, counsellor_staff_id: 3 };
    const state2 = getWalkinRowState(assignedCounsellor, now);
    assert.strictEqual(state2.isUnattended, false);
    assert.strictEqual(state2.hasCounsellor, true);
    assert.strictEqual(state2.isUrgent, false);

    const completedUnpaid = { ...unattendedOld, counselling_completed: true, amount_paid: 0 };
    const state3 = getWalkinRowState(completedUnpaid, now);
    assert.strictEqual(state3.counsellingCompleted, true);
    assert.strictEqual(state3.hasPayment, false);

    const booked = { ...unattendedOld, allotted_department_id: 1, appointment_status: 'Allotted' };
    const state4 = getWalkinRowState(booked, now);
    assert.strictEqual(state4.hasInitialBooking, true);
  });

  it('merges persisted workflow overrides over base registrations', () => {
    saveWalkinWorkflowOverride(55, {
      counselling_completed: true,
      referred_to_department: 'Physiotherapy & Rehabilitation',
      vip_flag: true,
    });
    const merged = mergeRegistrationsWithOverrides([{ id: 55, full_name: 'Test Athlete', category: 'Athlete' }]);
    assert.strictEqual(merged.length, 1);
    assert.strictEqual(merged[0].counselling_completed, true);
    assert.strictEqual(merged[0].referred_to_department, 'Physiotherapy & Rehabilitation');
    assert.strictEqual(merged[0].vip_flag, true);
  });
});

describe('Walk-in overrides vs. newer server rows', () => {
  it('a newer server row wins over an older local walk-in override', () => {
    (globalThis as any).localStorage.clear();
    saveWalkinWorkflowOverride(77, { appointment_status: 'Allotted' });
    const savedAt = JSON.parse(store['sixs_walkin_workflows_v1'])['77']._saved_at as number;
    const older = mergeRegistrationsWithOverrides([
      { id: 77, appointment_status: 'Pending', updated_at: new Date(savedAt - 60000).toISOString() },
    ]);
    assert.strictEqual(older[0].appointment_status, 'Allotted');
    assert.strictEqual('_saved_at' in older[0], false, 'internal timestamp is not leaked into rows');
    const newer = mergeRegistrationsWithOverrides([
      { id: 77, appointment_status: 'Completed', updated_at: new Date(savedAt + 60000).toISOString() },
    ]);
    assert.strictEqual(newer[0].appointment_status, 'Completed');
  });
});
