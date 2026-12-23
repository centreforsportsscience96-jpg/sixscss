-- ==============================================================================
-- Centre for Sports Science (CSS) / SIXS
-- Specialist Dashboard, 5 Department Modules, Scheduler Rules & HOD Analytics
-- Additive Migration (safe to run on top of supabase/schema.sql)
-- ==============================================================================

-- 1. Extend departments with session duration & break buffer settings
ALTER TABLE public.departments
    ADD COLUMN IF NOT EXISTS session_duration INT DEFAULT 30,
    ADD COLUMN IF NOT EXISTS break_duration INT DEFAULT 10;

UPDATE public.departments SET session_duration = 30, break_duration = 5  WHERE LOWER(name) LIKE '%physio%';
UPDATE public.departments SET session_duration = 60, break_duration = 10 WHERE LOWER(name) LIKE '%strength%' OR LOWER(name) LIKE '%s&c%' OR LOWER(code) = 'SNC';
UPDATE public.departments SET session_duration = 60, break_duration = 10 WHERE LOWER(name) LIKE '%biomech%';
UPDATE public.departments SET session_duration = 45, break_duration = 10 WHERE LOWER(name) LIKE '%psych%';
UPDATE public.departments SET session_duration = 45, break_duration = 10 WHERE LOWER(name) LIKE '%nutri%';

-- 2. Extend user_department_mapping with is_hod flag
ALTER TABLE public.user_department_mapping
    ADD COLUMN IF NOT EXISTS is_hod BOOLEAN DEFAULT FALSE;

-- 3. Extend registrations with workflow, allotment, referral & counselling columns
ALTER TABLE public.registrations
    ADD COLUMN IF NOT EXISTS allotted_staff_id INT REFERENCES public.staff(id) ON DELETE SET NULL,
    ADD COLUMN IF NOT EXISTS referred_to_department_id INT REFERENCES public.departments(id) ON DELETE SET NULL,
    ADD COLUMN IF NOT EXISTS appointment_date DATE,
    ADD COLUMN IF NOT EXISTS appointment_time TIME,
    ADD COLUMN IF NOT EXISTS appointment_status VARCHAR(40) DEFAULT 'Pending',
    ADD COLUMN IF NOT EXISTS amount_paid DECIMAL(10,2) DEFAULT 0.00,
    ADD COLUMN IF NOT EXISTS counsellor_staff_id INT REFERENCES public.staff(id) ON DELETE SET NULL,
    ADD COLUMN IF NOT EXISTS counselling_completed BOOLEAN DEFAULT FALSE,
    ADD COLUMN IF NOT EXISTS counselling_notes TEXT,
    ADD COLUMN IF NOT EXISTS counselling_scheduled_date DATE,
    ADD COLUMN IF NOT EXISTS counselling_scheduled_time TIME;

