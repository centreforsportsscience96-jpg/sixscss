-- Run this SQL to add new registration form columns for Athlete, Special Athlete, and Visitor.
-- Add columns only if they do not exist (run each ALTER separately; ignore error if column already exists).

ALTER TABLE registrations ADD COLUMN level VARCHAR(50) NULL COMMENT 'Recreational/Amateur/Professional' AFTER sport_type;
ALTER TABLE registrations ADD COLUMN dominant_side VARCHAR(20) NULL COMMENT 'Right/Left' AFTER level;
ALTER TABLE registrations ADD COLUMN pain_area VARCHAR(200) NULL AFTER dominant_side;
ALTER TABLE registrations ADD COLUMN type_of_problem VARCHAR(100) NULL COMMENT 'Orthopaedic/Sport/Musculoskeletal/Neurology/Geriatric/Other' AFTER pain_area;
ALTER TABLE registrations ADD COLUMN type_of_problem_other VARCHAR(100) NULL COMMENT 'Specify when Type of Problem is Other' AFTER type_of_problem;
ALTER TABLE registrations ADD COLUMN how_know_css VARCHAR(300) NULL COMMENT 'How did you come to know about CSS' AFTER type_of_problem_other;
