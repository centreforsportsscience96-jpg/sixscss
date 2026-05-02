# Department Context Issues Report
## Sports Science Engine - Appointment Department Handling Analysis

**Report Date:** May 2, 2026  
**Scope:** Places where specialist/staff primary department is used instead of appointment-specific department

---

## Summary
Found 4 critical locations where the codebase falls back to the staff member's primary department from the `users` table instead of using the appointment-specific department from `appointment_requests` or `registrations` tables.

---

## Issues Found

### 1. **fetch_events_specialist.php - Line 390**
**Severity:** HIGH  
**File:** [fetch_events_specialist.php](fetch_events_specialist.php#L390)

**Problem:**
```php
$ar_where[] = "(ar.assigned_staff_id = ? OR (ar.assigned_staff_id IS NULL AND ar.department_id = (SELECT department_id FROM users WHERE staff_id = ? LIMIT 1)))";
```

**Issue:**
- When `ar.assigned_staff_id IS NULL`, the query falls back to the Staff member's **primary department** from `users.department_id`
- This bypasses the actual appointment's specific department in `ar.department_id`
- In multi-department scenarios, a specialist assigned to multiple departments might get appointments from their primary department only
- The logic should directly use `ar.department_id` instead of querying the user's primary department

**Impact:**
- Appointment requests for departments other than the specialist's primary department may not be displayed
- HOD appointment routing by department may fail to show requests routed to other departments this specialist covers

**Suggested Fix:**
Replace the subquery with direct department_id comparison from appointment_requests table

---

### 2. **get_available_slots.php - Line 102**
**Severity:** HIGH  
**File:** [get_available_slots.php](get_available_slots.php#L102)

**Problem:**
```php
$r = $conn->query("SELECT start_at, end_at FROM scheduler_activities WHERE (staff_id = $staff_id OR (department_id IS NOT NULL AND department_id IN (SELECT department_id FROM users WHERE staff_id=$staff_id))) AND (DATE(start_at) = '$esc_date' OR DATE(end_at) = '$esc_date')");
```

**Issue:**
- Query retrieves scheduler_activities records that match the staff member's **primary department** only
- Uses `(SELECT department_id FROM users WHERE staff_id=$staff_id)` to get the primary department
- Does not consider other departments the specialist might be assigned to via `user_department_mapping`
- Scheduler blocks (meetings, tasks) from other departments won't be recognized as conflicts

**Impact:**
- Available slots calculation may be wrong when specialist works in multiple departments
- Booking conflicts may not be detected correctly for session activities in secondary departments

**Note:** This query also doesn't account for `user_department_mapping` which allows specialists to be assigned to multiple departments

---

### 3. **book_appointment.php - Lines 242 and 307**
**Severity:** HIGH  
**File:** [book_appointment.php](book_appointment.php#L242)  
[book_appointment.php](book_appointment.php#L307)

**Problem - Line 242:**
```php
$ud = $conn->prepare("SELECT u.department_id FROM users u INNER JOIN staff s ON s.user_id = u.id WHERE s.staff_id = ? LIMIT 1");
```

**Problem - Line 307 (duplicate logic):**
```php
$ud = $conn->prepare("SELECT u.department_id FROM users u INNER JOIN staff s ON s.user_id = u.id WHERE s.staff_id = ? LIMIT 1");
```

**Issue:**
- Both locations fetch the staff member's **primary department_id** from the `users` table
- Used as fallback when `requested_department_id` and `registrations.allotted_department_id` are not available
- Leads to appointments always being booked to the specialist's primary department
- Does not respect the appointment-specific context

**Context (Lines 232-250 and 294-315):**
```php
$target_dept_id = ($requested_department_id > 0) ? $requested_department_id : 0;
if ($target_dept_id <= 0) {
    $rd = $conn->prepare("SELECT allotted_department_id FROM registrations WHERE id = ? LIMIT 1");
    if ($rd) {
        $rd->bind_param("i", $registration_id);
        $rd->execute();
        $rr = $rd->get_result()->fetch_assoc();
        $rd->close();
        $target_dept_id = (int) ($rr['allotted_department_id'] ?? 0);
    }
}
if ($target_dept_id <= 0) {
    // ISSUE: Falls back to staff's primary department
    $ud = $conn->prepare("SELECT u.department_id FROM users u INNER JOIN staff s ON s.user_id = u.id WHERE s.staff_id = ? LIMIT 1");
    if ($ud) {
        $ud->bind_param("i", $staff_id);
        $ud->execute();
        $ur = $ud->get_result()->fetch_assoc();
        $ud->close();
        if ($ur) $target_dept_id = (int)$ur['department_id'];
    }
}
```

**Impact:**
- Appointments may be booked to staff's primary department regardless of actual request/context
- Patient packages and billing credits may be deducted from wrong department
- If specialist is mapped to multiple departments via `user_department_mapping`, only primary dept is considered

---

### 4. **submit_appointment_request.php - Lines 94-110**
**Severity:** MEDIUM  
**File:** [submit_appointment_request.php](submit_appointment_request.php#L94)

**Problem:**
```php
$sq = $conn->prepare("SELECT u.department_id, TRIM(COALESCE(s.department,'')) AS staff_dept_label FROM staff s INNER JOIN users u ON u.id = s.user_id AND u.role IN ('Specialist','Centre Head') WHERE s.staff_id = ? LIMIT 1");
if ($sq) {
    $sq->bind_param('i', $asid);
    $sq->execute();
    $sr = $sq->get_result()->fetch_assoc();
    $sq->close();
    if ($sr) {
        $specialist_dept_id = (int)($sr['department_id'] ?? 0);
        // ... uses specialist_dept_id which is primary department
    }
}
```

**Issue:**
- Fetches staff's primary department_id from `users.department_id`
- Called in context of creating appointment request where the department context should come from the appointment, not the staff's primary assignment
- Variable `$specialist_dept_id` is used later for department-specific logic

**Impact:**
- Fallback department assignment uses primary department instead of appointment context
- May cause incorrect department allocation for appointment requests

---

## Related Database Tables

### Tables Involved in Appointment Context:
- **appointment_requests** - Stores appointment-specific department via `appointment_requests.department_id`
- **registrations** - Stores athlete allocation via `registrations.allotted_department_id` and `registrations.referred_to_department_id`
- **users** - Stores staff's **primary** department via `users.department_id` (SHOULD NOT be used for appointment context)
- **user_department_mapping** - Maps users to multiple departments (currently ignored in fallback logic)
- **staff** - Stores staff info
- **session_allocations** - Stores session-specific department via `session_allocations.department_id`

---

## Recommended Actions

### Priority 1: fetch_events_specialist.php (Line 390)
- Remove subquery fallback to `users.department_id`
- Use `ar.department_id` directly
- Consider joining to `user_department_mapping` if multi-dept support needed

### Priority 2: get_available_slots.php (Line 102)
- Replace subquery with direct reference to department context
- Consider appointment_requests table or session_allocations table for department context
- Account for `user_department_mapping` for multi-department specialists

### Priority 3: book_appointment.php (Lines 242, 307)
- Ensure department falls back to appointment context (appointment_requests.department_id)
- Not to staff's primary department
- Use `user_department_mapping` if specialist assigned to multiple departments

### Priority 4: submit_appointment_request.php (Lines 94-110)
- Verify if specialist's primary department is the correct fallback
- May need to check appointment context first

---

## Multi-Department Context
The codebase has `user_department_mapping` table but these queries don't check it. Consider:
- A specialist assigned to Physio (primary) and Psychology
- An appointment requested for Psychology
- Current code would default to Physio if appointment dept not provided
- Correct behavior: Should use appointment_requests.department_id or fail appropriately

---

## Testing Recommendations
1. Create appointments for specialists with multiple department mappings
2. Book appointments without explicitly specifying department
3. Verify department assignment comes from appointment context, not staff primary dept
4. Check available slots calculation with multi-dept specialists
5. Verify HOD can see all appointment requests regardless of specialist's primary dept

