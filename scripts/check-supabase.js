import dotenv from 'dotenv';
import { checkDatabaseConnection, isSupabaseConfigured } from '../server/supabase.js';

dotenv.config();

console.log('====================================================');
console.log(' SUPABASE CONNECTION DIAGNOSTIC TOOL');
console.log('====================================================');

const url = process.env.SUPABASE_URL || '(not set)';
const anonKey = process.env.SUPABASE_ANON_KEY ? 'Present (length: ' + process.env.SUPABASE_ANON_KEY.length + ')' : '(not set)';
const dbUrl = process.env.DATABASE_URL ? 'Present' : '(not set)';

console.log('SUPABASE_URL:         ', url);
console.log('SUPABASE_ANON_KEY:    ', anonKey);
console.log('DATABASE_URL:         ', dbUrl);
console.log('----------------------------------------------------');

if (!isSupabaseConfigured()) {
    console.log('⚠️  Notice: Real Supabase credentials are not yet configured in .env.');
    console.log('   The values currently in .env are placeholders.');
    console.log('');
    console.log('To connect to your Supabase project:');
    console.log('1. Go to https://supabase.com/dashboard');
    console.log('2. Create or select your project.');
    console.log('3. Open Settings -> API to copy SUPABASE_URL and SUPABASE_ANON_KEY.');
    console.log('4. Open Settings -> Database to copy the Connection String (DATABASE_URL).');
    console.log('5. Paste them into .env and run this check again: npm run test:supabase');
    console.log('====================================================');
    process.exit(0);
}

console.log('Testing connection to Supabase...');
checkDatabaseConnection().then((status) => {
    console.log('Supabase REST API:    ', status.supabaseApi ? '✓ CONNECTED' : '✗ FAILED');
    console.log('PostgreSQL Direct:    ', status.postgresDirect ? '✓ CONNECTED' : '✗ FAILED');
    console.log('Status Message:       ', status.message);
    console.log('====================================================');
    process.exit(status.supabaseApi || status.postgresDirect ? 0 : 1);
});
