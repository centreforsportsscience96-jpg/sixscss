<?php
/**
 * Database Configuration & Environment Loader
 * Supports both modern Supabase (PostgreSQL / REST) and legacy MySQL connections.
 * Loads DB credentials from .env and exposes DB constants, globals, and PDO / MySQLi helpers.
 */

if (!function_exists('load_env_file')) {
    function load_env_file(string $path): array {
        if (!file_exists($path) || !is_readable($path)) {
            return [];
        }
        $vars = [];
        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            if (strpos($line, '=') !== false) {
                list($key, $val) = explode('=', $line, 2);
                $key = trim($key);
                $val = trim($val);
                // Strip surrounding single or double quotes
                $len = strlen($val);
                if ($len >= 2 && (($val[0] === '"' && $val[$len - 1] === '"') || ($val[0] === "'" && $val[$len - 1] === "'"))) {
                    $val = substr($val, 1, -1);
                }
                $vars[$key] = $val;
                if (getenv($key) === false) {
                    putenv("$key=$val");
                }
                if (!isset($_ENV[$key])) {
                    $_ENV[$key] = $val;
                }
                if (!isset($_SERVER[$key])) {
                    $_SERVER[$key] = $val;
                }
            }
        }
        return $vars;
    }
}

// Locate .env in root directory
$env_candidates = [
    dirname(__DIR__) . '/.env',
    __DIR__ . '/../.env',
    ($_SERVER['DOCUMENT_ROOT'] ?? '') . '/.env'
];
foreach ($env_candidates as $cand) {
    if ($cand && file_exists($cand)) {
        load_env_file($cand);
        break;
    }
}

// Read Supabase specific parameters
$supabase_url        = getenv('SUPABASE_URL') ?: ($_ENV['SUPABASE_URL'] ?? '');
$supabase_anon_key   = getenv('SUPABASE_ANON_KEY') ?: ($_ENV['SUPABASE_ANON_KEY'] ?? '');
$supabase_service_key= getenv('SUPABASE_SERVICE_ROLE_KEY') ?: ($_ENV['SUPABASE_SERVICE_ROLE_KEY'] ?? '');
$database_url        = getenv('DATABASE_URL') ?: ($_ENV['DATABASE_URL'] ?? '');

// If DATABASE_URL is provided, parse it (PostgreSQL / Supabase connection)
if (!empty($database_url) && strpos($database_url, 'postgresql://') === 0) {
    $parts = parse_url($database_url);
    $parsed_host = $parts['host'] ?? '';
    $parsed_port = $parts['port'] ?? 5432;
    $parsed_user = $parts['user'] ?? 'postgres';
    $parsed_pass = $parts['pass'] ?? '';
    $parsed_name = ltrim($parts['path'] ?? 'postgres', '/');
}

// Read database parameters with standard defaults
$db_host = $parsed_host ?? (getenv('DB_HOST') ?: ($_ENV['DB_HOST'] ?? 'localhost'));
$db_port = (int)($parsed_port ?? (getenv('DB_PORT') ?: ($_ENV['DB_PORT'] ?? 3306)));
$db_user = $parsed_user ?? (getenv('DB_USER') ?: ($_ENV['DB_USER'] ?? 'ilitmysport_admin'));
$db_pass = $parsed_pass ?? (getenv('DB_PASS') !== false ? getenv('DB_PASS') : ($_ENV['DB_PASS'] ?? 'CSSsixs@123'));
$db_name = $parsed_name ?? (getenv('DB_NAME') ?: ($_ENV['DB_NAME'] ?? 'ilitmysport_sportdb'));

// Define global constants
if (!defined('SUPABASE_URL'))        define('SUPABASE_URL', $supabase_url);
if (!defined('SUPABASE_ANON_KEY'))   define('SUPABASE_ANON_KEY', $supabase_anon_key);
if (!defined('SUPABASE_SERVICE_KEY'))define('SUPABASE_SERVICE_KEY', $supabase_service_key);
if (!defined('DATABASE_URL'))        define('DATABASE_URL', $database_url);

if (!defined('DB_HOST')) define('DB_HOST', $db_host);
if (!defined('DB_PORT')) define('DB_PORT', $db_port);
if (!defined('DB_USER')) define('DB_USER', $db_user);
if (!defined('DB_PASS')) define('DB_PASS', $db_pass);
if (!defined('DB_NAME')) define('DB_NAME', $db_name);

// Set standard global variables for legacy script compatibility
$GLOBALS['servername'] = DB_HOST;
$GLOBALS['db_host']    = DB_HOST;
$GLOBALS['username']   = DB_USER;
$GLOBALS['db_user']    = DB_USER;
$GLOBALS['password']   = DB_PASS;
$GLOBALS['db_pass']    = DB_PASS;
$GLOBALS['dbname']     = DB_NAME;
$GLOBALS['db_name']    = DB_NAME;
$GLOBALS['db_port']    = DB_PORT;

// Also set local scope variables where db.php is required
$servername = DB_HOST;
$username   = DB_USER;
$password   = DB_PASS;
$dbname     = DB_NAME;
$db_port    = DB_PORT;

/**
 * Returns a PostgreSQL PDO instance for Supabase
 */
if (!function_exists('get_supabase_pdo')) {
    function get_supabase_pdo(): ?PDO {
        $db_url = getenv('DATABASE_URL') ?: ($_ENV['DATABASE_URL'] ?? '');
        if (!empty($db_url) && !str_contains($db_url, 'your-project-id')) {
            try {
                $pdo = new PDO($db_url);
                $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
                return $pdo;
            } catch (\PDOException $e) {
                // Connection failed
            }
        }

        // Try direct parameters
        $host = DB_HOST;
        $port = DB_PORT ?: 5432;
        $dbname = DB_NAME ?: 'postgres';
        $user = DB_USER;
        $pass = DB_PASS;

        if ($host && !str_contains($host, 'localhost') && !str_contains($host, 'your-project-id')) {
            try {
                $dsn = "pgsql:host={$host};port={$port};dbname={$dbname};sslmode=require";
                $pdo = new PDO($dsn, $user, $pass);
                $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
                return $pdo;
            } catch (\PDOException $e) {
                return null;
            }
        }
        return null;
    }
}

/**
 * Standard MySQLi connection for legacy scripts
 */
if (!function_exists('get_app_db')) {
    function get_app_db(): ?mysqli {
        try {
            $conn = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
            if ($conn->connect_error) {
                return null;
            }
            $conn->set_charset('utf8mb4');
            return $conn;
        } catch (\mysqli_sql_exception $e) {
            return null;
        }
    }
}

if (!function_exists('get_db_connection')) {
    function get_db_connection(): mysqli {
        $conn = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
        if ($conn->connect_error) {
            // If MySQL is down (e.g. server moved to Supabase), attempt fallback or notify
            die("Database Connection Failed. If migrating to Supabase, please use the Node.js dev server or configure DATABASE_URL in .env: " . $conn->connect_error);
        }
        $conn->set_charset('utf8mb4');
        return $conn;
    }
}
