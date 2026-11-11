/**
 * Supabase Browser Client Helper
 * Sports Science Engine
 * 
 * Automatically initializes the official @supabase/supabase-js client in the browser.
 * Make sure to load the official Supabase JS CDN script before this file:
 * <script src="https://cdn.jsdelivr.net/npm/@supabase/supabase-js@2"></script>
 */

(function () {
    // Attempt to read config from server or meta tags
    fetch('/api/config')
        .then(function (res) { return res.json(); })
        .then(function (cfg) {
            if (cfg.supabaseUrl && cfg.supabaseAnonKey && typeof supabase !== 'undefined') {
                window.supabaseClient = supabase.createClient(cfg.supabaseUrl, cfg.supabaseAnonKey);
                console.log('✓ Supabase Browser Client initialized');
            } else {
                console.info('Supabase client awaiting project configuration.');
            }
        })
        .catch(function () {
            // Server might be static or offline
        });
})();

