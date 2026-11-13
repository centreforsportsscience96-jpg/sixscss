-- ==============================================================================
-- Centre for Sports Science (CSS) / SIXS
-- Department-Based Specialist Management, Programmes, Reassignments & Audit Migration
-- Additive & Non-Destructive Migration Script
-- ==============================================================================

-- 1. Specialist-to-Department Many-to-Many Mapping
CREATE TABLE IF NOT EXISTS public.specialist_departments (
    id SERIAL PRIMARY KEY,
    staff_id INT NOT NULL REFERENCES public.staff(id) ON DELETE CASCADE,
    department_id INT NOT NULL REFERENCES public.departments(id) ON DELETE CASCADE,
    is_primary BOOLEAN DEFAULT FALSE,
    is_active BOOLEAN DEFAULT TRUE,
    assigned_at TIMESTAMPTZ DEFAULT NOW(),
    deactivated_at TIMESTAMPTZ,
    can_create_reports BOOLEAN DEFAULT TRUE,
    can_view_department_analytics BOOLEAN DEFAULT TRUE,
    is_department_hod BOOLEAN DEFAULT FALSE,
    working_hours_json JSONB,
    UNIQUE (staff_id, department_id)
);

CREATE INDEX IF NOT EXISTS idx_spec_dept_staff ON public.specialist_departments(staff_id);
CREATE INDEX IF NOT EXISTS idx_spec_dept_dept ON public.specialist_departments(department_id);
CREATE INDEX IF NOT EXISTS idx_spec_dept_active ON public.specialist_departments(is_active);

-- Seed specialist_departments from existing user_department_mapping and staff records
INSERT INTO public.specialist_departments (staff_id, department_id, is_primary, is_active, assigned_at)
SELECT s.id, s.primary_department_id, TRUE, TRUE, NOW()
FROM public.staff s
WHERE s.primary_department_id IS NOT NULL
ON CONFLICT (staff_id, department_id) DO NOTHING;

