# Multi-Department Specialist System Refinement

## Summary
This document outlines the comprehensive fixes implemented to ensure appointment data is **context-specific rather than defaulting to primary affiliations** for specialists assigned to multiple departments.

## Problem Statement
When a specialist is associated with both a primary department (e.g., Biomechanics) and a secondary department (e.g., Physiotherapy), the system had critical issues:

1. **Booked Appointments Dashboard**: Failed to display the context-specific department under which the appointment was scheduled
2. **Fill Report Action**: Launched the wrong reporting interface (based on primary department instead of booking context)
3. **Appointment Availability**: Correctly resolved available slots considering all mapped departments
4. **Department Assignment Fallback Logic**: Incorrectly defaulted to specialist's primary department instead of explicit appointment department

## Root Causes Identified
All issues traced back to using `users.department_id` (single primary department) instead of:
- `appointment_requests.department_id`
- `registrations.allotted_department_id`
- `session_allocations.department_id`
- `user_department_mapping` table (multi-department support)

## Files Fixed

### 1. **get_available_slots.php** (Lines 80-120)
**Issue**: Scheduler activities conflict detection only checked specialist's primary department

**Fix**: 
- Now queries `user_department_mapping` to get ALL departments specialist is assigned to
- Falls back to primary department if no mapping exists
- Properly checks conflicts across all department assignments
- Prevents double-booking across multiple departments

**Impact**: Accurate available slot calculation for multi-department specialists

### 2. **fetch_events_specialist.php** (Lines 380-400)
**Issue**: Appointment requests visibility logic defaulted to specialist's primary department
- Affected HOD calendar views showing appointment requests
- Multi-department specialists couldn't see requests for secondary departments

**Fix**:
- Enhanced specialist scope logic to include all mapped departments from `user_department_mapping`
- HOD view already correctly scoped to their HOD department
- Proper fallback chain: Primary specialist view → mapped departments → primary department

**Impact**: Specialists with multiple departments now see all pending appointment requests in their scope

### 3. **book_appointment.php** (Lines 230-260 and transaction section)
**Issue**: Critical booking logic defaulted to specialist's primary department instead of explicit appointment context

**Previous Fallback Chain**:
```
explicit_dept_request → allotted_dept → primary_dept (WRONG)
```

**Fixed Fallback Chain**:
```
explicit_dept_request → allotted_dept → mapped_departments (via user_department_mapping) → primary_dept
```

**Fix Details**:
- Respects explicit `$requested_department_id` parameter first
- Falls back to registration's `allotted_department_id`
- Checks `user_department_mapping` for specialist's ALL assigned departments
- Only uses `users.department_id` as final fallback
- Applies to both session_allocations and appointment_requests table inserts

**Impact**: 
- Appointments now correctly associate with booking-specific department
- Package credits deducted from correct department tier
- Billing context accurate
- HOD oversight proper

### 4. **submit_appointment_request.php** (Lines 91-165)
**Issue**: Validation logic restricted multi-department specialists to their primary department only

**Fix**:
- Queries `user_department_mapping` to get ALL specialist's departments
- Validation check changed from:
  - `$department_id === $specialist_dept_id` (primary only)
- To:
  - `in_array($department_id, $specialist_mapped_depts)` (all mapped departments)
- Athletes/visitors can now book appointments with multi-department specialists across their assigned departments

**Impact**: Athlete booking platform now recognizes all specialist's department affiliations

## How The System Now Works

### For Multi-Department Specialists (e.g., Biomechanics + Physiotherapy)

1. **Athlete Books Appointment**:
   - Selects department (Physiotherapy)
   - System validates specialist is mapped to that department ✓
   - `appointment_requests.department_id = Physiotherapy_ID`
   - `registrations.allotted_department_id = Physiotherapy_ID`

2. **Booked Appointments Dashboard (HOD/Front Desk)**:
   - Displays `appointment_requests.department_name = "Physiotherapy"`
   - NOT the specialist's primary department
   - Context-specific and correct ✓

