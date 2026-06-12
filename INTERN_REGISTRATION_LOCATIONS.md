# Intern Registration Locations - Complete Analysis

## Summary
This document identifies all locations in the codebase where intern registrations are created in the `registrations` table, enabling mentor auto-allocation integration.

---

## PRIMARY REGISTRATION LOCATION ⭐

### 1. **submit_data.php** (MAIN ENTRY POINT)
**File Path:** [submit_data.php](submit_data.php)
**Purpose:** Main form submission handler for all registration types (Athlete, Visitor, Coach, Intern)

#### Key Points:
- **Lines 1-50:** Captures form data including `category` field
- **Line 131-154:** Validates intern-specific data (Aadhaar, photo, NOC)
- **Line 226:** **MAIN INSERT** - Creates the registration record
  ```php
  $stmt = $conn->prepare("INSERT INTO registrations ($cols) VALUES ($placeholders)");
  $reg_id = $ok ? $conn->insert_id : 0;
  ```

#### Intern-Specific Processing (AFTER INSERT):
- **Lines 273-450:** Handles intern-specific post-registration setup:
  - Uploads photo file
  - Calculates batch code and batch number
  - Updates registration with: aadhaar_number, photo_path, noc_path, batch_code, reason_for_internship
  - Creates user account with credentials
  - Sends registration success email

#### 🔧 INTEGRATION POINT:
**Location:** After line 449 (after user account creation, before email sending)
**Function to call:** `auto_allocate_mentor_for_intern()`
**Parameters needed:**
- `$conn` - Database connection
- `$reg_id` - The newly created registration ID
- `$batch_month` - Current month in 'YYYY-MM' format: `date('Y-m')`
- `$active_mentors` - Optional (can be fetched by function)

---

## SECONDARY REGISTRATION LOCATIONS

### 2. **super_user_quick_impersonate.php**
**File Path:** [super_user_quick_impersonate.php](super_user_quick_impersonate.php)
**Lines:** 88-95

**Purpose:** Admin tool to create shadow/impersonation accounts
**Intern Registration Code:**
```php
if ($cat === 'intern') {
    $stRegIns = $conn->prepare(
        "INSERT INTO registrations (full_name, email, phone, category, reg_date, batch_code, batch_number, college) 
         VALUES (?, ?, '', 'intern', ?, ?, ?, 'Super User')"
    );
    $stRegIns->bind_param('ssssi', $shadowFullName, $shadowUsername, $nowDate, $batchCode, $batchNumber);
    $stRegIns->execute();
    $registrationId = (int)$conn->insert_id;
}
```

**Integration Note:** This is typically for admin testing/setup. Auto-allocation may or may not be desired here.

---

### 3. **ajax_renew_package.php**
**File Path:** [ajax_renew_package.php](ajax_renew_package.php)
**Lines:** 35-65

**Purpose:** Renews/creates new registration for package renewal (copying from existing registration)
**Intern Registration Code:**
```php
$stIns = $conn->prepare("INSERT INTO registrations ($cols) VALUES ($vals)");
$stIns->bind_param("ssssssssssss", 
    $orig['full_name'], 
    $orig['email'], 
    $orig['phone'], 
    $orig['category'],    // May be 'intern'
    // ... other fields
);
```

**Integration Note:** This is for renewal/re-registration. Check if auto-allocation should be triggered for renewals.

---

### 4. **it_athlete_visitors.php**
**File Path:** [it_athlete_visitors.php](it_athlete_visitors.php)
**Line:** 495

**Purpose:** IT admin page to add visitors/companies
**Code:**
```php
$stmt = $conn->prepare(
    "INSERT INTO registrations (full_name, email, category, college, coach_name, coach_email, reg_date) 
     VALUES (?, ?, 'company', ?, ?, ?, NOW())"
);
```

**Integration Note:** This uses 'company' category, not 'intern' - may not need auto-allocation.

---

### 5. **register.php**
**File Path:** [register.php](register.php)
**Line:** 271

**Purpose:** Project module registration handler (different from main registration)
**Code:**
```php
$sql = "INSERT INTO `$registrationsTable` (" . implode(', ', $insertCols) . ") VALUES ($ph)";
$ins = $conn->prepare($sql);
$ins->bind_param($insertTypes, ...$insertVals);
$ins->execute();
```

**Integration Note:** This is for project-specific registrations. Check if 'intern' category is used here.

---

### 6. **api_submit_coach_registration.php**
**File Path:** [api_submit_coach_registration.php](api_submit_coach_registration.php)
**Line:** 224

**Purpose:** API endpoint for coach registration
**Code:**
```php
$stmt = $conn->prepare(
    "INSERT INTO registrations (full_name, email, coach_name, coach_email, reg_date, coach_form_data, category) 
     VALUES (?, ?, ?, ?, ?, ?, ?)"
);
```

