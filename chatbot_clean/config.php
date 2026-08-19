<?php
// =============================================================
//  config.php
//  All application settings live here.
//  Edit this file before deployment. Do not expose it publicly.
// =============================================================

// --- Timezone ---
date_default_timezone_set('Asia/Dubai');

// --- Database credentials ---
define('DB_HOST',    'localhost');
define('DB_NAME',    'helpbot_db');
define('DB_USER',    'root');
define('DB_PASS',    '');           // Set a strong password in production
define('DB_CHARSET', 'utf8mb4');

// --- Bot display settings ---
define('BOT_NAME',     'HelpBot');
define('BOT_COMPANY',  'IT Support');
define('BOT_GREETING', "Hi! I'm HelpBot, your IT support assistant. How can I help you today?");

// --- Fallback message (shown when no FAQ match is found) ---
define('BOT_FALLBACK',
    "I'm sorry, I don't have an answer for that question yet.\n" .
    "Please raise a support ticket and our IT team will get back to you shortly."
);

// --- Admin password (bcrypt hash) ---
// Default password: admin1234
// To change: generate a new hash at https://bcrypt-generator.com
// and paste the result below.
define('ADMIN_PASS_HASH', '$2y$12$oM1ADJKEThN8Hf1pzOptmeYKjq0RRZEVE958ISL5Ye02ile1UTUvq');

// --- Forgot-password recovery key ---
// Set this to a secret phrase only you know.
// Used on the Forgot Password page when you cannot log in.
// Leave as-is to disable the feature.
define('ADMIN_RECOVERY_KEY', 'Chatbot Recovery');

// --- Admin session idle timeout (seconds) ---
define('ADMIN_TIMEOUT', 300);   // 300 = 5 minutes

// --- Error log file ---
// Must be writable by the web server. Stored outside public_html in production.
define('LOG_FILE', __DIR__ . '/logs.txt');

// --- Production mode ---
// true  = hide all errors from users, log them instead
// false = show errors on screen (use only during local development)
define('PRODUCTION', true);

// Apply error display settings
if (PRODUCTION) {
    ini_set('display_errors', '0');
    error_reporting(0);
} else {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
}
