# Multi-Department Specialist System - Validation Checklist

## Pre-Deployment Verification

### Database & Tables
- [ ] `user_department_mapping` table exists
  - Run: `SHOW TABLES LIKE 'user_department_mapping';`
  - Should return: 1 row
  
- [ ] `appointment_requests` table exists
  - Run: `SHOW TABLES LIKE 'appointment_requests';`
  - Should return: 1 row (auto-created if missing)
  
- [ ] `session_allocations` table has `department_id` column
  - Run: `SHOW COLUMNS FROM session_allocations LIKE 'department_id';`
  - If empty, system auto-adds it

### Specialist Setup
- [ ] At least one specialist has `user_department_mapping` entries
  - Run: `SELECT COUNT(*) FROM user_department_mapping;`
  - Should return: > 0
  
- [ ] Multi-dept specialist example exists
  - Dr. Smith → Biomechanics (primary), Physiotherapy (secondary)
  - Verify in user_department_mapping: 2 rows for user_id

### Application Code
- [ ] [get_available_slots.php](get_available_slots.php) - Updated to use `user_department_mapping`
- [ ] [fetch_events_specialist.php](fetch_events_specialist.php#L390) - Appointment request filtering fixed
- [ ] [book_appointment.php](book_appointment.php#L230) - Department fallback chain corrected
- [ ] [submit_appointment_request.php](submit_appointment_request.php#L152) - Multi-dept validation enabled

## Functional Testing

### Test 1: Dashboard Department Display ✓
**Precondition**: Dr. Smith (Biomechanics + Physiotherapy) has Physio appointment

**Steps**:
1. Login as HOD/Front Desk
2. View "Booked Appointments" dashboard
3. Locate Dr. Smith's appointment
4. Check "Department" column

**Expected Result**: "Physiotherapy" (NOT "Biomechanics")

**Verification**:
```sql
SELECT ar.id, d.name as department_name, s.full_name
FROM appointment_requests ar
JOIN departments d ON d.id = ar.department_id
JOIN staff s ON s.staff_id = ar.assigned_staff_id
WHERE s.full_name = 'Dr. Smith'
LIMIT 1;
```

---

### Test 2: Fill Report Wrong Interface ✓
**Precondition**: Dr. Smith's Physiotherapy appointment exists

**Steps**:
1. Login as Dr. Smith
2. Open Medical Specialist Clinical Workspace
3. Find Physiotherapy appointment
4. Click "Fill Report"

**Expected Result**: 
- Navigates to `specialist_clinical_workspace.php`
- Shows Physiotherapy form template
- NOT biomechanics form

**Verification**:
```javascript
// In browser console, on Fill Report button:
console.log(this.href);  // Should contain department_id=<physio_id>
```

---

### Test 3: Available Slot Conflicts ✓
**Precondition**: Dr. Smith has 10-11 AM Biomechanics meeting on May 15

**Steps**:
1. Navigate to booking page
2. Select Dr. Smith
3. Select May 15
4. Try to book 10:30 AM (Physiotherapy)

**Expected Result**: 10:30 AM slot shows as unavailable

**Verification**:
```sql
SELECT * FROM scheduler_activities
WHERE staff_id = <dr_smith_id> 
AND DATE(start_at) = '2026-05-15'
AND department_id = <physio_dept_id>;
-- Should show block even though Biomechanics meeting
```

---

### Test 4: Multi-Department Appointment Requests ✓
**Precondition**: Dr. Smith assigned to Biomechanics (primary) + Physiotherapy

**Steps**:
1. Login as Dr. Smith
2. View "Specialist" or calendar tab
3. Filter/view pending appointment requests

**Expected Result**: Sees requests for BOTH Biomechanics AND Physiotherapy

**Verification**:
```sql
SELECT COUNT(DISTINCT ar.department_id)
FROM appointment_requests ar
WHERE ar.assigned_staff_id IS NULL
AND ar.department_id IN (
    SELECT department_id FROM user_department_mapping 
    WHERE user_id = <dr_smith_user_id>
);
-- Should return: 2 (Biomechanics + Physiotherapy departments)
```

---

### Test 5: Package Credit Deduction ✓
**Precondition**: Athlete has 5 Physio + 5 SNC credits

**Steps**:
1. Athlete books Dr. Smith for Physiotherapy session
2. Verify `registrations.physio_used` incremented
3. Verify `registrations.snc_used` unchanged

**Verification**:
```sql
SELECT physio_used, snc_used 
FROM registrations 
WHERE id = <athlete_registration_id>;
-- After booking: physio_used should be 1, snc_used should be 0
```

---

### Test 6: Athlete Booking Permission ✓
**Precondition**: Athlete trying to book Dr. Smith for his secondary department

**Steps**:
1. Login as Athlete
2. Navigate to booking
3. Select Dr. Smith as specialist
4. Select Physiotherapy department
5. Attempt to book

**Expected Result**: Booking succeeds (NOT blocked because it's secondary)

**Verification**:
```php
// In submit_appointment_request.php, debug:
echo "Specialist mapped depts: ";
print_r($specialist_mapped_depts);
echo "Requested dept: " . $department_id;
echo "Allowed: " . (in_array($department_id, $specialist_mapped_depts) ? 'YES' : 'NO');
```

---

## Regression Testing

### Existing Functionality Should Not Break

- [ ] **Single-Department Specialists**
  - Still book appointments correctly
  - Dashboard displays correctly
  - Fill Report works as before

- [ ] **Legacy users.department_id**
  - Specialists without user_department_mapping still work
  - Fallback to primary dept functions correctly

- [ ] **HOD Operations**
  - HOD still creates appointment requests
  - HOD still assigns appointments
  - Scope correctly limited to HOD's department

- [ ] **Patient Packages**
  - Credits still deduct correctly
  - Package validation still enforces limits
  - Multi-dept packages work correctly

- [ ] **Attendance Tracking**
  - Specialist attendance still tracked
  - In-office checks still work

---

## Error Scenarios

### Scenario 1: user_department_mapping Doesn't Exist
**Behavior**: Should gracefully create table
```php
// System auto-creates with AUTO_INCREMENT PRIMARY KEY
CREATE TABLE IF NOT EXISTS user_department_mapping (...)
```

### Scenario 2: appointment_requests Has NULL department_id
**Behavior**: Department resolution falls back through chain

### Scenario 3: Specialist Not Mapped to Any Department
**Behavior**: Uses users.department_id as fallback

### Scenario 4: Appointment Requests for Unmapped Department
**Behavior**: Specialist doesn't see (correct behavior)

---

## Performance Checklist

- [ ] Database indexes present on user_department_mapping
  ```sql
  SHOW INDEXES FROM user_department_mapping;
  -- Should show index on user_id
  ```

- [ ] Query execution time acceptable (< 100ms)
  - Use EXPLAIN on department queries
  - Monitor with timing on production

- [ ] No N+1 query problems
  - Batch queries where possible
  - Consider session caching of department mappings

---

## Sign-Off Verification

**Before Production Deployment**:

1. **Code Reviewer**: 
   - [ ] Reviewed all 4 modified files
   - [ ] Verified no SQL injection vulnerabilities
   - [ ] Confirmed backward compatibility
   - Signature: ________________

2. **QA Lead**:
   - [ ] Executed all 6 functional tests successfully
   - [ ] Verified no regressions found
   - [ ] Confirmed performance acceptable
   - Signature: ________________

3. **Database Admin**:
   - [ ] Confirmed all tables/columns present
   - [ ] Indexes verified
   - [ ] Backup taken before deployment
   - Signature: ________________

4. **Business Owner**:
   - [ ] Confirmed requirements met
   - [ ] Approved for production
   - [ ] Stakeholders notified
   - Signature: ________________

---

## Critical Success Metrics

**Within 1 hour of deployment**:
- [ ] No error logs in system spiking
- [ ] Dashboard load time < 2 seconds
- [ ] Appointment booking success rate > 95%

**Within 24 hours**:
- [ ] All multi-dept specialists successfully booked appointments
- [ ] Fill Report actions working for all departments
- [ ] No customer complaints about department mismatches

**Within 1 week**:
- [ ] 100+ appointment requests through new system without issues
- [ ] Zero fallback errors in logs
- [ ] Performance stable and consistent

---

## Deployment Rollback Plan

If critical issues found:

```bash
# 1. Revert code
git checkout HEAD~1 -- \
  get_available_slots.php \
  fetch_events_specialist.php \
  book_appointment.php \
  submit_appointment_request.php

# 2. Clear any cached department data
php -r "session_start(); unset($_SESSION['cached_departments']);"

# 3. Restart application servers
systemctl restart apache2  # or your app server

# 4. Verify system functional
curl -s http://localhost/check_status.php | grep OK

# 5. Notify stakeholders
echo "Rollback completed at $(date)"
```

**Estimated Rollback Time**: 5-10 minutes
**Data Loss Risk**: None (code changes only)
**Customer Impact**: Minimal (previous behavior restored)

---

## Support Resources

**Technical Reference**:
- [MULTI_DEPARTMENT_SPECIALIST_FIX_SUMMARY.md](MULTI_DEPARTMENT_SPECIALIST_FIX_SUMMARY.md)
- [TECHNICAL_IMPLEMENTATION_GUIDE.md](TECHNICAL_IMPLEMENTATION_GUIDE.md)

**Debug Logging**:
Enable in PHP config:
```php
error_log in department_session_helpers.php:
error_log("Resolved dept: " . $deptId . " name: " . $deptName);
```

**Escalation Contacts**:
- Code Issues: Development team lead
- Database Issues: Database admin
- User Issues: Support team

---

**Document Version**: 1.0
**Last Updated**: 2026-05-02
**Prepared By**: AI Assistant
**Status**: Ready for Review
