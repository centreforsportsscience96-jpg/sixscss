import { after, before, describe, it, mock } from 'node:test';
import assert from 'node:assert';
import { 
  normalizeAttendanceState, 
  recordSpecialistAttendancePunch,
  loadDayAttendanceMap 
} from '../src/lib/attendanceService';
import { NATIONAL_HOLIDAYS_DEFAULT, checkDateBlockingReasons } from '../src/lib/schedulingRules';
import { normalizeRegistrationRecord } from '../src/lib/registrationService';

describe('Specialist Attendance & Scheduler Integration', () => {
  // A fixed Wednesday that is not a holiday: with the real date these tests failed on Sundays and holidays.
  const todayStr = '2026-12-16';
  const tomorrowStr = '2026-12-17';
  before(() => mock.timers.enable({ apis: ['Date'], now: new Date(`${todayStr}T12:00:00`) }));
  after(() => mock.timers.reset());

  it('normalizes in_office attendance correctly', () => {
    const raw = {
      staff_id: 2,
      start_ts: '09:00:00',
      start_type: 'in_office',
      end_ts: null
    };
    const state = normalizeAttendanceState(raw, todayStr);
    assert.strictEqual(state.status, 'in_office');
    assert.strictEqual(state.staff_id, 2);
  });

  it('normalizes out_of_office (lunch) attendance correctly', () => {
    const raw = {
      staff_id: 2,
      start_ts: '09:00:00',
      start_type: 'out_of_office',
      reason: 'Lunch',
      end_ts: null
    };
    const state = normalizeAttendanceState(raw, todayStr);
    assert.strictEqual(state.status, 'out_of_office');
  });

  it('normalizes completed workday attendance correctly', () => {
    const raw = {
      staff_id: 2,
      start_ts: '09:00:00',
      start_type: 'in_office',
      end_ts: '17:00:00'
    };
    const state = normalizeAttendanceState(raw, todayStr);
    assert.strictEqual(state.status, 'completed');
  });

  it('blocks same-day booking when specialist has not marked attendance', () => {
    const reason = checkDateBlockingReasons({
      dateStr: todayStr,
      specialistId: 99,
      attendanceRecords: [] // No record clocked in
    });
    assert(reason !== null, 'Should return blocking reason for un-clocked specialist');
    assert(reason.includes("hasn't marked attendance"), 'Should notify specialist has not marked attendance');
  });

  it('blocks same-day booking when specialist is Out of Office', () => {
    const reason = checkDateBlockingReasons({
      dateStr: todayStr,
      specialistId: 2,
      attendanceRecords: [
        {
          id: 1,
          staff_id: 2,
          staff_name: 'Dr. Test',
          date: todayStr,
          clock_in: '09:00:00',
          clock_out: null,
          total_hours: 1,
          status: 'out_of_office' as any,
          notes: 'Out of Office'
        }
      ]
    });
    assert(reason !== null, 'Should return blocking reason for out of office');
    assert(reason.includes('Out of Office'), 'Should notify specialist is Out of Office');
  });

  it('allows same-day booking when specialist is In Office', () => {
    const reason = checkDateBlockingReasons({
      dateStr: todayStr,
      specialistId: 2,
      attendanceRecords: [
        {
          id: 1,
          staff_id: 2,
          staff_name: 'Dr. Test',
          date: todayStr,
          clock_in: '09:00:00',
          clock_out: null,
          total_hours: 1,
          status: 'Present',
          notes: 'In Office'
        }
      ]
    });
    assert.strictEqual(reason, null, 'Should have no blocking reason when specialist is In Office');
  });

  it('exempts future dates from physical attendance clock-in requirement', () => {
    const reason = checkDateBlockingReasons({
      dateStr: tomorrowStr,
      specialistId: 2,
      attendanceRecords: [] // No record for tomorrow, perfectly fine!
    });
    const tomorrowDay = new Date(tomorrowStr).getDay();
    if (tomorrowDay === 0) {
      assert.strictEqual(reason, 'Centre is closed on Sundays.');
    } else if (NATIONAL_HOLIDAYS_DEFAULT.includes(tomorrowStr)) {
      assert.strictEqual(reason, 'National Holiday — no slots available.');
    } else {
      assert.strictEqual(reason, null, 'Future date does not require same-day physical clock-in');
    }
  });

  it('records specialist attendance punch and immediately updates attendance map', async () => {
    recordSpecialistAttendancePunch({
      staffId: 77,
      date: todayStr,
      status: 'in_office',
      clockIn: '09:15 AM',
      location: 'Cabin 3'
    });

    const map = await loadDayAttendanceMap(todayStr);
    const entry = map.get(77);
    assert(entry !== undefined, 'Attendance record for staff 77 should exist');
    assert.strictEqual(entry?.status, 'in_office');
    assert.strictEqual(entry?.location, 'Cabin 3');
  });

  it('correctly filters allotment list so only in-office specialists appear for same day', () => {
    const staffList = [
      { id: 10, primary_department_id: 1, full_name: 'Dr. Clocked In' },
      { id: 11, primary_department_id: 1, full_name: 'Dr. Unclocked' },
      { id: 12, primary_department_id: 2, full_name: 'Dr. Other Dept' },
    ];

    const attMap = new Map([
      [10, { staff_id: 10, status: 'in_office', date: todayStr } as any],
      [11, { staff_id: 11, status: 'not_marked', date: todayStr } as any]
    ]);

    // Same day for department 1:
    const sameDayEligible = staffList.filter(s => {
      const matchDept = s.primary_department_id === 1;
      const att = attMap.get(s.id);
      return matchDept && att && att.status === 'in_office';
    });

    assert.strictEqual(sameDayEligible.length, 1);
    assert.strictEqual(sameDayEligible[0].id, 10);
    assert.strictEqual(sameDayEligible[0].full_name, 'Dr. Clocked In');
  });

  it('normalizes registration records correctly and assigns valid athlete UID', () => {
    const reg = normalizeRegistrationRecord(
      {
        full_name: 'Rahul Dravid',
        phone: '9876543210',
        gender: 'Male',
        category: 'Athlete',
        sport_type: 'Cricket'
      },
      1
    );
    assert.strictEqual(reg.athlete_uid, 'ATH-0001');
    assert.strictEqual(reg.full_name, 'Rahul Dravid');
    assert.strictEqual(reg.sport_type, 'Cricket');
  });
});
