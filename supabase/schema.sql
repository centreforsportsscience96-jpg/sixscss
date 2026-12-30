-- ==============================================================================
-- Centre for Sports Science (CSS) / SIXS - Complete Supabase PostgreSQL Schema
-- ==============================================================================
-- Run this entire script in your Supabase SQL Editor:
-- (Supabase Dashboard -> SQL Editor -> New Query -> Paste & Run)
-- This script creates all 25 application tables, indexes, RLS policies, and seed data.
-- ==============================================================================

-- Enable UUID extension
CREATE EXTENSION IF NOT EXISTS "uuid-ossp";

-- ------------------------------------------------------------------------------
-- 1. DEPARTMENTS & FACILITIES
-- ------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.departments (
    id SERIAL PRIMARY KEY,
    name VARCHAR(150) NOT NULL UNIQUE,
    code VARCHAR(50) NOT NULL UNIQUE,
    description TEXT,
    hod_name VARCHAR(150),
    roles TEXT[] DEFAULT '{}',
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

-- ------------------------------------------------------------------------------
-- 2. BRANCHES & REGIONAL FACILITY NODES
-- ------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.branches (
    id SERIAL PRIMARY KEY,
    branch_code VARCHAR(50) UNIQUE NOT NULL,
    name VARCHAR(200) NOT NULL,
    city VARCHAR(100) NOT NULL,
    state VARCHAR(100) NOT NULL,
    address TEXT,
    contact_person VARCHAR(150),
    phone VARCHAR(50),
    email VARCHAR(255),
    is_active BOOLEAN DEFAULT TRUE,
    staff_count INT DEFAULT 0,
    athlete_count INT DEFAULT 0,
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

-- ------------------------------------------------------------------------------
-- 3. APPLICATION ROLES & ACCESS MATRIX
-- ------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.app_roles (
    id VARCHAR(100) PRIMARY KEY,
    label VARCHAR(150) NOT NULL,
    department_id INT REFERENCES public.departments(id) ON DELETE SET NULL,
    department_name VARCHAR(150),
    description TEXT,
    icon VARCHAR(20) DEFAULT '💼',
    icon_bg VARCHAR(50) DEFAULT 'bg-blue-100/80',
    icon_color VARCHAR(50) DEFAULT 'text-blue-600',
    is_system BOOLEAN DEFAULT FALSE,
    is_active BOOLEAN DEFAULT TRUE,
    show_in_login BOOLEAN DEFAULT TRUE,
    permissions TEXT[] DEFAULT '{}',
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

-- ------------------------------------------------------------------------------
-- 4. USER PROFILES (Linked to Supabase Auth)
-- ------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.profiles (
    id UUID PRIMARY KEY REFERENCES auth.users(id) ON DELETE CASCADE,
    email VARCHAR(255) UNIQUE NOT NULL,
    full_name VARCHAR(255) NOT NULL,
    role VARCHAR(100) NOT NULL DEFAULT 'Specialist',
    username VARCHAR(100),
    phone VARCHAR(50),
    avatar_url TEXT,
    branch_id INT REFERENCES public.branches(id) ON DELETE SET NULL,
    branch_name VARCHAR(200),
    initial_password VARCHAR(255),
    is_active BOOLEAN DEFAULT TRUE,
    is_suspended BOOLEAN DEFAULT FALSE,
    -- ams_permission removed (AMS out of scope; see migration 20261222000200_drop_ams_column.sql)
    centre_head_permission BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

-- ------------------------------------------------------------------------------
-- 5. STAFF MEMBERS (Specialists, Doctors, Coaches, HODs)
-- ------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.staff (
    id SERIAL PRIMARY KEY,
    user_id UUID REFERENCES public.profiles(id) ON DELETE SET NULL,
    staff_id VARCHAR(50) UNIQUE,
    full_name VARCHAR(255) NOT NULL,
    email VARCHAR(255),
    phone VARCHAR(50),
    designation VARCHAR(150),
    primary_department_id INT REFERENCES public.departments(id) ON DELETE SET NULL,
    department_name VARCHAR(150),
    branch_id INT REFERENCES public.branches(id) ON DELETE SET NULL,
    branch_name VARCHAR(200),
    initial_password VARCHAR(255),
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

-- ------------------------------------------------------------------------------
-- 6. MULTI-DEPARTMENT SPECIALIST MAPPING
-- ------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.user_department_mapping (
    id SERIAL PRIMARY KEY,
    staff_id INT REFERENCES public.staff(id) ON DELETE CASCADE,
    department_id INT REFERENCES public.departments(id) ON DELETE CASCADE,
    is_primary BOOLEAN DEFAULT FALSE,
    assigned_at TIMESTAMPTZ DEFAULT NOW(),
    UNIQUE (staff_id, department_id)
);

-- ------------------------------------------------------------------------------
-- 7. REGISTRATIONS (Athletes, Patients, Visitors, Interns)
-- ------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.registrations (
    id SERIAL PRIMARY KEY,
    athlete_uid VARCHAR(50) UNIQUE,
    full_name VARCHAR(255) NOT NULL,
    dob DATE,
    gender VARCHAR(20),
    phone VARCHAR(50),
    email VARCHAR(255),
    address TEXT,
    city VARCHAR(100),
    state VARCHAR(100),
    postal_code VARCHAR(20),
    blood_group VARCHAR(10),
    category VARCHAR(50) DEFAULT 'Athlete',
    billing_category VARCHAR(50) DEFAULT 'Regular',
    sport_type VARCHAR(100),
    dominant_side VARCHAR(20),
    "current_role" VARCHAR(100),
    visit_purpose TEXT,
    college VARCHAR(255),
    course_type VARCHAR(100),
    degree_year VARCHAR(50),
    coord_name VARCHAR(150),
    coord_phone VARCHAR(50),
    coord_email VARCHAR(255),
    coach_name VARCHAR(150),
    coach_phone VARCHAR(50),
    coach_email VARCHAR(255),
    referred_by VARCHAR(150),
    payment_mode VARCHAR(50),
    utr_no VARCHAR(100),
    allotted_department_id INT REFERENCES public.departments(id) ON DELETE SET NULL,
    branch_id INT REFERENCES public.branches(id) ON DELETE SET NULL,
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

-- ------------------------------------------------------------------------------
-- 8. PACKAGES & PROGRAMS
-- ------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.packages (
    id SERIAL PRIMARY KEY,
    name VARCHAR(150) NOT NULL UNIQUE,
    display_name VARCHAR(200) NOT NULL,
    description TEXT,
    department_id INT REFERENCES public.departments(id) ON DELETE SET NULL,
    total_sessions INT NOT NULL DEFAULT 1,
    validity_days INT DEFAULT 30,
    price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

-- ------------------------------------------------------------------------------
-- 9. PATIENT PACKAGES (Purchased & Allocated Packages)
-- ------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.patient_packages (
    id SERIAL PRIMARY KEY,
    registration_id INT REFERENCES public.registrations(id) ON DELETE CASCADE,
    package_id INT REFERENCES public.packages(id) ON DELETE SET NULL,
    assigned_specialist_id INT REFERENCES public.staff(id) ON DELETE SET NULL,
    total_sessions INT NOT NULL DEFAULT 1,
    sessions_completed INT NOT NULL DEFAULT 0,
    status VARCHAR(30) DEFAULT 'Active',
    start_date DATE DEFAULT CURRENT_DATE,
    expiry_date DATE,
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

-- ------------------------------------------------------------------------------
-- 10. SESSION ALLOCATIONS & APPOINTMENTS
-- ------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.session_allocations (
    id SERIAL PRIMARY KEY,
    registration_id INT REFERENCES public.registrations(id) ON DELETE CASCADE,
    staff_id INT REFERENCES public.staff(id) ON DELETE SET NULL,
    department_id INT REFERENCES public.departments(id) ON DELETE SET NULL,
    scheduled_date DATE NOT NULL,
    scheduled_time TIME NOT NULL,
    session_type VARCHAR(100) DEFAULT 'Consultation',
    appointment_type VARCHAR(50) DEFAULT 'In-Person',
    meeting_platform VARCHAR(50) DEFAULT 'Google Meet',
    meeting_link TEXT,
    status VARCHAR(50) DEFAULT 'scheduled',
    notes TEXT,
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

-- ------------------------------------------------------------------------------
-- 11. TREATMENT PRICES & TARIFF MASTER
-- ------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.treatment_prices (
    id SERIAL PRIMARY KEY,
    treatment_code VARCHAR(64) NOT NULL UNIQUE,
    treatment_name VARCHAR(150) NOT NULL,
    amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    department_id INT REFERENCES public.departments(id) ON DELETE SET NULL,
    department_name VARCHAR(100),
    is_extra_treatment BOOLEAN DEFAULT FALSE,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

-- ------------------------------------------------------------------------------
-- 12. INVOICES & BILLING
-- ------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.invoices (
    id SERIAL PRIMARY KEY,
    invoice_id VARCHAR(50) NOT NULL UNIQUE,
    registration_id INT REFERENCES public.registrations(id) ON DELETE CASCADE,
    billed_to VARCHAR(150) NOT NULL,
    total_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    final_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    payment_status VARCHAR(50) DEFAULT 'Pending',
    payment_mode VARCHAR(50),
    installment_plan BOOLEAN DEFAULT FALSE,
    number_of_installments INT DEFAULT 1,
    notes TEXT,
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS public.invoice_lines (
    id SERIAL PRIMARY KEY,
    invoice_id INT REFERENCES public.invoices(id) ON DELETE CASCADE,
    description VARCHAR(255) NOT NULL,
    quantity INT NOT NULL DEFAULT 1,
    unit_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    total DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    created_at TIMESTAMPTZ DEFAULT NOW()
);

-- ------------------------------------------------------------------------------
-- 13. PHYSIOTHERAPY CLINICAL CASES & SOAP NOTES
-- ------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.physio_cases (
    id SERIAL PRIMARY KEY,
    athlete_id INT REFERENCES public.registrations(id) ON DELETE CASCADE,
    specialist_id INT REFERENCES public.staff(id) ON DELETE SET NULL,
    assessment_name VARCHAR(255),
    primary_complaint TEXT,
    current_phase VARCHAR(50) DEFAULT 'Initial',
    snc_referral_at TIMESTAMPTZ,
    created_at TIMESTAMPTZ DEFAULT NOW(),
    closed_at TIMESTAMPTZ
);

CREATE TABLE IF NOT EXISTS public.physio_session_reports (
    id SERIAL PRIMARY KEY,
    case_id INT REFERENCES public.physio_cases(id) ON DELETE CASCADE,
    session_allocation_id INT REFERENCES public.session_allocations(id) ON DELETE SET NULL,
    report_date DATE NOT NULL DEFAULT CURRENT_DATE,
    chief_complaints JSONB,
    hopi TEXT,
    pain_location VARCHAR(255),
    vas_score INT,
    pain_type VARCHAR(100),
    aggravating_factors TEXT,
    relieving_factors TEXT,
    past_medical_history TEXT,
    observation JSONB,
    palpation JSONB,
    rom_data JSONB,
    mmt_data JSONB,
    special_tests JSONB,
    provisional_diagnosis TEXT,
    treatment_plan TEXT,
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

-- ------------------------------------------------------------------------------
-- 14. STRENGTH & CONDITIONING (S&C) REPORTS
-- ------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.snc_session_reports (
    id SERIAL PRIMARY KEY,
    athlete_id INT REFERENCES public.registrations(id) ON DELETE CASCADE,
    specialist_id INT REFERENCES public.staff(id) ON DELETE SET NULL,
    session_date DATE NOT NULL DEFAULT CURRENT_DATE,
    session_focus VARCHAR(150),
    warmup_notes TEXT,
    exercises JSONB,
    rpe_score INT,
    recovery_notes TEXT,
    next_session_goals TEXT,
    created_at TIMESTAMPTZ DEFAULT NOW()
);

-- ------------------------------------------------------------------------------
-- 15. BIOMECHANICS CASES & DATA
-- ------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.biomech_cases (
    id SERIAL PRIMARY KEY,
    athlete_id INT REFERENCES public.registrations(id) ON DELETE CASCADE,
    specialist_id INT REFERENCES public.staff(id) ON DELETE SET NULL,
    test_type VARCHAR(100),
    test_date DATE NOT NULL DEFAULT CURRENT_DATE,
    metrics JSONB,
    summary_analysis TEXT,
    recommendations TEXT,
    created_at TIMESTAMPTZ DEFAULT NOW()
);

-- ------------------------------------------------------------------------------
-- 16. LEAVE REQUESTS
-- ------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.leave_requests (
    id SERIAL PRIMARY KEY,
    staff_id INT,
    staff_name VARCHAR(150),
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    leave_type VARCHAR(50) DEFAULT 'Casual',
    reason TEXT,
    status VARCHAR(30) DEFAULT 'Pending',
    reviewed_by INT,
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

-- ------------------------------------------------------------------------------
-- 17. STAFF ATTENDANCE & TIMESHEETS
-- ------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.staff_attendance (
    id SERIAL PRIMARY KEY,
    staff_id INT,
    staff_name VARCHAR(150),
    date DATE NOT NULL DEFAULT CURRENT_DATE,
    clock_in TIMESTAMPTZ,
    clock_out TIMESTAMPTZ,
    status VARCHAR(30) DEFAULT 'Present',
    total_hours DECIMAL(4,2),
    notes TEXT,
    created_at TIMESTAMPTZ DEFAULT NOW()
);

-- ------------------------------------------------------------------------------
-- 18. STAFF HOLIDAYS CALENDAR
-- ------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.staff_holidays (
    id SERIAL PRIMARY KEY,
    holiday_date DATE NOT NULL UNIQUE,
    holiday_name VARCHAR(150) NOT NULL,
    holiday_type VARCHAR(50) DEFAULT 'National',
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMPTZ DEFAULT NOW()
);

-- ------------------------------------------------------------------------------
-- 19. CASE CONFERENCES & CROSS-DEPARTMENT MEETINGS
-- ------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.cross_department_meetings (
    id SERIAL PRIMARY KEY,
    created_by INT,
    title VARCHAR(200) NOT NULL,
    meeting_at TIMESTAMPTZ NOT NULL,
    location VARCHAR(200),
    departments TEXT[],
    notes TEXT,
    created_at TIMESTAMPTZ DEFAULT NOW()
);

-- ------------------------------------------------------------------------------
-- 20. IT SERVICE TICKETS
-- ------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.it_tickets (
    id SERIAL PRIMARY KEY,
    ticket_code VARCHAR(50) UNIQUE,
    title VARCHAR(255) NOT NULL,
    description TEXT,
    category VARCHAR(100) DEFAULT 'Hardware',
    priority VARCHAR(50) DEFAULT 'Medium',
    status VARCHAR(50) DEFAULT 'Open',
    requester_name VARCHAR(150) NOT NULL,
    requester_email VARCHAR(255),
    department VARCHAR(150),
    assigned_to VARCHAR(150),
    resolution_notes TEXT,
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

-- ------------------------------------------------------------------------------
-- 21. FACILITY & CLINICAL INVENTORY
-- ------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.inventory_items (
    id SERIAL PRIMARY KEY,
    item_code VARCHAR(50) UNIQUE,
    item_name VARCHAR(200) NOT NULL,
    category VARCHAR(100) DEFAULT 'Medical Consumables',
    department_id INT REFERENCES public.departments(id) ON DELETE SET NULL,
    department_name VARCHAR(150),
    quantity INT NOT NULL DEFAULT 0,
    unit VARCHAR(50) DEFAULT 'pcs',
    reorder_level INT DEFAULT 10,
    status VARCHAR(50) DEFAULT 'In Stock',
    unit_price DECIMAL(10,2) DEFAULT 0.00,
    supplier VARCHAR(200),
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

-- ------------------------------------------------------------------------------
-- 22. JOINING FORM SUBMISSIONS (Staff, Doctors, Interns)
-- ------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.joining_submissions (
    id VARCHAR(100) PRIMARY KEY,
    full_name VARCHAR(255) NOT NULL,
    email VARCHAR(255) NOT NULL,
    contact_number VARCHAR(50) NOT NULL,
    department VARCHAR(150) NOT NULL,
    position_job_title VARCHAR(150) NOT NULL,
    joining_date DATE,
    gender VARCHAR(30),
    dob DATE,
    blood_group VARCHAR(10),
    permanent_address TEXT,
    permanent_city VARCHAR(100),
    permanent_state VARCHAR(100),
    permanent_postal_code VARCHAR(30),
    bank_name VARCHAR(150),
    account_number VARCHAR(100),
    ifsc_code VARCHAR(50),
    pan_number VARCHAR(50),
    emergency_contact_name VARCHAR(150),
    emergency_contact_phone VARCHAR(50),
    emergency_contact_relation VARCHAR(50),
    documents TEXT[] DEFAULT '{}',
    onboarded_at TIMESTAMPTZ,
    onboarded_username VARCHAR(100),
    initial_password VARCHAR(255),
    onboarded_role VARCHAR(100),
    onboarded_branch VARCHAR(200),
    user_id UUID,
    created_at TIMESTAMPTZ DEFAULT NOW()
);

-- ------------------------------------------------------------------------------
-- 23. INTERNAL MESSAGES & NOTIFICATIONS
-- ------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.messages (
    id SERIAL PRIMARY KEY,
    sender_id VARCHAR(100),
    sender_name VARCHAR(150) NOT NULL,
    recipient_id VARCHAR(100),
    recipient_role VARCHAR(100),
    subject VARCHAR(255) NOT NULL,
    body TEXT NOT NULL,
    priority VARCHAR(50) DEFAULT 'Normal',
    is_read BOOLEAN DEFAULT FALSE,
    category VARCHAR(50) DEFAULT 'General',
    created_at TIMESTAMPTZ DEFAULT NOW()
);

-- ------------------------------------------------------------------------------
-- 24. STAFF PROMOTIONS & APPRAISALS
-- ------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.promotions (
    id SERIAL PRIMARY KEY,
    staff_id INT,
    staff_name VARCHAR(150) NOT NULL,
    previous_designation VARCHAR(150),
    new_designation VARCHAR(150) NOT NULL,
    department VARCHAR(150),
    effective_date DATE NOT NULL DEFAULT CURRENT_DATE,
    approved_by VARCHAR(150),
    notes TEXT,
    created_at TIMESTAMPTZ DEFAULT NOW()
);

-- ------------------------------------------------------------------------------
-- 25. PATIENT & ATHLETE TRANSFERS
-- ------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.transfers (
    id SERIAL PRIMARY KEY,
    athlete_id INT,
    athlete_name VARCHAR(150) NOT NULL,
    from_department VARCHAR(150),
    to_department VARCHAR(150),
    from_branch VARCHAR(150),
    to_branch VARCHAR(150),
    transfer_reason TEXT,
    status VARCHAR(50) DEFAULT 'Pending',
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

-- ==============================================================================
-- ROW LEVEL SECURITY (RLS) POLICIES FOR ALL 25 TABLES
-- ==============================================================================
DO $$
DECLARE
    tbl text;
    all_tables text[] := ARRAY[
        'departments', 'branches', 'app_roles', 'profiles', 'staff',
        'user_department_mapping', 'registrations', 'packages', 'patient_packages',
        'session_allocations', 'treatment_prices', 'invoices', 'invoice_lines',
        'physio_cases', 'physio_session_reports', 'snc_session_reports', 'biomech_cases',
        'leave_requests', 'staff_attendance', 'staff_holidays', 'cross_department_meetings',
        'it_tickets', 'inventory_items', 'joining_submissions', 'messages', 'promotions', 'transfers'
    ];
BEGIN
    FOREACH tbl IN ARRAY all_tables LOOP
        BEGIN
            EXECUTE format('ALTER TABLE public.%I ENABLE ROW LEVEL SECURITY;', tbl);
            EXECUTE format('DROP POLICY IF EXISTS "Public access policy for %I" ON public.%I;', tbl, tbl);
            EXECUTE format('CREATE POLICY "Public access policy for %I" ON public.%I FOR ALL TO public USING (true) WITH CHECK (true);', tbl, tbl);
        EXCEPTION WHEN OTHERS THEN
            RAISE NOTICE 'Notice on table %: %', tbl, SQLERRM;
        END;
    END LOOP;
END;
$$;

-- ==============================================================================
-- TRIGGER: Automatically create profile when a new user signs up via Supabase Auth
-- ==============================================================================
CREATE OR REPLACE FUNCTION public.handle_new_user()
RETURNS trigger AS $$
BEGIN
    INSERT INTO public.profiles (id, email, full_name, role, username)
    VALUES (
        new.id,
        new.email,
        COALESCE(new.raw_user_meta_data->>'full_name', split_part(new.email, '@', 1)),
        COALESCE(new.raw_user_meta_data->>'role', 'Specialist'),
        COALESCE(new.raw_user_meta_data->>'username', split_part(new.email, '@', 1))
    )
    ON CONFLICT (id) DO UPDATE SET
        full_name = EXCLUDED.full_name,
        role = EXCLUDED.role,
        username = EXCLUDED.username;
    RETURN new;
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

DROP TRIGGER IF EXISTS on_auth_user_created ON auth.users;
CREATE TRIGGER on_auth_user_created
    AFTER INSERT ON auth.users
    FOR EACH ROW EXECUTE FUNCTION public.handle_new_user();

-- ==============================================================================
-- DEFAULT SEED DATA
-- ==============================================================================
INSERT INTO public.departments (name, code, description, hod_name, roles)
VALUES
    ('Physiotherapy & Rehabilitation', 'PHYSIO', 'Injury assessment, rehabilitation, manual therapy and return-to-play protocols.', 'Dr. Arunkumar Physio', ARRAY['Physiotherapist', 'Rehab Specialist', 'Specialist']),
    ('Biomechanics & Motion Analysis', 'BIOMECH', '3D motion capture, force plate assessment, kinematic and kinetic profiling.', 'Dr. Rajesh Biomechanics', ARRAY['Biomechanist', 'Motion Analyst', 'Specialist']),
    ('Strength & Conditioning', 'SNC', 'Athletic performance, power development, agility and sport-specific physical conditioning.', 'Coach Vikram S&C', ARRAY['S&C Coach', 'Head Strength Coach', 'Coach', 'Specialist']),
    ('Sports Nutrition', 'NUTRITION', 'Dietary assessment, body composition analysis, macro-nutrient and hydration planning.', 'Dr. Sneha Nutrition', ARRAY['Sports Nutritionist', 'Dietitian', 'Specialist']),
    ('Sports Psychology', 'PSYCH', 'Mental conditioning, focus training, anxiety management, and biofeedback.', 'Dr. Priya Psychology', ARRAY['Performance Psychologist', 'Mental Conditioning Specialist']),
    ('Sports Medicine & Consultation', 'MEDICINE', 'Medical screening, physician consultations, and clinical diagnostics.', 'Dr. Ramanathan Medical', ARRAY['Consultant Sports Physician', 'Medical Officer'])
ON CONFLICT (code) DO NOTHING;

INSERT INTO public.branches (branch_code, name, city, state, address, contact_person, phone, email, is_active)
VALUES
    ('BLR-CENTRAL', 'Bengaluru - Main High Performance Centre', 'Bengaluru', 'Karnataka', 'Kanteerava Sports Complex, Kasturba Road, Bengaluru 560001', 'Dr. Rajesh (HOD)', '+91 80 2221 4455', 'blr.central@sixscss.com', true),
    ('CHN-ANNEX', 'Chennai - Sports Science & Rehab Annex', 'Chennai', 'Tamil Nadu', 'Nehru Stadium Sports Science Wing, Park Town, Chennai 600003', 'Dr. Ramanathan', '+91 44 2538 1122', 'chn.annex@sixscss.com', true),
    ('MYS-ACAD', 'Mysuru - Chamundi Athletic Performance Hub', 'Mysuru', 'Karnataka', 'Chamundi Vihar Sports Complex, Nazarbad, Mysuru 570010', 'Coach Vikram', '+91 821 244 5566', 'mys.acad@sixscss.com', true)
ON CONFLICT (branch_code) DO NOTHING;

INSERT INTO public.treatment_prices (treatment_code, treatment_name, amount, is_extra_treatment)
VALUES
    ('CONS_INIT', 'Initial Sports Assessment & Consultation', 1500.00, FALSE),
    ('PHY_SESS', 'Physiotherapy Rehabilitation Session', 1200.00, FALSE),
    ('SNC_SESS', 'Strength & Conditioning Training Session', 1000.00, FALSE),
    ('BIO_RUN', 'Running Gait 3D Biomechanical Analysis', 3500.00, FALSE),
    ('BIO_JUMP', 'Countermovement Jump Force Plate Profile', 2000.00, FALSE),
    ('NUT_PLAN', 'Comprehensive Sports Nutrition Plan', 2500.00, FALSE),
    ('DRY_NEEDLE', 'Dry Needling Therapy (Add-on)', 500.00, TRUE),
    ('CUPPING', 'Myofascial Cupping Therapy (Add-on)', 400.00, TRUE),
    ('TAPING', 'Kinesiology Sports Taping (Add-on)', 300.00, TRUE)
ON CONFLICT (treatment_code) DO NOTHING;

INSERT INTO public.packages (name, display_name, description, total_sessions, validity_days, price)
VALUES
    ('PHYSIO_REHAB_10', '10-Session Physio Rehab Package', 'Comprehensive 10-session personalized physiotherapy and injury rehabilitation program.', 10, 60, 10000.00),
    ('SNC_PERF_12', '12-Session Athletic Conditioning', '12 high-performance strength, speed, and agility training sessions with dedicated S&C coach.', 12, 60, 9500.00),
    ('ELITE_COMBO', 'Elite Athlete Comprehensive Package', 'Integrated care: 6 Physio, 6 S&C, 2 Biomechanical tests, and 2 Nutrition consultations.', 16, 90, 18000.00)
ON CONFLICT (name) DO NOTHING;

INSERT INTO public.staff_holidays (holiday_date, holiday_name, holiday_type)
VALUES
    ('2026-01-26', 'Republic Day', 'National'),
    ('2026-08-15', 'Independence Day', 'National'),
    ('2026-10-02', 'Gandhi Jayanti', 'National'),
    ('2026-11-01', 'Kannada Rajyotsava', 'Centre Mandatory'),
    ('2026-12-25', 'Christmas', 'Festival')
ON CONFLICT (holiday_date) DO NOTHING;