-- 2. Multi-Session Athlete Department Programmes
CREATE TABLE IF NOT EXISTS public.programmes (
    id SERIAL PRIMARY KEY,
    programme_code VARCHAR(60) UNIQUE NOT NULL,
    athlete_id INT NOT NULL REFERENCES public.registrations(id) ON DELETE CASCADE,
    department_id INT NOT NULL REFERENCES public.departments(id) ON DELETE RESTRICT,
    package_id INT REFERENCES public.packages(id) ON DELETE SET NULL,
    total_planned_sessions INT NOT NULL DEFAULT 1,
    completed_sessions INT NOT NULL DEFAULT 0,
    remaining_sessions INT GENERATED ALWAYS AS (GREATEST(0, total_planned_sessions - completed_sessions)) STORED,
    status VARCHAR(30) NOT NULL DEFAULT 'Active', -- Active | On Hold | Completed | Transferred | Discharged
    start_date DATE NOT NULL DEFAULT CURRENT_DATE,
    expected_completion_date DATE,
    primary_complaint TEXT,
    created_by_staff_id INT REFERENCES public.staff(id) ON DELETE SET NULL,
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_programmes_athlete ON public.programmes(athlete_id);
CREATE INDEX IF NOT EXISTS idx_programmes_dept ON public.programmes(department_id);
CREATE INDEX IF NOT EXISTS idx_programmes_status ON public.programmes(status);

-- 3. Extend session_allocations with Programme Linkage & Reassignment Status
ALTER TABLE public.session_allocations
    ADD COLUMN IF NOT EXISTS programme_id INT REFERENCES public.programmes(id) ON DELETE SET NULL,
    ADD COLUMN IF NOT EXISTS session_number INT DEFAULT 1,
    ADD COLUMN IF NOT EXISTS end_time TIME,
    ADD COLUMN IF NOT EXISTS reassigned_from_staff_id INT REFERENCES public.staff(id) ON DELETE SET NULL,
    ADD COLUMN IF NOT EXISTS reassignment_reason TEXT;

CREATE INDEX IF NOT EXISTS idx_sessions_programme ON public.session_allocations(programme_id);
CREATE INDEX IF NOT EXISTS idx_sessions_staff_date ON public.session_allocations(staff_id, scheduled_date);

-- 4. Unified Assessment Reports Container
CREATE TABLE IF NOT EXISTS public.assessment_reports (
    id SERIAL PRIMARY KEY,
    report_code VARCHAR(80) UNIQUE NOT NULL,
    programme_id INT REFERENCES public.programmes(id) ON DELETE SET NULL,
    appointment_id INT REFERENCES public.session_allocations(id) ON DELETE SET NULL,
    athlete_id INT NOT NULL REFERENCES public.registrations(id) ON DELETE CASCADE,
    department_id INT NOT NULL REFERENCES public.departments(id) ON DELETE RESTRICT,
    department_kind VARCHAR(30) NOT NULL, -- physio | snc | biomech | psych | nutrition
    specialist_id INT NOT NULL REFERENCES public.staff(id) ON DELETE RESTRICT,
    actual_author_id INT NOT NULL REFERENCES public.staff(id) ON DELETE RESTRICT,
    assessment_data JSONB NOT NULL DEFAULT '{}'::jsonb,
    report_status VARCHAR(30) NOT NULL DEFAULT 'draft', -- draft | finalized | amended
    version_number INT NOT NULL DEFAULT 1,
    finalized_at TIMESTAMPTZ,
    finalized_by INT REFERENCES public.staff(id) ON DELETE SET NULL,
    amendment_reason TEXT,
    amended_by INT REFERENCES public.staff(id) ON DELETE SET NULL,
    amended_at TIMESTAMPTZ,
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_assessment_reports_athlete ON public.assessment_reports(athlete_id);
CREATE INDEX IF NOT EXISTS idx_assessment_reports_programme ON public.assessment_reports(programme_id);
CREATE INDEX IF NOT EXISTS idx_assessment_reports_specialist ON public.assessment_reports(specialist_id);

-- 5. Replacement Specialist Read-Only Access Grants
CREATE TABLE IF NOT EXISTS public.report_access_grants (
    id SERIAL PRIMARY KEY,
    athlete_id INT NOT NULL REFERENCES public.registrations(id) ON DELETE CASCADE,
    programme_id INT REFERENCES public.programmes(id) ON DELETE CASCADE,
    department_id INT NOT NULL REFERENCES public.departments(id) ON DELETE CASCADE,
    report_id INT REFERENCES public.assessment_reports(id) ON DELETE CASCADE,
    legacy_context_type VARCHAR(60),
    legacy_context_id INT,
    granted_to_specialist_id INT NOT NULL REFERENCES public.staff(id) ON DELETE CASCADE,
    granted_by_user_id UUID REFERENCES public.profiles(id) ON DELETE SET NULL,
    access_level VARCHAR(30) NOT NULL DEFAULT 'read_only', -- strictly read_only
    reason VARCHAR(60) NOT NULL DEFAULT 'replacement_specialist',
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMPTZ DEFAULT NOW(),
    expires_at TIMESTAMPTZ
);

CREATE INDEX IF NOT EXISTS idx_report_grants_specialist ON public.report_access_grants(granted_to_specialist_id);
CREATE INDEX IF NOT EXISTS idx_report_grants_athlete ON public.report_access_grants(athlete_id);

-- 6. Appointment Reassignment History
CREATE TABLE IF NOT EXISTS public.appointment_reassignments (
    id SERIAL PRIMARY KEY,
    appointment_id INT NOT NULL REFERENCES public.session_allocations(id) ON DELETE CASCADE,
    programme_id INT REFERENCES public.programmes(id) ON DELETE SET NULL,
    athlete_id INT NOT NULL REFERENCES public.registrations(id) ON DELETE CASCADE,
    department_id INT NOT NULL REFERENCES public.departments(id) ON DELETE RESTRICT,
    previous_specialist_id INT NOT NULL REFERENCES public.staff(id) ON DELETE RESTRICT,
    replacement_specialist_id INT NOT NULL REFERENCES public.staff(id) ON DELETE RESTRICT,
    reason TEXT NOT NULL,
    reassigned_by_user_id UUID REFERENCES public.profiles(id) ON DELETE SET NULL,
    reassigned_by_name VARCHAR(150),
    created_at TIMESTAMPTZ DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_reassignments_appt ON public.appointment_reassignments(appointment_id);
CREATE INDEX IF NOT EXISTS idx_reassignments_athlete ON public.appointment_reassignments(athlete_id);

-- 7. System Audit Logs
CREATE TABLE IF NOT EXISTS public.audit_logs (
    id SERIAL PRIMARY KEY,
    actor_id UUID REFERENCES public.profiles(id) ON DELETE SET NULL,
    actor_name VARCHAR(150) NOT NULL,
    actor_role VARCHAR(60) NOT NULL,
    action_type VARCHAR(80) NOT NULL,
    affected_record_type VARCHAR(80) NOT NULL,
    affected_record_id VARCHAR(80) NOT NULL,
    previous_value JSONB,
    new_value JSONB,
    reason TEXT,
    ip_address VARCHAR(45),
    created_at TIMESTAMPTZ DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_audit_action ON public.audit_logs(action_type);
CREATE INDEX IF NOT EXISTS idx_audit_record ON public.audit_logs(affected_record_type, affected_record_id);
CREATE INDEX IF NOT EXISTS idx_audit_created ON public.audit_logs(created_at DESC);

-- 8. System Notifications
CREATE TABLE IF NOT EXISTS public.system_notifications (
    id SERIAL PRIMARY KEY,
    recipient_user_id UUID REFERENCES public.profiles(id) ON DELETE CASCADE,
    recipient_staff_id INT REFERENCES public.staff(id) ON DELETE SET NULL,
    title VARCHAR(200) NOT NULL,
    message TEXT NOT NULL,
    notification_type VARCHAR(60) NOT NULL,
    metadata JSONB DEFAULT '{}'::jsonb,
    is_read BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMPTZ DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_notifications_recipient ON public.system_notifications(recipient_user_id, is_read);
CREATE INDEX IF NOT EXISTS idx_notifications_staff ON public.system_notifications(recipient_staff_id, is_read);

-- 9. Reconcile report_edit_requests with report_unlock_requests
CREATE TABLE IF NOT EXISTS public.report_edit_requests (
    id SERIAL PRIMARY KEY,
    context_type VARCHAR(60) NOT NULL,
    context_id INT NOT NULL,
    requester_staff_id INT REFERENCES public.staff(id) ON DELETE SET NULL,
    requester_name VARCHAR(150),
    department VARCHAR(150),
    athlete_name VARCHAR(150),
    athlete_uid VARCHAR(60),
    subject VARCHAR(255) NOT NULL,
    description TEXT,
    status VARCHAR(30) NOT NULL DEFAULT 'Pending', -- Pending | Granted | Rejected
    reviewed_by VARCHAR(150),
    reviewed_at TIMESTAMPTZ,
    created_at TIMESTAMPTZ DEFAULT NOW()
);