**Integration Note:** For coaches. Check if 'intern' category is supported.

---

## MENTOR AUTO-ALLOCATION FUNCTION

**Location:** [includes/mentor_rotation_helper.php](includes/mentor_rotation_helper.php)
**Function Name:** `auto_allocate_mentor_for_intern()`
**Lines:** 292-388

### Function Signature:
```php
function auto_allocate_mentor_for_intern(
    mysqli $conn, 
    int $registration_id, 
    string $batch_month, 
    array $active_mentors = []
): array
```

### Return Value:
```php
[
    'success' => bool,              // Whether allocation was successful
    'assigned_mentor_id' => ?int,   // The assigned mentor's ID
    'mentor_name' => ?string,       // The assigned mentor's name
    'message' => string             // Status/error message
]
```

### What it does:
1. Validates the registration ID
2. Fetches active Physio/S&C mentors (if not provided)
3. Checks if assignments already exist
4. Gets next mentor in rotation
5. Creates mentor assignments for all 4 weeks (same mentor)
6. Logs the allocation

### Dependencies:
- Helper functions in same file:
  - `get_active_mentors_by_departments()` - Fetches active mentors
  - `get_next_mentor_in_rotation()` - Gets next mentor in rotation
  
- Database tables:
  - `intern_mentor_assignments` - Stores the assignments
  - `mentor_rotation_log` - Logs the allocation

---

## RECOMMENDED INTEGRATION STRATEGY

### Option 1: Integrate into submit_data.php (RECOMMENDED)
**Where:** [submit_data.php](submit_data.php) - After line 449 (after user account creation)

**Code to Add:**
```php
// Auto-allocate mentor for newly registered intern
if ($category === 'intern' && $reg_id > 0) {
    require_once __DIR__ . '/includes/mentor_rotation_helper.php';
    $batch_month = date('Y-m');
    $mentor_result = auto_allocate_mentor_for_intern($conn, $reg_id, $batch_month);
    
    if ($mentor_result['success']) {
        error_log("Mentor auto-allocated for intern #" . $reg_id . ": " . $mentor_result['mentor_name']);
    } else {
        error_log("Mentor auto-allocation failed for intern #" . $reg_id . ": " . $mentor_result['message']);
    }
}
```

**Why this location:**
- ✅ Main registration entry point
- ✅ After registration record is created
- ✅ After batch code is set (needed for mentor assignment)
- ✅ Before success notification is sent

---

## RELATED FILES

### Mentor Management Files:
- [internship_coordinator.php](internship_coordinator.php) - Frontend for mentor assignment management
- [ajax_import_mentor_allocation.php](ajax_import_mentor_allocation.php) - Import mentor assignments from Excel
- [ajax_save_bulk_mentors.php](ajax_save_bulk_mentors.php) - Save bulk mentor assignments
- [download_mentor_allocation_template.php](download_mentor_allocation_template.php) - Download template

### Registration Related Files:
- [it_interns.php](it_interns.php) - IT dashboard showing all interns
- [api_dashboard_intern_clusters.php](api_dashboard_intern_clusters.php) - API for intern clusters
- [register.html](register.html) - Registration form (HTML)

### Database Tables Involved:
- `registrations` - Main registrations table (where INSERT happens)
- `intern_mentor_assignments` - Stores mentor week assignments
- `mentor_rotation_log` - Logs allocation history
- `users` - User accounts (created for interns)

---

## TESTING CHECKLIST

When implementing the integration:

- [ ] Verify mentor auto-allocation is called when intern registers via main form
- [ ] Confirm mentor assignments are created in `intern_mentor_assignments` table
- [ ] Check that allocation is logged in `mentor_rotation_log`
- [ ] Test with multiple interns to ensure rotation works
- [ ] Verify no duplicate allocations are created
- [ ] Test when no active mentors available (error handling)
- [ ] Confirm mentor name is logged/displayed correctly
- [ ] Test edge cases (single mentor, all mentors busy, etc.)

---

## NOTES

1. **Batch Month Requirement:** The auto-allocation function uses batch_month which should be set BEFORE auto-allocation is called. In submit_data.php, batch code/number is calculated at lines 295-350, so the auto-allocation should be called after that point.

2. **Active Mentors:** The function looks for mentors in 'Physiotherapy' and 'Strength & Conditioning' departments.

3. **Rotation:** The function uses `get_next_mentor_in_rotation()` which tracks position to distribute load evenly.

4. **Same Mentor for All Weeks:** Currently, the same mentor is assigned to all 4 weeks. This can be modified if rotation per week is needed.

5. **Email Integration:** The success/failure of mentor allocation is NOT currently included in the registration success email. Consider adding this information to email templates if desired.
