-- ==============================================================================
-- Centre for Sports Science (CSS) / SIXS - Full App DB Persistence Migration
-- Idempotent migration: creates missing tables, adds missing columns, seeds
-- defaults when empty, and ensures working RLS policies on all public tables.
-- ==============================================================================

-- 1. OFFICE LOCATIONS (Attendance Registry & My Attendance)
CREATE TABLE IF NOT EXISTS public.office_locations (
    id SERIAL PRIMARY KEY,
    location_name VARCHAR(255) NOT NULL UNIQUE,
    latitude DECIMAL(10, 8),
    longitude DECIMAL(11, 8),
    geofence_radius INT NOT NULL DEFAULT 100,
    sort_order INT NOT NULL DEFAULT 0,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

INSERT INTO public.office_locations (location_name, latitude, longitude, geofence_radius, sort_order, is_active)
VALUES
    ('Bengaluru - Main High Performance Centre', 12.97160000, 77.59460000, 100, 1, TRUE),
    ('Kanteerava Stadium Assessment Bay', 12.96980000, 77.59360000, 150, 2, TRUE),
    ('Padukone-Dravid Centre for Sports Excellence', NULL, NULL, 100, 3, TRUE)
ON CONFLICT (location_name) DO NOTHING;

-- 2. APP SETTINGS KEY-VALUE STORE (Attendance rules, leave policy, deadlines, schemas, payroll)
CREATE TABLE IF NOT EXISTS public.app_settings (
    id SERIAL PRIMARY KEY,
    setting_key VARCHAR(150) NOT NULL UNIQUE,
    setting_value JSONB NOT NULL DEFAULT '{}'::jsonb,
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

-- 3. EXPENDITURES (Billing & Revenue / Admin Billing)
CREATE TABLE IF NOT EXISTS public.expenditures (
    id SERIAL PRIMARY KEY,
    title VARCHAR(255),
    bill_name VARCHAR(255),
    category VARCHAR(255) DEFAULT 'Medical Consumables',
    description TEXT,
    vendor VARCHAR(200) DEFAULT 'Local Vendor',
    amount DECIMAL(12, 2) NOT NULL DEFAULT 0.00,
    total_amount DECIMAL(12, 2) DEFAULT 0.00,
    items JSONB DEFAULT '[]'::jsonb,
    expense_date DATE NOT NULL DEFAULT CURRENT_DATE,
    payment_mode VARCHAR(80) DEFAULT 'Cash',
    authorized_by VARCHAR(150),
    created_at TIMESTAMPTZ DEFAULT NOW()
);

-- 4. GROUP SESSIONS (Front Desk Group Conditioning)
CREATE TABLE IF NOT EXISTS public.group_sessions (
    id SERIAL PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    sport_type VARCHAR(150),
    department_id INT,
    department_name VARCHAR(150),
    lead_staff_id INT,
    lead_staff_name VARCHAR(150),
    scheduled_date DATE,
    scheduled_time VARCHAR(80),
    location VARCHAR(200) DEFAULT 'High Performance Centre',
    capacity INT DEFAULT 15,
    athlete_names TEXT,
    athlete_count INT DEFAULT 0,
    member_ids JSONB DEFAULT '[]'::jsonb,
    status VARCHAR(50) DEFAULT 'scheduled',
    created_at TIMESTAMPTZ DEFAULT NOW()
);

-- 5. FRONTDESK INVENTORY ITEMS (Analytics & Front Desk Inventory alias)
CREATE TABLE IF NOT EXISTS public.frontdesk_inventory_items (
    id SERIAL PRIMARY KEY,
    item_code VARCHAR(50) UNIQUE,
    item_name VARCHAR(200) NOT NULL,
    category VARCHAR(100) DEFAULT 'Medical Consumables',
    department_id INT,
    department_name VARCHAR(150),
    quantity INT NOT NULL DEFAULT 0,
    unit VARCHAR(50) DEFAULT 'pcs',
    reorder_level INT DEFAULT 10,
    status VARCHAR(50) DEFAULT 'In Stock',
    unit_price DECIMAL(10, 2) DEFAULT 0.00,
    supplier VARCHAR(200),
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

-- 6. EXTEND EXISTING TABLES WITH FRONTEND COLUMNS
ALTER TABLE public.registrations
    ADD COLUMN IF NOT EXISTS reg_date DATE DEFAULT CURRENT_DATE,
    ADD COLUMN IF NOT EXISTS branch_id INT,
    ADD COLUMN IF NOT EXISTS preferred_date DATE,
    ADD COLUMN IF NOT EXISTS preferred_time_slot VARCHAR(50),
    ADD COLUMN IF NOT EXISTS vip_flag BOOLEAN DEFAULT FALSE,
    ADD COLUMN IF NOT EXISTS specialist_name VARCHAR(150),
    ADD COLUMN IF NOT EXISTS referred_to_department VARCHAR(150),
    ADD COLUMN IF NOT EXISTS counselling_notes_summary TEXT,
    ADD COLUMN IF NOT EXISTS counselling_notes_history JSONB DEFAULT '[]'::jsonb;

ALTER TABLE public.invoices
    ALTER COLUMN invoice_id DROP NOT NULL,
    ALTER COLUMN billed_to DROP NOT NULL;

ALTER TABLE public.invoices
    ADD COLUMN IF NOT EXISTS invoice_number VARCHAR(50),
    ADD COLUMN IF NOT EXISTS athlete_id INT,
    ADD COLUMN IF NOT EXISTS athlete_name VARCHAR(255),
    ADD COLUMN IF NOT EXISTS paid_amount DECIMAL(10, 2),
    ADD COLUMN IF NOT EXISTS status VARCHAR(50) DEFAULT 'Paid',
    ADD COLUMN IF NOT EXISTS description TEXT,
    ADD COLUMN IF NOT EXISTS category VARCHAR(100),
    ADD COLUMN IF NOT EXISTS payment_date DATE DEFAULT CURRENT_DATE,
    ADD COLUMN IF NOT EXISTS phone VARCHAR(50),
    ADD COLUMN IF NOT EXISTS utr_no VARCHAR(100),
    ADD COLUMN IF NOT EXISTS address TEXT,
    ADD COLUMN IF NOT EXISTS city VARCHAR(100),
    ADD COLUMN IF NOT EXISTS state VARCHAR(100),
    ADD COLUMN IF NOT EXISTS postal_code VARCHAR(20),
    ADD COLUMN IF NOT EXISTS cgst_rate DECIMAL(5, 2) DEFAULT 0,
    ADD COLUMN IF NOT EXISTS sgst_rate DECIMAL(5, 2) DEFAULT 0,
    ADD COLUMN IF NOT EXISTS hsn_sac VARCHAR(50),
    ADD COLUMN IF NOT EXISTS bank_details TEXT,
    ADD COLUMN IF NOT EXISTS remarks TEXT,
    ADD COLUMN IF NOT EXISTS is_invoice_generated BOOLEAN DEFAULT TRUE,
    ADD COLUMN IF NOT EXISTS is_mail_sent BOOLEAN DEFAULT FALSE;

ALTER TABLE public.patient_packages
    ADD COLUMN IF NOT EXISTS athlete_id INT,
    ADD COLUMN IF NOT EXISTS athlete_name VARCHAR(255),
    ADD COLUMN IF NOT EXISTS package_name VARCHAR(255);

ALTER TABLE public.staff_attendance
    ADD COLUMN IF NOT EXISTS user_id VARCHAR(100),
    ADD COLUMN IF NOT EXISTS staff_name VARCHAR(150),
    ADD COLUMN IF NOT EXISTS role VARCHAR(100),
    ADD COLUMN IF NOT EXISTS start_type VARCHAR(50),
    ADD COLUMN IF NOT EXISTS location VARCHAR(255),
    ADD COLUMN IF NOT EXISTS reason TEXT,
    ADD COLUMN IF NOT EXISTS lunch_deadline BIGINT,
    ADD COLUMN IF NOT EXISTS logs JSONB DEFAULT '[]'::jsonb,
    ADD COLUMN IF NOT EXISTS created_at TIMESTAMPTZ DEFAULT NOW(),
    ADD COLUMN IF NOT EXISTS updated_at TIMESTAMPTZ DEFAULT NOW();

ALTER TABLE public.leave_requests
    ADD COLUMN IF NOT EXISTS user_id VARCHAR(100),
    ADD COLUMN IF NOT EXISTS staff_name VARCHAR(150),
    ADD COLUMN IF NOT EXISTS applicant_role VARCHAR(100),
    ADD COLUMN IF NOT EXISTS department VARCHAR(150),
    ADD COLUMN IF NOT EXISTS leave_sub_type VARCHAR(20),
    ADD COLUMN IF NOT EXISTS no_of_days DECIMAL(5, 2) DEFAULT 1,
    ADD COLUMN IF NOT EXISTS handover_name VARCHAR(150),
    ADD COLUMN IF NOT EXISTS substitute_staff VARCHAR(150),
    ADD COLUMN IF NOT EXISTS request_leave_from_name VARCHAR(150),
    ADD COLUMN IF NOT EXISTS reviewed_by_name VARCHAR(150),
    ADD COLUMN IF NOT EXISTS half_day BOOLEAN DEFAULT FALSE,
    ADD COLUMN IF NOT EXISTS half_day_session VARCHAR(20),
    ADD COLUMN IF NOT EXISTS application_mode VARCHAR(30) DEFAULT 'scheduled',
    ADD COLUMN IF NOT EXISTS medical_certificate_name VARCHAR(255),
    ADD COLUMN IF NOT EXISTS branch_name VARCHAR(200);

ALTER TABLE public.messages
    ADD COLUMN IF NOT EXISTS sender_role VARCHAR(100);

-- Relax overly strict FKs pointing to clinical staff(id) so Admin, Front Desk, IT Support,
-- and Auth-backed users can record attendance, leave requests, and allocations without FK errors.
ALTER TABLE public.staff_attendance DROP CONSTRAINT IF EXISTS staff_attendance_staff_id_fkey;
ALTER TABLE public.staff_attendance DROP CONSTRAINT IF EXISTS staff_attendance_staff_id_date_key;
DROP INDEX IF EXISTS public.staff_attendance_staff_id_date_key;
CREATE UNIQUE INDEX IF NOT EXISTS staff_attendance_user_id_date_uidx
    ON public.staff_attendance (user_id, date) WHERE user_id IS NOT NULL;
CREATE UNIQUE INDEX IF NOT EXISTS staff_attendance_staff_id_pos_date_uidx
    ON public.staff_attendance (staff_id, date) WHERE staff_id IS NOT NULL AND staff_id > 0;
ALTER TABLE public.leave_requests DROP CONSTRAINT IF EXISTS leave_requests_staff_id_fkey;
ALTER TABLE public.leave_requests DROP CONSTRAINT IF EXISTS leave_requests_reviewed_by_fkey;
ALTER TABLE public.session_allocations DROP CONSTRAINT IF EXISTS session_allocations_staff_id_fkey;

-- 7. ENSURE WORKING RLS POLICIES ACROSS ALL PUBLIC TABLES
DO $$
DECLARE
    tbl record;
BEGIN
    FOR tbl IN SELECT tablename FROM pg_tables WHERE schemaname = 'public' LOOP
        BEGIN
            EXECUTE format('ALTER TABLE public.%I ENABLE ROW LEVEL SECURITY;', tbl.tablename);
            EXECUTE format('DROP POLICY IF EXISTS "Public access policy for %I" ON public.%I;', tbl.tablename, tbl.tablename);
            EXECUTE format('CREATE POLICY "Public access policy for %I" ON public.%I FOR ALL TO public USING (true) WITH CHECK (true);', tbl.tablename, tbl.tablename);
        EXCEPTION WHEN OTHERS THEN
            RAISE NOTICE 'Notice applying policy on %: %', tbl.tablename, SQLERRM;
        END;
    END LOOP;
END;
$$;

-- Reload PostgREST schema cache
NOTIFY pgrst, 'reload schema';
