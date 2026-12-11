/**
 * Sports Science Engine - Node.js Server
 * Powered by Supabase & Express
 */

import express from 'express';
import cors from 'cors';
import cookieParser from 'cookie-parser';
import session from 'express-session';
import path from 'path';
import fs from 'fs';
import { fileURLToPath } from 'url';
import { spawn } from 'child_process';
import dotenv from 'dotenv';
import bcrypt from 'bcryptjs';

import {
    supabase,
    supabaseAdmin,
    isSupabaseConfigured,
    queryPostgres,
    checkDatabaseConnection
} from './server/supabase.js';
import {
    getUsersFromSupabase,
    createUserInSupabase,
    updateUserInSupabase,
    deleteUserFromSupabase
} from './server/userApi.js';
import {
    getTablesStatus,
    getTableRecords,
    insertTableRecord,
    updateTableRecord,
    deleteTableRecord
} from './server/dbApi.js';
import { lookupIndianPincode } from './server/pincodeApi.js';

dotenv.config();

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);

const app = express();
const PORT = parseInt(process.env.PORT || '3000', 10);
const PHP_PORT = PORT + 10; // e.g. 3010 for internal PHP bridge

// ==============================================================================
// 1. MIDDLEWARE SETUP
// ==============================================================================
app.use(cors({
    origin: true,
    credentials: true
}));
app.use(express.json());
app.use(express.urlencoded({ extended: true }));
app.use(cookieParser());
app.use(session({
    secret: process.env.SESSION_SECRET || 'sse-default-secret-2026',
    resave: false,
    saveUninitialized: false,
    cookie: {
        secure: process.env.NODE_ENV === 'production',
        maxAge: 24 * 60 * 60 * 1000 // 24 hours
    }
}));

// Role-to-Dashboard route mapper
const getRedirectForRole = (role) => {
    switch (role) {
        case 'Super Admin':
            return 'super_admin_dashboard.php';
        case 'Director':
            return 'director_dashboard.php';
        case 'IT Support':
            return 'it_control_panel.php';
        case 'Admin':
        case 'Admin/Frontdesk':
            return 'admin_dashboard.php';
        case 'Accountant':
            return 'accountant_dashboard.php';
        case 'Specialist':
            return 'specialist_dashboard.php';
        case 'Centre Head':
            return 'centre_head_dashboard.php';
        case 'Intern':
        case 'Interns':
            return 'intern_dashboard.php';
        case 'Coach':
            return 'coach_dashboard.php';
        case 'Athlete':
            return 'athlete_dashboard.php';
        case 'Visitor':
            return 'visitor_dashboard.php';
        case 'College/Company':
            return 'internship_coordinator.php';
        default:
            return 'admin_dashboard.php';
    }
};

// ==============================================================================
// 2. AUTHENTICATION & LOGIN HANDLER (SUPABASE)
// ==============================================================================
// Handles both /api/auth/login and legacy /admin_login.php submissions from login.html
const handleLogin = async (req, res) => {
    const role = req.body.role || '';
    const username = (req.body.username || '').trim();
    const password = req.body.password || '';
    const coordinatorCollege = req.body.coordinator_college || '';
    const isAjax = req.xhr || req.headers['x-requested-with'] === 'XMLHttpRequest';

    if (!username || !password) {
        return res.status(400).json({ ok: false, message: 'Username and password are required.' });
    }

    // Check if Supabase has been configured with real credentials
    if (!isSupabaseConfigured()) {
        // Fallback / Initial Setup Mode: Let developer test and inspect UI before adding keys
        if (username === 'admin' && password === 'admin') {
            req.session.is_logged_in = true;
            req.session.role = role || 'Admin';
            req.session.user_id = 1;
            req.session.login_username = username;
            const redirectUrl = getRedirectForRole(role);
            return res.json({ ok: true, redirect: redirectUrl, notice: 'Logged in via setup/dev mode. Update .env for full Supabase DB access.' });
        }
        return res.json({
            ok: false,
            message: 'Supabase credentials in .env are still placeholders. Please update .env with your Supabase URL & keys, or use admin / admin for demo setup testing.'
        });
    }

    try {
        // 1. Query user from Supabase
        const client = supabaseAdmin || supabase;
        const { data: user, error } = await client
            .from('users')
            .select('*')
            .eq('username', username)
            .single();

        if (error || !user) {
            return res.json({ ok: false, message: 'User not found. Please verify username and role.' });
        }

        if (user.suspended) {
            return res.json({ ok: false, message: 'Your account has been suspended. Please contact the administrator.' });
        }

        // 2. Verify password with bcrypt
        const isValid = await bcrypt.compare(password, user.password_hash || '');
        if (!isValid) {
            return res.json({ ok: false, message: 'Invalid password. Please try again.' });
        }

        // 3. Set session
        req.session.is_logged_in = true;
        req.session.role = user.role || role;
        req.session.user_id = user.id;
        req.session.login_username = user.username;
        req.session.full_name = user.full_name || user.username;

        const redirectUrl = getRedirectForRole(user.role || role);
        return res.json({ ok: true, redirect: redirectUrl });
    } catch (err) {
        console.error('Login error:', err);
        return res.status(500).json({ ok: false, message: 'Authentication server error: ' + err.message });
    }
};

