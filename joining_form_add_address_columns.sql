-- Add structured address fields (postal code, city, state, country) for permanent and present address.
-- Run once if joining_form_submissions already exists.

ALTER TABLE joining_form_submissions
  ADD COLUMN permanent_postal_code VARCHAR(20) NULL AFTER permanent_address_line2,
  ADD COLUMN permanent_city VARCHAR(100) NULL AFTER permanent_postal_code,
  ADD COLUMN permanent_state VARCHAR(100) NULL AFTER permanent_city,
  ADD COLUMN permanent_country VARCHAR(100) NULL AFTER permanent_state,
  ADD COLUMN present_postal_code VARCHAR(20) NULL AFTER present_address_line2,
  ADD COLUMN present_city VARCHAR(100) NULL AFTER present_postal_code,
  ADD COLUMN present_state VARCHAR(100) NULL AFTER present_city,
  ADD COLUMN present_country VARCHAR(100) NULL AFTER present_state;
