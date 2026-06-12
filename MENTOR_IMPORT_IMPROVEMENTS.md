# Mentor Import Logic Improvements

## Overview
The mentor import functionality in `ajax_import_mentor_allocation.php` has been enhanced to provide more robust intern and mentor matching while preventing false positives and improving the user experience.

## Key Improvements Implemented

### 1. **Active Interns-Only Filtering** ✓
- **Issue**: Import could match against past interns (those with certificates)
- **Solution**: Query now explicitly filters for `certificate_issued = 0`
- **Location**: Database query in `ajax_import_mentor_allocation.php` (lines ~370-382)
- **Details**:
  - Only interns from the currently selected cohort with `certificate_issued = 0` are considered
  - Past interns (those with completed certificates) are automatically excluded
  - Error message clarified: "Intern not found in the selected active cohort"

### 2. **Robust Fuzzy Mentor Name Matching** ✓
- **Issue**: Mentor names must match exactly by key, causing false negatives for minor naming variations
- **Solution**: Implemented new `mentor_import_resolve_mentor()` function using fuzzy matching
- **Location**: New function in `ajax_import_mentor_allocation.php` (lines ~192-220)
- **Algorithm**:
  - Score threshold: 80+ (same as intern matching)
  - Accepts fuzzy matches within 6 points of best match
  - Uses token-based and similarity_text algorithms
  - Fallback from exact match to fuzzy match for better coverage
- **Benefits**:
  - "John Smith" matches "John" or "J. Smith"
  - Minor spelling variations are handled
  - Maintains high accuracy threshold to avoid false matches

### 3. **Comprehensive Department Abbreviation Mapping** ✓
- **Issue**: Department abbreviations must be properly recognized and mapped to mentors
- **Solution**: Enhanced `mentor_import_department_kind()` function with multiple pattern matching
- **Location**: Updated function in `ajax_import_mentor_allocation.php` (lines ~227-249)
- **Supported Variations**:
  - Exact matches: "snc", "sc", "sandc"
  - Full names: "strengthconditioning", "strengthandconditioning"
  - Flexible spacing: "S&C", "S &C", "S & C", "S  &  C"
  - Fuzzy: "strength" + "conditioning" together
- **Behavior**:
  - If one S&C mentor exists: Auto-assign (status: 'valid')
  - If multiple S&C mentors exist: Present choice dropdown (status: 'department_choice')
  - If no S&C mentors exist: Mark as invalid with clear message

### 4. **Improved Mentor Resolution with Multiple Match Handling** ✓
- **Issue**: Multiple mentor matches were marked as invalid instead of offering choices
- **Solution**: Modified logic to offer choice dropdowns when multiple mentors match
- **Location**: Week processing loop in `ajax_import_mentor_allocation.php` (lines ~609-666)
- **Flow**:
  1. Check if raw value is a department abbreviation → handle via department logic
  2. Try exact key match in `$mentors_by_name` index (fast path)
  3. If no exact match, use fuzzy `mentor_import_resolve_mentor()` (comprehensive path)
  4. Result handling:
     - Single match → Auto-assign as valid
     - Multiple matches → Offer dropdown choice (status: 'department_choice')
     - No matches → Mark as invalid

### 5. **Clear Review Screen with Actionable Feedback** ✓
- **Status Indicators**:
  - ✓ **valid** (green): Automatically resolved, ready to save
  - ⚠ **department_choice** (amber): User must choose from dropdown
  - ✗ **invalid** (red): Manual review/correction needed
  - ⊘ **blank** (gray): No mentor assigned for this week
- **Error Messages**:
  - Grouped by type: "Unmatched interns" and "Invalid mentor names"
  - Each shows row number, intern/mentor name, and specific reason
  - First 8 shown inline, additional count displayed if more exist
- **User Actions**:
  - Make dropdown selections before saving
  - Manual edits possible in the table
  - Clear distinction between system-matched and needs-choice rows

## Technical Details

### Matching Algorithm Scores
- **Intern Name Matching**:
  - Exact key match: 100
  - Substring match: 94
  - All tokens present in system name: 92
  - All system tokens in excel name: 90
  - Significant overlap (75%+): 84
  - Similarity percentage 82+: Variable (82-99)
  - Threshold: 80 minimum, best±4 range

- **Mentor Name Matching**:
  - Same algorithm as intern matching
  - Threshold: 80 minimum, best±6 range (slightly looser for flexibility)
  - College used as secondary validation factor for interns

### College Field Validation
- Used as disambiguator when multiple matches exist
- Matching score 100: Exact match, 80: Substring/fuzzy match, 0: No match
- Prioritizes matches with higher college scores
- Prevents incorrect assignments for common names

## Summary of Changes

| Aspect | Before | After |
|--------|--------|-------|
| **Active/Past Intern Filter** | May include past interns | Explicitly filters `certificate_issued = 0` |
| **Mentor Name Matching** | Exact key match only | Exact + Fuzzy matching (80+ score) |
| **Multiple Mentor Matches** | Invalid/Error | Presented as user choice |
| **Department Abbreviations** | Limited patterns | Multiple formats supported |
| **S&C Mapping** | No fuzzy patterns | Multiple S&C variations recognized |
| **Review Screen** | Basic preview | Comprehensive status + dropdown choices |
| **College Validation** | Not used for mentors | Used for intern disambiguation |

## Testing Recommendations

1. **Intern Matching Tests**:
   - Test with slight name variations (Jr., Sr., middle initials)
   - Test with different colleges to verify disambiguation
   - Verify past interns (with certificates) are excluded

2. **Mentor Matching Tests**:
   - Test exact names
   - Test partial matches (first names, initials)
   - Test department abbreviations: "SnC", "S&C", "S & C", "Strength & Conditioning"
   - Test multiple S&C mentors (verify dropdown appears)
   - Test single S&C mentor (verify auto-assign)

3. **Integration Tests**:
   - Complete import workflow with mixed matched/unmatched rows
   - Save functionality with dropdown selections
   - Verify assignments saved correctly in database

## Files Modified

- `ajax_import_mentor_allocation.php`:
  - Added `mentor_import_resolve_mentor()` function
  - Enhanced `mentor_import_department_kind()` function
  - Updated intern query for explicit active filter
  - Modified week processing loop to use fuzzy mentor matching
  - Improved multiple match handling with dropdown choices

## User Impact

✓ **Reduced unmatched records** - Fuzzy matching catches minor variations
✓ **Clearer feedback** - Status indicators and dropdown choices
✓ **Automatic S&C mapping** - Department abbreviations work intuitively
✓ **Fewer false positives** - Active cohort focus eliminates past interns
✓ **Better validation** - College field acts as disambiguator
✓ **More flexible input** - Multiple ways to specify departments and mentors