app.post('/api/auth/login', handleLogin);
app.post('/admin_login.php', handleLogin);

app.post('/api/auth/logout', (req, res) => {
    req.session.destroy(() => {
        res.json({ ok: true, message: 'Logged out successfully' });
    });
});

app.get('/api/auth/session', (req, res) => {
    if (req.session && req.session.is_logged_in) {
        return res.json({
            isLoggedIn: true,
            user: {
                id: req.session.user_id,
                username: req.session.login_username,
                role: req.session.role,
                fullName: req.session.full_name
            }
        });
    }
    return res.json({ isLoggedIn: false, user: null });
});

// ==============================================================================
// 2.5 USER MANAGEMENT API (SUPABASE BACKED)
// ==============================================================================
app.get('/api/users', async (req, res) => {
    const result = await getUsersFromSupabase();
    res.status(result.success ? 200 : 500).json(result);
});

app.post('/api/users', async (req, res) => {
    const result = await createUserInSupabase(req.body);
    res.status(result.success ? 201 : 400).json(result);
});

app.put('/api/users/:id', async (req, res) => {
    const result = await updateUserInSupabase(req.params.id, req.body);
    res.status(result.success ? 200 : 400).json(result);
});

app.delete('/api/users/:id', async (req, res) => {
    const result = await deleteUserFromSupabase(req.params.id);
    res.status(result.success ? 200 : 400).json(result);
});

// ==============================================================================
// 2.6 UNIVERSAL DATABASE API (SUPABASE BACKED WITH SERVICE ROLE)
// ==============================================================================
app.get('/api/db/status', async (req, res) => {
    const result = await getTablesStatus();
    res.status(result.success ? 200 : 500).json(result);
});

app.get('/api/db/:table', async (req, res) => {
    const table = req.params.table;
    const eq = {};
    for (const [k, v] of Object.entries(req.query || {})) {
        if (k.startsWith('eq_')) eq[k.slice(3)] = v;
    }
    const options = {
        select: req.query.select,
        orderBy: req.query.orderBy,
        ascending: req.query.ascending === 'true',
        limit: req.query.limit ? parseInt(req.query.limit, 10) : 100,
        ...(Object.keys(eq).length > 0 ? { eq } : {})
    };
    const result = await getTableRecords(table, options);
    res.status(result.success ? 200 : 500).json(result);
});

app.post('/api/db/:table', async (req, res) => {
    const table = req.params.table;
    const onConflict = typeof req.query.onConflict === 'string' ? req.query.onConflict : '';
    const result = await insertTableRecord(table, req.body, onConflict);
    res.status(result.success ? 201 : 400).json(result);
});

app.put('/api/db/:table/:id', async (req, res) => {
    const table = req.params.table;
    const id = req.params.id;
    const result = await updateTableRecord(table, id, req.body);
    res.status(result.success ? 200 : 400).json(result);
});