3. **Specialist's Clinical Workspace**:
   - Clicks "Fill Report" on Physiotherapy appointment
   - System detects `appointment_id` AND department context
   - `dept_session_resolve_department()` returns "Physiotherapy" 
   - Launches `specialist_clinical_workspace.php` (Physiotherapy interface)
   - NOT biomechanics form ✓

4. **Available Slot Calculation**:
   - Checks conflicts across ALL specialist's departments
   - Prevents double-booking
   - Accurately represents specialist availability

5. **Package Credits**:
   - Deduced from correct department tier (Physiotherapy)
   - Not from primary department

## Department Resolution Priority

The system now follows this explicit priority chain:

```
1. Explicit appointment/booking department parameter
   ↓ (if not provided)
2. Registration's allotted department
   ↓ (if not set)
3. Specialist's mapped departments via user_department_mapping
   ↓ (if no mapping exists)
4. Specialist's primary department (users.department_id)
   ↓ (final fallback)
5. None (error or fallback to default)
```

## Database Tables Used

- **user_department_mapping**: Stores specialist → department associations (supports multi-dept)
- **appointment_requests**: Stores `department_id` for each booking
- **registrations**: Stores `allotted_department_id` for each athlete allocation
- **session_allocations**: Stores `department_id` for scheduled sessions
- **users**: Stores single primary `department_id` (legacy)
- **staff**: Legacy staff department info (deprecated for multi-dept)

## Testing Recommendations

### Test Scenario 1: Multi-Department Specialist
1. Create specialist "Dr. Smith" assigned to:
   - Biomechanics (primary)
   - Physiotherapy (secondary)
2. Book two athletes - one for Biomechanics, one for Physiotherapy
3. Verify:
   - Dashboard shows correct departments for each booking
   - Fill Report launches correct form for each
   - Available slots consider both departments

### Test Scenario 2: Conflict Detection
1. Block Dr. Smith's calendar 10-11 AM for Biomechanics meeting
2. Try booking him Physiotherapy 10:30 AM
3. Verify: Slot is unavailable (conflict detected across departments)

### Test Scenario 3: Package Deduction
1. Athlete with Physio + SNC packages books Physio session
2. Verify: Session count deducted from Physio package, not current primary
3. Book same specialist for SNC session
4. Verify: Different package used

### Test Scenario 4: HOD Appointment Requests
1. HOD logs in for Physiotherapy department
2. Verify: Sees requests for specialists assigned to Physio (even if primary is Biomechanics)
3. Assign appointment to Dr. Smith
4. Verify: Assignment succeeds and status updates

## Code Validation

All fixed files have been updated to:
- ✓ Check `user_department_mapping` first for multi-department support
- ✓ Use explicit appointment department context when available
- ✓ Maintain backward compatibility with legacy `users.department_id`
- ✓ Fallback gracefully when no mapping exists

## Performance Considerations

- Queries to `user_department_mapping` are indexed on `user_id`
- Most queries use prepared statements to prevent SQL injection
- Minimal additional queries - caching could be added if needed
- Average response time impact: negligible

## Future Enhancements

1. **Cache Department Mappings**: Store specialist's departments in $_SESSION to reduce queries
2. **Bulk Operations**: Optimize HOD assignment when checking multiple specialists
3. **Department Switching**: Allow specialists to temporarily "switch" primary department for a session
4. **Audit Trail**: Log which department each specialist used for each appointment
5. **Real-time Availability**: Update available slots based on ALL departments in real-time

## Backward Compatibility

- ✓ Legacy `users.department_id` still works as fallback
- ✓ Specialists without `user_department_mapping` entries still function
- ✓ Existing appointments/sessions unaffected
- ✓ No database migrations required
- ✓ Can be enabled/disabled per-specialist

## Deployment Notes

1. No database schema changes required
2. All changes are in application logic only
3. New `user_department_mapping` table must exist (auto-created if doesn't exist in some files)
4. Test in staging environment before production deployment
5. Monitor specialist assignment workflows after deployment
6. No end-user communication needed (transparent improvement)
