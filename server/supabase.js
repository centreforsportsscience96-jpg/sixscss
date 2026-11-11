import { createClient } from '@supabase/supabase-js';
import dotenv from 'dotenv';

dotenv.config();

const supabaseUrl = process.env.SUPABASE_URL || process.env.VITE_SUPABASE_URL || '';
const supabaseAnonKey = process.env.SUPABASE_ANON_KEY || process.env.VITE_SUPABASE_ANON_KEY || '';
const supabaseServiceKey = process.env.SUPABASE_SERVICE_ROLE_KEY || supabaseAnonKey;

// Helper to determine if credentials are the default placeholders or real values
export const isSupabaseConfigured = () => {
    return Boolean(
        supabaseUrl &&
        !supabaseUrl.includes('your-project-id') &&
        !supabaseUrl.includes('your-project-ref') &&
        supabaseAnonKey &&
        !supabaseAnonKey.includes('your-anon-key') &&
        !supabaseAnonKey.includes('your-supabase-anon-key')
    );
};

// 1. Supabase Public/Anon Client (respects Row-Level Security)
export const supabase = isSupabaseConfigured()
    ? createClient(supabaseUrl, supabaseAnonKey, {
        auth: {
            persistSession: false,
            autoRefreshToken: false,
        },
    })
    : null;

// 2. Supabase Admin/Service-Role Client (bypasses RLS for secure server operations)
export const supabaseAdmin = (isSupabaseConfigured() && supabaseServiceKey)
    ? createClient(supabaseUrl, supabaseServiceKey, {
        auth: {
            persistSession: false,
            autoRefreshToken: false,
        },
    })
    : supabase;

// 3. PostgreSQL Connection Pool (Optional direct pg client)
let pgPoolInstance = null;

export const getPgPool = async () => {
    if (pgPoolInstance) return pgPoolInstance;

    try {
        const { default: pg } = await import('pg');
        const connectionString = process.env.DATABASE_URL || process.env.DIRECT_URL;
        const isConfigured = connectionString && !connectionString.includes('your-project-id');

        if (!isConfigured && !process.env.DB_HOST) {
            return null;
        }

        const config = connectionString
            ? {
                connectionString,
                ssl: { rejectUnauthorized: false },
            }
            : {
                host: process.env.DB_HOST,
                port: parseInt(process.env.DB_PORT || '5432', 10),
                user: process.env.DB_USER,
                password: process.env.DB_PASS,
                database: process.env.DB_NAME || 'postgres',
                ssl: process.env.DB_SSL === 'true' ? { rejectUnauthorized: false } : false,
            };

        pgPoolInstance = new pg.Pool(config);
        return pgPoolInstance;
    } catch (e) {
        return null;
    }
};

// 4. Utility function to execute SQL queries via pgPool or fallback to Supabase
export const queryPostgres = async (text, params = []) => {
    const pool = await getPgPool();
    if (pool) {
        return pool.query(text, params);
    }
    if (supabaseAdmin) {
        // Fallback to Supabase RPC if configured
        return supabaseAdmin.rpc('execute_sql', { query: text, parameters: params });
    }
    throw new Error('Supabase / PostgreSQL connection is not yet configured in .env');
};

// 5. Connection Health Check
export const checkDatabaseConnection = async () => {
    const status = {
        supabaseApi: false,
        postgresDirect: false,
        message: '',
    };

    if (!isSupabaseConfigured()) {
        status.message = 'Supabase credentials are placeholder values in .env. Please add real project credentials.';
        return status;
    }

    try {
        if (supabase) {
            const { data, error } = await supabase.from('departments').select('id').limit(1);
            status.supabaseApi = !error && Boolean(data);
        }
    } catch (e) {
        status.supabaseApi = false;
    }

    try {
        const pool = await getPgPool();
        if (pool) {
            const res = await pool.query('SELECT NOW()');
            status.postgresDirect = Boolean(res?.rows?.length);
        }
    } catch (e) {
        status.postgresDirect = false;
    }

    status.message = status.supabaseApi || status.postgresDirect
        ? 'Connected to Supabase successfully'
        : 'Could not connect to Supabase. Please verify .env settings.';

    return status;
};
