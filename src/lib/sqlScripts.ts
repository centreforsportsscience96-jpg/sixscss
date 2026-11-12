export const MISSING_TABLES_SQL = `-- ==============================================================================
-- SIXS / Centre for Sports Science - Missing Tables Migration Script
-- Run this in Supabase Dashboard -> SQL Editor -> New Query -> Run
-- ==============================================================================

-- 1. BRANCHES & REGIONAL FACILITY NODES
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

-- 2. APPLICATION ROLES & ACCESS MATRIX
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

-- 3. STAFF HOLIDAYS CALENDAR
CREATE TABLE IF NOT EXISTS public.staff_holidays (
    id SERIAL PRIMARY KEY,
    holiday_date DATE NOT NULL UNIQUE,
    holiday_name VARCHAR(150) NOT NULL,
    holiday_type VARCHAR(50) DEFAULT 'National',
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMPTZ DEFAULT NOW()
);

-- 4. IT SERVICE TICKETS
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

-- 5. FACILITY & CLINICAL INVENTORY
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

-- 6. JOINING FORM SUBMISSIONS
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

-- 7. INTERNAL MESSAGES & NOTIFICATIONS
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

-- 8. STAFF PROMOTIONS & APPRAISALS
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

-- 9. ATHLETE & PATIENT TRANSFERS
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
-- RLS POLICIES (Allow public/authenticated read and write)
-- ==============================================================================
DO $$
DECLARE
    tbl text;
    new_tables text[] := ARRAY[
        'branches', 'app_roles', 'staff_holidays', 'it_tickets',
        'inventory_items', 'joining_submissions', 'messages', 'promotions', 'transfers'
    ];
BEGIN
    FOREACH tbl IN ARRAY new_tables LOOP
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
-- INITIAL SEED DATA FOR NEW TABLES
-- ==============================================================================
INSERT INTO public.branches (branch_code, name, city, state, address, contact_person, phone, email, is_active)
VALUES
    ('BLR-CENTRAL', 'Bengaluru - Main High Performance Centre', 'Bengaluru', 'Karnataka', 'Kanteerava Sports Complex, Kasturba Road, Bengaluru 560001', 'Dr. Rajesh (HOD)', '+91 80 2221 4455', 'blr.central@sixscss.com', true),
    ('CHN-ANNEX', 'Chennai - Sports Science & Rehab Annex', 'Chennai', 'Tamil Nadu', 'Nehru Stadium Sports Science Wing, Park Town, Chennai 600003', 'Dr. Ramanathan', '+91 44 2538 1122', 'chn.annex@sixscss.com', true),
    ('MYS-ACAD', 'Mysuru - Chamundi Athletic Performance Hub', 'Mysuru', 'Karnataka', 'Chamundi Vihar Sports Complex, Nazarbad, Mysuru 570010', 'Coach Vikram', '+91 821 244 5566', 'mys.acad@sixscss.com', true)
ON CONFLICT (branch_code) DO NOTHING;

INSERT INTO public.staff_holidays (holiday_date, holiday_name, holiday_type)
VALUES
    ('2026-01-26', 'Republic Day', 'National'),
    ('2026-08-15', 'Independence Day', 'National'),
    ('2026-10-02', 'Gandhi Jayanti', 'National'),
    ('2026-11-01', 'Kannada Rajyotsava', 'Centre Mandatory'),
    ('2026-12-25', 'Christmas', 'Festival')
ON CONFLICT (holiday_date) DO NOTHING;

-- ==============================================================================
-- CREDENTIALS & ONBOARDING COLUMN MIGRATIONS (IDEMPOTENT)
-- ==============================================================================
ALTER TABLE public.profiles ADD COLUMN IF NOT EXISTS username VARCHAR(100);
ALTER TABLE public.profiles ADD COLUMN IF NOT EXISTS branch_id INT;
ALTER TABLE public.profiles ADD COLUMN IF NOT EXISTS branch_name VARCHAR(200);
ALTER TABLE public.profiles ADD COLUMN IF NOT EXISTS initial_password VARCHAR(255);

ALTER TABLE public.joining_submissions ADD COLUMN IF NOT EXISTS initial_password VARCHAR(255);
ALTER TABLE public.joining_submissions ADD COLUMN IF NOT EXISTS onboarded_role VARCHAR(100);
ALTER TABLE public.joining_submissions ADD COLUMN IF NOT EXISTS onboarded_branch VARCHAR(200);
ALTER TABLE public.joining_submissions ADD COLUMN IF NOT EXISTS user_id UUID;

-- ==============================================================================
-- INITIAL SEED SUBMISSIONS FOR JOINING REGISTRY
-- ==============================================================================
INSERT INTO public.joining_submissions (
    id, full_name, email, contact_number, department, position_job_title, 
    joining_date, gender, dob, blood_group, permanent_address, permanent_city, 
    permanent_state, permanent_postal_code, bank_name, account_number, ifsc_code, 
    pan_number, emergency_contact_name, emergency_contact_phone, emergency_contact_relation, 
    documents, onboarded_at, onboarded_username, initial_password, onboarded_role, onboarded_branch
)
VALUES
    (
        'sub-blr-2026-001', 'Dr. Arunkumar Physio', 'doctor_arun@sixscss.com', '+91 98450 12345', 
        'Physiotherapy & Rehabilitation', 'Lead Consultant Physiotherapist', '2026-01-15', 'Male', 
        '1988-06-14', 'B+', '14/B, Koramangala 4th Block', 'Bengaluru', 'Karnataka', '560034', 
        'HDFC Bank', '50100234567891', 'HDFC0000123', 'ABCPA1234F', 'Lakshmi Arunkumar', 
        '+91 98450 12346', 'Spouse', ARRAY['Degree_Certificate.pdf', 'Medical_Council_Reg.pdf', 'Aadhaar_Card.pdf'], 
        '2026-01-15 09:30:00+00', 'dr.arunkumar', 'password123', 'Specialist', 'Bengaluru - Main High Performance Centre'
    ),
    (
        'sub-blr-2026-002', 'Kavitha Raman', 'kavitha.physio@sixscss.com', '+91 97421 98765', 
        'Physiotherapy & Rehabilitation', 'Junior Rehabilitation Specialist', '2026-11-20', 'Female', 
        '1996-09-22', 'O+', '88, Indira Nagar 100ft Road', 'Bengaluru', 'Karnataka', '560038', 
        'State Bank of India', '30987654321', 'SBIN0004567', 'XYZPK5678G', 'Ramanathan K', 
        '+91 97421 98766', 'Father', ARRAY['MPT_Certificate.pdf', 'ID_Proof.pdf'], 
        NULL, NULL, NULL, NULL, NULL
    ),
    (
        'sub-mys-2026-003', 'Arjun Mehta', 'arjun.snc@sixscss.com', '+91 99001 54321', 
        'Strength & Conditioning', 'Assistant Athletic Coach', '2026-12-01', 'Male', 
        '1994-03-11', 'A+', '42, Gokulam 3rd Stage', 'Mysuru', 'Karnataka', '570002', 
        'ICICI Bank', '001201567890', 'ICIC0000012', 'MHTPA9012K', 'Sunita Mehta', 
        '+91 99001 54322', 'Mother', ARRAY['CSCS_Certification.pdf', 'Resume.pdf'], 
        NULL, NULL, NULL, NULL, NULL
    )
ON CONFLICT (id) DO NOTHING;
`;

