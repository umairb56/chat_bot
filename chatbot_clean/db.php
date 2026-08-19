<?php
// =============================================================
//  db.php
//  Returns a PDO database connection.
//
//  Usage in any file:
//    require_once 'db.php';
//    $pdo = db_connect();
//
//  - Uses prepared statements (SQL injection safe)
//  - Errors are logged to logs.txt, never shown to users
//  - Connection is created once per request (simple caching)
// =============================================================

require_once __DIR__ . '/config.php';

function db_connect(): PDO {

    // Cache the connection for the duration of this request
    static $pdo = null;

    if ($pdo !== null) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;dbname=%s;charset=%s',
        DB_HOST, DB_NAME, DB_CHARSET
    );

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,  // throw exceptions on error
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,        // return rows as named arrays
        PDO::ATTR_EMULATE_PREPARES   => false,                    // use real prepared statements
    ];

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    } catch (PDOException $e) {
        // Log the real error, show a safe generic message to the user
        log_error('DB connection failed: ' . $e->getMessage());
        http_response_code(503);
        die('Service temporarily unavailable. Please try again later.');
    }

    return $pdo;
}

// =============================================================
//  log_error()
//  Appends a timestamped message to logs.txt.
//  Used everywhere errors occur so nothing crashes silently.
// =============================================================

function log_error(string $message): void {
    $line = '[' . date('Y-m-d H:i:s') . '] ERROR: ' . $message . PHP_EOL;
    // Suppress the write error itself — we never want logging to crash the app
    @file_put_contents(LOG_FILE, $line, FILE_APPEND | LOCK_EX);
}

// =============================================================
//  log_query()
//  Appends a timestamped user query to logs.txt.
//  Called every time a user sends a message.
// =============================================================

function log_query(string $userMessage, string $result): void {
    $line = '[' . date('Y-m-d H:i:s') . '] QUERY: '
          . trim($userMessage)
          . ' | RESULT: ' . $result . PHP_EOL;
    @file_put_contents(LOG_FILE, $line, FILE_APPEND | LOCK_EX);
}
