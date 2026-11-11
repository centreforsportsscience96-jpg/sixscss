-- ==============================================================================
-- Centre for Sports Science (CSS) / SIXS - Supabase PostgreSQL Schema
-- ==============================================================================
-- Run this entire script in your Supabase SQL Editor (Dashboard -> SQL Editor -> New Query)
-- It creates all required tables, relationships, indexes, RLS policies, and seed data.
-- ==============================================================================

-- Enable UUID extension
CREATE EXTENSION IF NOT EXISTS "uuid-ossp";

-- 1. DEPARTMENTS
CREATE TABLE IF NOT EXISTS public.departments (
    id SERIAL PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE,
    code VARCHAR(30) NOT NULL UNIQUE,
    description TEXT,
    hod_name VARCHAR(100),
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

-- 1B. BRANCHES & REGIONAL FACILITY NODES
CREATE TABLE IF NOT EXISTS public.branches (
    id SERIAL PRIMARY KEY,
    branch_code VARCHAR(30) UNIQUE NOT NULL,
    name VARCHAR(150) NOT NULL,
    city VARCHAR(100) NOT NULL,
    state VARCHAR(100) NOT NULL,
    address TEXT,
    contact_person VARCHAR(150),
    phone VARCHAR(30),
    email VARCHAR(255),
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

-- 2. USER PROFILES (Linked to Supabase Auth & Legacy Users)
CREATE TABLE IF NOT EXISTS public.profiles (
    id UUID PRIMARY KEY REFERENCES auth.users(id) ON DELETE CASCADE,
    email VARCHAR(255) UNIQUE NOT NULL,
    full_name VARCHAR(255) NOT NULL,
    role VARCHAR(50) NOT NULL DEFAULT 'Athlete', 
    -- Roles: 'Super Admin', 'Director', 'Centre Head', 'Admin', 'Specialist', 'Accountant', 'Intern Coordinator', 'Interns', 'Athlete', 'IT Support'
    phone VARCHAR(30),
    avatar_url TEXT,
    is_active BOOLEAN DEFAULT TRUE,
    is_suspended BOOLEAN DEFAULT FALSE,
    ams_permission BOOLEAN DEFAULT FALSE,
    centre_head_permission BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

-- 3. STAFF MEMBERS (Specialists, Admins, Doctors)
CREATE TABLE IF NOT EXISTS public.staff (
    id SERIAL PRIMARY KEY,
    user_id UUID REFERENCES public.profiles(id) ON DELETE SET NULL,
    staff_id VARCHAR(50) UNIQUE,
    full_name VARCHAR(255) NOT NULL,
    email VARCHAR(255),
    phone VARCHAR(30),
    designation VARCHAR(100),
    primary_department_id INT REFERENCES public.departments(id) ON DELETE SET NULL,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

-- 4. MULTI-DEPARTMENT SPECIALIST MAPPING
CREATE TABLE IF NOT EXISTS public.user_department_mapping (
    id SERIAL PRIMARY KEY,
    staff_id INT REFERENCES public.staff(id) ON DELETE CASCADE,
    department_id INT REFERENCES public.departments(id) ON DELETE CASCADE,
    is_primary BOOLEAN DEFAULT FALSE,
    assigned_at TIMESTAMPTZ DEFAULT NOW(),
    UNIQUE (staff_id, department_id)
);

-- 5. REGISTRATIONS (Athletes, Visitors, Interns)
CREATE TABLE IF NOT EXISTS public.registrations (
    id SERIAL PRIMARY KEY,
    athlete_uid VARCHAR(50) UNIQUE,
    full_name VARCHAR(255) NOT NULL,
    dob DATE,
    gender VARCHAR(20),
    phone VARCHAR(30),
    email VARCHAR(255),
    address TEXT,
    city VARCHAR(100),
    state VARCHAR(100),
    postal_code VARCHAR(20),
    blood_group VARCHAR(10),
    category VARCHAR(50) DEFAULT 'Athlete', -- 'Athlete', 'Visitor', 'Intern', 'VIP', 'DYES', 'GETHNA'
    billing_category VARCHAR(50) DEFAULT 'Regular',
    sport_type VARCHAR(100),
    dominant_side VARCHAR(20),
    "current_role" VARCHAR(100),
    visit_purpose TEXT,
    college VARCHAR(255),
    course_type VARCHAR(100),
    degree_year VARCHAR(50),
    coord_name VARCHAR(150),
    coord_phone VARCHAR(30),
    coord_email VARCHAR(255),
    coach_name VARCHAR(150),
    coach_phone VARCHAR(30),
    coach_email VARCHAR(255),
    referred_by VARCHAR(150),
    payment_mode VARCHAR(50),
    utr_no VARCHAR(100),
    allotted_department_id INT REFERENCES public.departments(id) ON DELETE SET NULL,
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

-- 6. PACKAGES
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
    created_at TIMESTAMPTZ DEFAULT NOW()
);

-- 7. PATIENT PACKAGES (Assigned Packages)
CREATE TABLE IF NOT EXISTS public.patient_packages (
    id SERIAL PRIMARY KEY,
    registration_id INT REFERENCES public.registrations(id) ON DELETE CASCADE,
    package_id INT REFERENCES public.packages(id) ON DELETE SET NULL,
    assigned_specialist_id INT REFERENCES public.staff(id) ON DELETE SET NULL,
    total_sessions INT NOT NULL DEFAULT 1,
    sessions_completed INT NOT NULL DEFAULT 0,
    status VARCHAR(30) DEFAULT 'Active', -- 'Active', 'Completed', 'Expired', 'Cancelled'
    start_date DATE DEFAULT CURRENT_DATE,
    expiry_date DATE,
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

-- 8. SESSION ALLOCATIONS & APPOINTMENTS
CREATE TABLE IF NOT EXISTS public.session_allocations (
    id SERIAL PRIMARY KEY,
    registration_id INT REFERENCES public.registrations(id) ON DELETE CASCADE,
    staff_id INT REFERENCES public.staff(id) ON DELETE SET NULL,
    department_id INT REFERENCES public.departments(id) ON DELETE SET NULL,
    scheduled_date DATE NOT NULL,
    scheduled_time TIME NOT NULL,
    session_type VARCHAR(100) DEFAULT 'Consultation',
    appointment_type VARCHAR(50) DEFAULT 'In-Person', -- 'In-Person', 'Online'
    meeting_platform VARCHAR(50) DEFAULT 'Google Meet',
    meeting_link TEXT,
    status VARCHAR(50) DEFAULT 'scheduled', -- 'scheduled', 'in_progress', 'completed', 'cancelled', 'no_show'
    notes TEXT,
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

-- 9. TREATMENT PRICES & BILLING CONTROLS
CREATE TABLE IF NOT EXISTS public.treatment_prices (
    id SERIAL PRIMARY KEY,
    treatment_code VARCHAR(64) NOT NULL UNIQUE,
    treatment_name VARCHAR(150) NOT NULL,
    amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    department_id INT REFERENCES public.departments(id) ON DELETE SET NULL,
    is_extra_treatment BOOLEAN DEFAULT FALSE,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMPTZ DEFAULT NOW()
);

-- 10. INVOICES
CREATE TABLE IF NOT EXISTS public.invoices (
    id SERIAL PRIMARY KEY,
    invoice_id VARCHAR(50) NOT NULL UNIQUE,
    registration_id INT REFERENCES public.registrations(id) ON DELETE CASCADE,
    billed_to VARCHAR(100) NOT NULL,
    total_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    final_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    payment_status VARCHAR(50) DEFAULT 'Pending', -- 'Paid', 'Pending', 'Partially Paid', 'Cancelled'
    payment_mode VARCHAR(50),
    installment_plan BOOLEAN DEFAULT FALSE,
    number_of_installments INT DEFAULT 1,
    notes TEXT,
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

-- 11. INVOICE LINE ITEMS
CREATE TABLE IF NOT EXISTS public.invoice_lines (
    id SERIAL PRIMARY KEY,
    invoice_id INT REFERENCES public.invoices(id) ON DELETE CASCADE,
    description VARCHAR(255) NOT NULL,
    quantity INT NOT NULL DEFAULT 1,
    unit_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    total DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    created_at TIMESTAMPTZ DEFAULT NOW()
);

-- 12. PHYSIOTHERAPY CASES & REPORTS
CREATE TABLE IF NOT EXISTS public.physio_cases (
    id SERIAL PRIMARY KEY,
    athlete_id INT REFERENCES public.registrations(id) ON DELETE CASCADE,
    specialist_id INT REFERENCES public.staff(id) ON DELETE SET NULL,
    assessment_name VARCHAR(255),
    primary_complaint TEXT,
    current_phase VARCHAR(50) DEFAULT 'Initial', -- 'Initial', 'Progress', 'Reassessment', 'Discharged'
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
    vas_score INT CHECK (vas_score >= 0 AND vas_score <= 10),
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

-- 13. STRENGTH & CONDITIONING (S&C) REPORTS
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

-- 14. BIOMECHANICS CASES & DATA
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

-- 15. CENTRE HEAD & HR WORKFLOWS (Leaves, Meetings)
CREATE TABLE IF NOT EXISTS public.leave_requests (
    id SERIAL PRIMARY KEY,
    staff_id INT REFERENCES public.staff(id) ON DELETE CASCADE,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    leave_type VARCHAR(50) DEFAULT 'Casual',
    reason TEXT,
    status VARCHAR(30) DEFAULT 'Pending', -- 'Pending', 'Approved', 'Rejected'
    reviewed_by INT REFERENCES public.staff(id) ON DELETE SET NULL,
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS public.cross_department_meetings (
    id SERIAL PRIMARY KEY,
    created_by INT REFERENCES public.staff(id) ON DELETE SET NULL,
    title VARCHAR(200) NOT NULL,
    meeting_at TIMESTAMPTZ NOT NULL,
    location VARCHAR(200),
    departments TEXT[],
    notes TEXT,
    created_at TIMESTAMPTZ DEFAULT NOW()
);

-- 16. ATTENDANCE & TIMESHEETS
CREATE TABLE IF NOT EXISTS public.staff_attendance (
    id SERIAL PRIMARY KEY,
    staff_id INT REFERENCES public.staff(id) ON DELETE CASCADE,
    date DATE NOT NULL DEFAULT CURRENT_DATE,
    clock_in TIMESTAMPTZ,
    clock_out TIMESTAMPTZ,
    status VARCHAR(30) DEFAULT 'Present', -- 'Present', 'Absent', 'Half-day', 'Late'
    total_hours DECIMAL(4,2),
    notes TEXT,
    UNIQUE (staff_id, date)
);

-- ==============================================================================
-- ROW LEVEL SECURITY (RLS) POLICIES
-- ==============================================================================
ALTER TABLE public.profiles ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.departments ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.staff ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.registrations ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.packages ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.patient_packages ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.session_allocations ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.invoices ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.invoice_lines ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.physio_cases ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.physio_session_reports ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.snc_session_reports ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.biomech_cases ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.leave_requests ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.cross_department_meetings ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.staff_attendance ENABLE ROW LEVEL SECURITY;

-- Allow authenticated users to read and manage application data
CREATE POLICY "Public read for departments" ON public.departments FOR SELECT USING (true);
CREATE POLICY "Public read for packages" ON public.packages FOR SELECT USING (true);
CREATE POLICY "Public read for treatment prices" ON public.treatment_prices FOR SELECT USING (true);

CREATE POLICY "Allow authenticated read all profiles" ON public.profiles FOR SELECT TO authenticated USING (true);
CREATE POLICY "Allow users update own profile" ON public.profiles FOR UPDATE TO authenticated USING (auth.uid() = id);

CREATE POLICY "Allow authenticated read staff" ON public.staff FOR SELECT TO authenticated USING (true);
CREATE POLICY "Allow authenticated manage staff" ON public.staff FOR ALL TO authenticated USING (true);

CREATE POLICY "Allow authenticated manage registrations" ON public.registrations FOR ALL TO authenticated USING (true);
CREATE POLICY "Allow authenticated manage sessions" ON public.session_allocations FOR ALL TO authenticated USING (true);
CREATE POLICY "Allow authenticated manage invoices" ON public.invoices FOR ALL TO authenticated USING (true);
CREATE POLICY "Allow authenticated manage invoice_lines" ON public.invoice_lines FOR ALL TO authenticated USING (true);
CREATE POLICY "Allow authenticated manage patient_packages" ON public.patient_packages FOR ALL TO authenticated USING (true);
CREATE POLICY "Allow authenticated manage physio_cases" ON public.physio_cases FOR ALL TO authenticated USING (true);
CREATE POLICY "Allow authenticated manage physio_session_reports" ON public.physio_session_reports FOR ALL TO authenticated USING (true);
CREATE POLICY "Allow authenticated manage snc_session_reports" ON public.snc_session_reports FOR ALL TO authenticated USING (true);
CREATE POLICY "Allow authenticated manage biomech_cases" ON public.biomech_cases FOR ALL TO authenticated USING (true);
CREATE POLICY "Allow authenticated manage leave_requests" ON public.leave_requests FOR ALL TO authenticated USING (true);
CREATE POLICY "Allow authenticated manage cross_department_meetings" ON public.cross_department_meetings FOR ALL TO authenticated USING (true);
CREATE POLICY "Allow authenticated manage staff_attendance" ON public.staff_attendance FOR ALL TO authenticated USING (true);

-- Anonymous registration & view for public booking/registration forms
CREATE POLICY "Allow anon insert registrations" ON public.registrations FOR INSERT TO anon WITH CHECK (true);
CREATE POLICY "Allow anon select registrations" ON public.registrations FOR SELECT TO anon USING (true);
CREATE POLICY "Allow anon select sessions" ON public.session_allocations FOR SELECT TO anon USING (true);

-- ==============================================================================
-- TRIGGER: Automatically create profile when a new user signs up via Supabase Auth
-- ==============================================================================
CREATE OR REPLACE FUNCTION public.handle_new_user()
RETURNS trigger AS $$
BEGIN
    INSERT INTO public.profiles (id, email, full_name, role)
    VALUES (
        new.id,
        new.email,
        COALESCE(new.raw_user_meta_data->>'full_name', split_part(new.email, '@', 1)),
        COALESCE(new.raw_user_meta_data->>'role', 'Athlete')
    );
    RETURN new;
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

DROP TRIGGER IF EXISTS on_auth_user_created ON auth.users;
CREATE TRIGGER on_auth_user_created
    AFTER INSERT ON auth.users
    FOR EACH ROW EXECUTE FUNCTION public.handle_new_user();

-- ==============================================================================
-- SEED DATA: Default Departments, Packages, Treatment Prices, Staff
-- ==============================================================================
INSERT INTO public.departments (name, code, description, hod_name)
VALUES
    ('Physiotherapy & Rehabilitation', 'PHYSIO', 'Injury assessment, rehabilitation, manual therapy and return-to-play protocols.', 'Dr. Arunkumar Physio'),
    ('Biomechanics & Motion Analysis', 'BIOMECH', '3D motion capture, force plate assessment, kinematic and kinetic profiling.', 'Dr. Rajesh Biomechanics'),
    ('Strength & Conditioning', 'SNC', 'Athletic performance, power development, agility and sport-specific physical conditioning.', 'Coach Vikram S&C'),
    ('Sports Nutrition', 'NUTRITION', 'Dietary assessment, body composition analysis, macro-nutrient and hydration planning.', 'Dr. Sneha Nutrition'),
    ('Sports Psychology', 'PSYCH', 'Mental conditioning, focus training, anxiety management, and biofeedback.', 'Dr. Priya Psychology'),
    ('Sports Medicine & Consultation', 'MEDICINE', 'Medical screening, physician consultations, and clinical diagnostics.', 'Dr. Ramanathan Medical')
ON CONFLICT (code) DO NOTHING;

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
