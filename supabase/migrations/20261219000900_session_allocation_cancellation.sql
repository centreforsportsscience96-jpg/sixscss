-- Legacy cancel_session_allocation.php stores the athlete's / staff member's reason on the cancelled allocation.
-- Additive only: a nullable column, no existing rows are touched.
ALTER TABLE public.session_allocations
    ADD COLUMN IF NOT EXISTS cancellation_reason text;

COMMENT ON COLUMN public.session_allocations.cancellation_reason IS
    'Reason given when the allocation was cancelled (legacy cancel_session_allocation.php).';
