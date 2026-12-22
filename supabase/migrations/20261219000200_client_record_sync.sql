-- =============================================================================
-- Persistence for clinical / workflow records that the React rebuild kept only in
-- browser localStorage (feature-parity audit C7).
--
-- Each synced table gains:
--   client_key     — the record's id in the app (stable across devices), UNIQUE
--   record_payload — the full record exactly as the app uses it (form fidelity)
-- A trigger fills the table's relational columns from the payload, keeping only
-- foreign keys that point at existing rows and resolving references to other synced
-- records through their client_key (e.g. physio report -> physio case).
-- All tables touched here were empty when this migration was written; nothing is dropped.
-- =============================================================================

BEGIN;

CREATE OR REPLACE FUNCTION public.sync_record_payload_columns()
RETURNS TRIGGER LANGUAGE plpgsql SET search_path = public AS $$
DECLARE
    col        RECORD;
    v          JSONB;
    parent     TEXT;
    ok         BOOLEAN;
    resolved   TEXT;
    has_ck     BOOLEAN;
BEGIN
    IF NEW.record_payload IS NULL OR jsonb_typeof(NEW.record_payload) <> 'object' THEN
        RETURN NEW;
    END IF;

    FOR col IN
        SELECT a.attname AS name, a.attnum AS num
        FROM pg_attribute a
        WHERE a.attrelid = TG_RELID AND a.attnum > 0 AND NOT a.attisdropped
          AND a.attname NOT IN ('id', 'client_key', 'record_payload', 'created_at', 'updated_at')
    LOOP
        v := NEW.record_payload -> col.name;
        CONTINUE WHEN v IS NULL OR v = 'null'::jsonb
                   OR (jsonb_typeof(v) = 'string' AND v #>> '{}' = '');

        parent := NULL;
        SELECT c.confrelid::regclass::text INTO parent
        FROM pg_constraint c
        WHERE c.conrelid = TG_RELID AND c.contype = 'f'
          AND array_length(c.conkey, 1) = 1 AND c.conkey[1] = col.num
        LIMIT 1;

        IF parent IS NOT NULL THEN
            ok := FALSE;
            BEGIN
                EXECUTE format('SELECT EXISTS (SELECT 1 FROM %s WHERE id::text = $1)', parent)
                    INTO ok USING (v #>> '{}');
            EXCEPTION WHEN OTHERS THEN ok := FALSE;
            END;
            IF NOT ok THEN
                SELECT EXISTS (
                    SELECT 1 FROM pg_attribute
                    WHERE attrelid = parent::regclass AND attname = 'client_key' AND NOT attisdropped
                ) INTO has_ck;
                IF has_ck THEN
                    resolved := NULL;
                    EXECUTE format('SELECT id::text FROM %s WHERE client_key = $1 LIMIT 1', parent)
                        INTO resolved USING (v #>> '{}');
                    IF resolved IS NOT NULL THEN
                        v := to_jsonb(resolved);
                        ok := TRUE;
                    END IF;
                END IF;
            END IF;
            CONTINUE WHEN NOT ok;
        END IF;

        BEGIN
            NEW := jsonb_populate_record(NEW, jsonb_build_object(col.name, v));
        EXCEPTION WHEN OTHERS THEN
            NULL; -- incompatible value for this column: it stays in record_payload only
        END;
    END LOOP;
    RETURN NEW;
END;
$$;

DO $$
DECLARE
    tbl TEXT;
    c   RECORD;
BEGIN
    FOREACH tbl IN ARRAY ARRAY[
        'physio_cases', 'physio_session_reports', 'snc_session_reports',
        'biomech_cases', 'biomech_session_data', 'biomech_case_analysis', 'biomech_reports',
        'biomech_followup_flags', 'counselling_notes', 'appointment_requests',
        'session_extensions', 'scheduler_activities', 'appointment_reassignments',
        'system_notifications'
    ] LOOP
        EXECUTE format('ALTER TABLE public.%I ADD COLUMN IF NOT EXISTS client_key TEXT', tbl);
        EXECUTE format('ALTER TABLE public.%I ADD COLUMN IF NOT EXISTS record_payload JSONB', tbl);
        IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = tbl || '_client_key_key') THEN
            EXECUTE format('ALTER TABLE public.%I ADD CONSTRAINT %I UNIQUE (client_key)', tbl, tbl || '_client_key_key');
        END IF;
        -- Records keep full fidelity in record_payload, so relational columns are optional.
        FOR c IN SELECT column_name FROM information_schema.columns
                 WHERE table_schema = 'public' AND table_name = tbl
                   AND is_nullable = 'NO' AND column_name <> 'id' AND column_default IS NULL LOOP
            EXECUTE format('ALTER TABLE public.%I ALTER COLUMN %I DROP NOT NULL', tbl, c.column_name);
        END LOOP;
        EXECUTE format('DROP TRIGGER IF EXISTS trg_sync_record_payload ON public.%I', tbl);
        EXECUTE format('CREATE TRIGGER trg_sync_record_payload BEFORE INSERT OR UPDATE OF record_payload ON public.%I
                        FOR EACH ROW EXECUTE FUNCTION public.sync_record_payload_columns()', tbl);
    END LOOP;
END $$;

COMMIT;