-- 4. Scheduling, Requests, Extensions & Reschedule Queue
CREATE TABLE IF NOT EXISTS public.appointment_requests (
    id SERIAL PRIMARY KEY,
    registration_id INT REFERENCES public.registrations(id) ON DELETE CASCADE,
    department_id INT REFERENCES public.departments(id) ON DELETE SET NULL,
    assigned_staff_id INT REFERENCES public.staff(id) ON DELETE SET NULL,
    requested_date DATE NOT NULL,
    slot_start_time TIME NOT NULL,
    slot_end_time TIME,
    status VARCHAR(30) DEFAULT 'pending',
    notes TEXT,
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS public.session_extensions (
    id SERIAL PRIMARY KEY,
    registration_id INT,
    staff_id INT,
    original_start TIMESTAMPTZ NOT NULL,
    original_end TIMESTAMPTZ NOT NULL,
    extended_start TIMESTAMPTZ NOT NULL,
    extended_end TIMESTAMPTZ NOT NULL,
    department_name VARCHAR(120),
    extension_status VARCHAR(20) NOT NULL DEFAULT 'pending',
    extension_reason TEXT,
    athlete_response_reason VARCHAR(60),
    athlete_response_note TEXT,
    active_block BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMPTZ DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS public.reschedule_queue (
    id SERIAL PRIMARY KEY,
    registration_id INT REFERENCES public.registrations(id) ON DELETE CASCADE,
    original_appointment_date DATE,
    original_appointment_time TIME,
    reason VARCHAR(80) DEFAULT 'session_stopped',
    status VARCHAR(30) DEFAULT 'pending',
    flagged_by_staff_id INT REFERENCES public.staff(id) ON DELETE SET NULL,
    resolved_at TIMESTAMPTZ,
    created_at TIMESTAMPTZ DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS public.scheduler_activities (
    id SERIAL PRIMARY KEY,
    staff_id INT REFERENCES public.staff(id) ON DELETE CASCADE,
    department_id INT REFERENCES public.departments(id) ON DELETE SET NULL,
    title VARCHAR(200) NOT NULL,
    activity_type VARCHAR(40) DEFAULT 'Activity', -- Appointment | Meeting | Activity | Block
    activity_date DATE NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    resource_name VARCHAR(120),
    notes TEXT,
    created_by INT,
    created_at TIMESTAMPTZ DEFAULT NOW()
);

-- 5. Counselling Notes History
CREATE TABLE IF NOT EXISTS public.counselling_notes (
    id SERIAL PRIMARY KEY,
    registration_id INT REFERENCES public.registrations(id) ON DELETE CASCADE,
    counsellor_staff_id INT REFERENCES public.staff(id) ON DELETE SET NULL,
    note_date DATE NOT NULL DEFAULT CURRENT_DATE,
    refer_to_department_id INT REFERENCES public.departments(id) ON DELETE SET NULL,
    note_text TEXT NOT NULL,
    mark_completed BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMPTZ DEFAULT NOW()
);

-- 6. Extend Physiotherapy Case & SOAP tables
ALTER TABLE public.physio_cases
    ADD COLUMN IF NOT EXISTS physio_phase_step INT DEFAULT 1,
    ADD COLUMN IF NOT EXISTS physio_next_phase_requested BOOLEAN DEFAULT FALSE;

ALTER TABLE public.physio_session_reports
    ADD COLUMN IF NOT EXISTS specialist_id INT REFERENCES public.staff(id) ON DELETE SET NULL,
    ADD COLUMN IF NOT EXISTS department_id INT REFERENCES public.departments(id) ON DELETE SET NULL,
    ADD COLUMN IF NOT EXISTS neuro_data JSONB DEFAULT '{}'::jsonb,
    ADD COLUMN IF NOT EXISTS pain_map_data JSONB DEFAULT '{}'::jsonb,
    ADD COLUMN IF NOT EXISTS exercise_plan JSONB DEFAULT '[]'::jsonb,
    ADD COLUMN IF NOT EXISTS phase_step INT DEFAULT 1,
    ADD COLUMN IF NOT EXISTS specialist_free_edit_used BOOLEAN DEFAULT FALSE;

-- 7. Extend S&C Session Reports with full payload & telemetry
ALTER TABLE public.snc_session_reports
    ADD COLUMN IF NOT EXISTS department_id INT REFERENCES public.departments(id) ON DELETE SET NULL,
    ADD COLUMN IF NOT EXISTS appointment_id INT REFERENCES public.session_allocations(id) ON DELETE SET NULL,
    ADD COLUMN IF NOT EXISTS duration_mins INT DEFAULT 60,
    ADD COLUMN IF NOT EXISTS session_load INT DEFAULT 0,
    ADD COLUMN IF NOT EXISTS acwr_ratio DECIMAL(5,2),
    ADD COLUMN IF NOT EXISTS wellness_score INT,
    ADD COLUMN IF NOT EXISTS report_payload JSONB DEFAULT '{}'::jsonb,
    ADD COLUMN IF NOT EXISTS is_completed BOOLEAN DEFAULT FALSE,
    ADD COLUMN IF NOT EXISTS specialist_free_edit_used BOOLEAN DEFAULT FALSE;

-- 8. Extend Biomechanics Pipeline (Testing -> Analysis -> Interpretation -> Reporting)
ALTER TABLE public.biomech_cases
    ADD COLUMN IF NOT EXISTS department_id INT REFERENCES public.departments(id) ON DELETE SET NULL,
    ADD COLUMN IF NOT EXISTS appointment_id INT REFERENCES public.session_allocations(id) ON DELETE SET NULL,
    ADD COLUMN IF NOT EXISTS status VARCHAR(30) DEFAULT 'Testing',
    ADD COLUMN IF NOT EXISTS updated_at TIMESTAMPTZ DEFAULT NOW();

CREATE TABLE IF NOT EXISTS public.biomech_test_catalog (
    id SERIAL PRIMARY KEY,
    category VARCHAR(100) NOT NULL,
    test_name VARCHAR(200) NOT NULL,
    parameter_name VARCHAR(200) NOT NULL,
    unit VARCHAR(50) DEFAULT '',
    max_trials INT DEFAULT 3,
    is_active BOOLEAN DEFAULT TRUE
);

CREATE TABLE IF NOT EXISTS public.biomech_session_data (
    id SERIAL PRIMARY KEY,
    case_id INT REFERENCES public.biomech_cases(id) ON DELETE CASCADE,
    test_catalog_id INT REFERENCES public.biomech_test_catalog(id) ON DELETE SET NULL,
    category VARCHAR(100) NOT NULL,
    test_name VARCHAR(200) NOT NULL,
    parameter_name VARCHAR(200) NOT NULL,
    unit VARCHAR(50) DEFAULT '',
    trials JSONB DEFAULT '[]'::jsonb,
    final_value VARCHAR(100),
    benchmark_rating VARCHAR(40),
    created_at TIMESTAMPTZ DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS public.biomech_case_analysis (
    id SERIAL PRIMARY KEY,
    case_id INT REFERENCES public.biomech_cases(id) ON DELETE CASCADE,
    analysis_type VARCHAR(30) NOT NULL DEFAULT 'analysis', -- analysis | interpretation
    field_key VARCHAR(100) NOT NULL,
    field_label VARCHAR(150),
    field_value TEXT,
    created_by INT,
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS public.biomech_reports (
    id SERIAL PRIMARY KEY,
    case_id INT REFERENCES public.biomech_cases(id) ON DELETE CASCADE,
    athlete_summary TEXT,
    athlete_visualization_links TEXT,
    coach_technique_interpretation TEXT,
    coach_notes_text TEXT,
    tech_detailed_interpretation TEXT,
    tech_actionable_training_plan TEXT,
    report_values JSONB DEFAULT '[]'::jsonb,
    specialist_free_edit_used BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMPTZ DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS public.biomech_benchmarks (
    id SERIAL PRIMARY KEY,
    test_name VARCHAR(200) NOT NULL,
    category VARCHAR(100) NOT NULL,
    sub_category VARCHAR(100),
    min_age INT DEFAULT 0,
    max_age INT DEFAULT 99,
    gender VARCHAR(20) DEFAULT 'All',
    direction VARCHAR(20) DEFAULT 'higher_better', -- higher_better | lower_better
    excellent_min DECIMAL(10,2),
    excellent_max DECIMAL(10,2),
    excellent_label VARCHAR(50),
    good_min DECIMAL(10,2),
    good_max DECIMAL(10,2),
    good_label VARCHAR(50),
    average_min DECIMAL(10,2),
    average_max DECIMAL(10,2),
    average_label VARCHAR(50),
    poor_label VARCHAR(50),
    unit VARCHAR(40) DEFAULT '',
    reference_source VARCHAR(200),
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMPTZ DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS public.biomech_followup_flags (
    id SERIAL PRIMARY KEY,
    case_id INT REFERENCES public.biomech_cases(id) ON DELETE CASCADE,
    athlete_id INT REFERENCES public.registrations(id) ON DELETE CASCADE,
    flag_reason VARCHAR(255) NOT NULL,
    severity VARCHAR(30) DEFAULT 'Medium',
    is_resolved BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMPTZ DEFAULT NOW()
);

-- 9. Psychology Session Reports
CREATE TABLE IF NOT EXISTS public.psychology_session_reports (
    id SERIAL PRIMARY KEY,
    appointment_id INT REFERENCES public.session_allocations(id) ON DELETE SET NULL,
    department_id INT REFERENCES public.departments(id) ON DELETE SET NULL,
    athlete_id INT REFERENCES public.registrations(id) ON DELETE CASCADE,
    specialist_id INT REFERENCES public.staff(id) ON DELETE SET NULL,
    report_payload JSONB NOT NULL DEFAULT '{}'::jsonb,
    specialist_free_edit_used BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

-- 10. Nutrition Session Reports & 24-Hour Dietary Recalls
CREATE TABLE IF NOT EXISTS public.nutrition_session_reports (
    id SERIAL PRIMARY KEY,
    appointment_id INT REFERENCES public.session_allocations(id) ON DELETE SET NULL,
    department_id INT REFERENCES public.departments(id) ON DELETE SET NULL,
    athlete_id INT REFERENCES public.registrations(id) ON DELETE CASCADE,
    specialist_id INT REFERENCES public.staff(id) ON DELETE SET NULL,
    report_payload JSONB NOT NULL DEFAULT '{}'::jsonb,
    hei_score INT,
    specialist_free_edit_used BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS public.nutrition_dietary_recalls (
    id SERIAL PRIMARY KEY,
    registration_id INT REFERENCES public.registrations(id) ON DELETE CASCADE,
    specialist_id INT REFERENCES public.staff(id) ON DELETE SET NULL,
    token VARCHAR(80) UNIQUE NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'Sent', -- Sent | Submitted | Invalidated
    recall_date DATE,
    client_name VARCHAR(255),
    height_cm VARCHAR(50),
    weight_kg VARCHAR(50),
    sport_reason VARCHAR(255),
    age_gender VARCHAR(100),
    meals_payload JSONB NOT NULL DEFAULT '{}'::jsonb,
    specialist_comments JSONB NOT NULL DEFAULT '{}'::jsonb,
    submitted_at TIMESTAMPTZ,
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

-- 11. Report Edit Access Governance
CREATE TABLE IF NOT EXISTS public.report_edit_requests (
    id SERIAL PRIMARY KEY,
    context_type VARCHAR(60) NOT NULL, -- physio_report | snc_report | biomech_case | psychology_report | nutrition_report
    context_id INT NOT NULL,
    requester_staff_id INT REFERENCES public.staff(id) ON DELETE SET NULL,
    requester_name VARCHAR(150),
    subject VARCHAR(255) NOT NULL,
    description TEXT,
    status VARCHAR(30) NOT NULL DEFAULT 'Pending', -- Pending | Granted | Rejected
    reviewed_by VARCHAR(150),
    reviewed_at TIMESTAMPTZ,
    created_at TIMESTAMPTZ DEFAULT NOW()
);

-- Ensure session_extensions stores extension_reason and permits workspace writes
ALTER TABLE public.session_extensions ADD COLUMN IF NOT EXISTS extension_reason TEXT;
ALTER TABLE public.session_extensions DROP CONSTRAINT IF EXISTS session_extensions_staff_id_fkey;
ALTER TABLE public.session_extensions DROP CONSTRAINT IF EXISTS session_extensions_registration_id_fkey;
ALTER TABLE public.session_extensions ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS session_extensions_public_all ON public.session_extensions;
CREATE POLICY session_extensions_public_all
    ON public.session_extensions FOR ALL TO public USING (true) WITH CHECK (true);