app.delete('/api/db/:table/:id', async (req, res) => {
    const table = req.params.table;
    const id = req.params.id;
    const result = await deleteTableRecord(table, id);
    res.status(result.success ? 200 : 400).json(result);
});

app.get('/api/pincode/:pin', async (req, res) => {
    const result = await lookupIndianPincode(req.params.pin);
    res.status(result.success ? 200 : 404).json(result);
});

// ==============================================================================
// 3. SYSTEM STATUS & CONFIG API
// ==============================================================================
app.get('/api/config', (req, res) => {
    res.json({
        supabaseUrl: process.env.SUPABASE_URL || '',
        supabaseAnonKey: isSupabaseConfigured() ? process.env.SUPABASE_ANON_KEY : '',
        isConfigured: isSupabaseConfigured(),
        environment: process.env.NODE_ENV || 'development'
    });
});

app.get('/api/status', async (req, res) => {
    const dbStatus = await checkDatabaseConnection();
    res.json({
        app: process.env.APP_NAME || 'Sports Science Engine',
        status: 'online',
        uptime: process.uptime(),
        database: dbStatus,
        configured: isSupabaseConfigured()
    });
});

// ==============================================================================
// 4. SUPABASE DATA API ENDPOINTS
// ==============================================================================
// Registrations (Athletes, Interns, Visitors)
app.get('/api/registrations', async (req, res) => {
    if (!isSupabaseConfigured()) {
        return res.status(503).json({ ok: false, message: 'Supabase is not configured yet in .env' });
    }
    try {
        const { category, search, limit = 50 } = req.query;
        let query = supabase.from('registrations').select('*').limit(parseInt(limit, 10));
        if (category) query = query.eq('category', category);
        if (search) query = query.ilike('full_name', `%${search}%`);
        const { data, error } = await query;
        if (error) throw error;
        res.json({ ok: true, data });
    } catch (err) {
        res.status(500).json({ ok: false, error: err.message });
    }
});

// Departments
app.get('/api/departments', async (req, res) => {
    if (!isSupabaseConfigured()) {
        return res.json({
            ok: true,
            data: [
                { id: 1, name: 'Physiotherapy', session_duration: 45, break_duration: 15 },
                { id: 2, name: 'Strength & Conditioning', session_duration: 60, break_duration: 15 },
                { id: 3, name: 'Sports Nutrition', session_duration: 45, break_duration: 15 },
                { id: 4, name: 'Sports Psychology', session_duration: 45, break_duration: 15 },
                { id: 5, name: 'Biomechanics', session_duration: 60, break_duration: 15 }
            ]
        });
    }
    try {
        const { data, error } = await supabase.from('departments').select('*').order('name');
        if (error) throw error;
        res.json({ ok: true, data });
    } catch (err) {
        res.status(500).json({ ok: false, error: err.message });
    }
});

// Staff
app.get('/api/staff', async (req, res) => {
    if (!isSupabaseConfigured()) {
        return res.status(503).json({ ok: false, message: 'Supabase is not configured yet in .env' });
    }
    try {
        const { data, error } = await supabase.from('staff').select('*, departments(name)').order('full_name');
        if (error) throw error;
        res.json({ ok: true, data });
    } catch (err) {
        res.status(500).json({ ok: false, error: err.message });
    }
});

// Appointments
app.get('/api/appointments', async (req, res) => {
    if (!isSupabaseConfigured()) {
        return res.status(503).json({ ok: false, message: 'Supabase is not configured yet in .env' });
    }
    try {
        const { date, status } = req.query;
        let query = supabase.from('appointments').select('*, registrations(full_name, category), departments(name)');
        if (date) query = query.eq('appointment_date', date);
        if (status) query = query.eq('status', status);
        const { data, error } = await query;
        if (error) throw error;
        res.json({ ok: true, data });
    } catch (err) {
        res.status(500).json({ ok: false, error: err.message });
    }
});

// ==============================================================================
// 5. PHP LEGACY BRIDGE (Enables running existing 500+ PHP scripts alongside Node)
// ==============================================================================
let phpProcess = null;

const startPhpBridge = () => {
    return new Promise((resolve) => {
        try {
            phpProcess = spawn('php', ['-S', `127.0.0.1:${PHP_PORT}`], {
                cwd: __dirname,
                stdio: ['ignore', 'pipe', 'pipe']
            });

            phpProcess.on('error', (err) => {
                console.log('ℹ  PHP binary not found or could not start internal bridge. Serving static & Node API mode.');
                resolve(false);
            });

            phpProcess.stdout.on('data', (d) => {
                // Internal PHP dev log
            });

            phpProcess.stderr.on('data', (d) => {
                // Internal PHP dev log
            });

            setTimeout(() => {
                resolve(true);
            }, 500);
        } catch (e) {
            resolve(false);
        }
    });
};

// Route any unintercepted .php request to the internal PHP server if active
app.use(async (req, res, next) => {
    if (req.path.endsWith('.php')) {
        if (phpProcess) {
            try {
                const proxyUrl = `http://127.0.0.1:${PHP_PORT}${req.url}`;
                const fetchOptions = {
                    method: req.method,
                    headers: {
                        ...req.headers,
                        host: `localhost:${PHP_PORT}`
                    }
                };

                if (['POST', 'PUT', 'PATCH'].includes(req.method) && req.body) {
                    if (req.is('application/json')) {
                        fetchOptions.body = JSON.stringify(req.body);
                    } else if (req.is('application/x-www-form-urlencoded')) {
                        fetchOptions.body = new URLSearchParams(req.body).toString();
                    }
                }

                const response = await fetch(proxyUrl, fetchOptions);
                res.status(response.status);
                response.headers.forEach((value, name) => {
                    res.setHeader(name, value);
                });
                const buffer = Buffer.from(await response.arrayBuffer());
                return res.send(buffer);
            } catch (err) {
                // If proxy fails, fall back to checking if static HTML equivalent exists
            }
        }

        // Check if a corresponding HTML file exists in FINAL/ (e.g. admin_dashboard.html)
        const baseName = path.basename(req.path, '.php');
        const staticCandidate = path.join(__dirname, 'FINAL', `${baseName}.html`);
        if (fs.existsSync(staticCandidate)) {
            return res.sendFile(staticCandidate);
        }
    }
    next();
});

// ==============================================================================
// 6. STATIC ASSETS & FRONTEND PAGES
// ==============================================================================
app.use(express.static(__dirname));
app.use('/assets', express.static(path.join(__dirname, 'assets')));
app.use('/FINAL', express.static(path.join(__dirname, 'FINAL')));

app.get('/', (req, res) => {
    res.sendFile(path.join(__dirname, 'index.html'));
});

app.get('/login', (req, res) => {
    res.sendFile(path.join(__dirname, 'login.html'));
});

app.get('/login.html', (req, res) => {
    res.sendFile(path.join(__dirname, 'login.html'));
});

// ==============================================================================
// 7. START SERVER
// ==============================================================================
const server = app.listen(PORT, async () => {
    console.log('================================================================');
    console.log(`🚀 Sports Science Engine running on: http://localhost:${PORT}`);
    console.log('================================================================');
    console.log(`• Frontend Portal:  http://localhost:${PORT}/index.html`);
    console.log(`• Login Page:       http://localhost:${PORT}/login.html`);
    console.log(`• Health & Status:  http://localhost:${PORT}/api/status`);

    if (isSupabaseConfigured()) {
        console.log('✓ Supabase Configuration: ACTIVE');
    } else {
        console.log('⚠️  Supabase Configuration: PENDING (Add credentials to .env)');
        console.log('   Demo login enabled: Username "admin" | Password "admin"');
    }

    const phpStarted = await startPhpBridge();
    if (phpStarted) {
        console.log(`✓ PHP Legacy Engine: ACTIVE (internal bridge on port ${PHP_PORT})`);
    } else {
        console.log('• Running in pure Node.js / Supabase mode.');
    }
    console.log('================================================================\n');
});

process.on('SIGINT', () => {
    if (phpProcess) phpProcess.kill();
    server.close(() => process.exit(0));
});

process.on('SIGTERM', () => {
    if (phpProcess) phpProcess.kill();
    server.close(() => process.exit(0));
});
