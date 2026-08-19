<?php
// =============================================================
//  process.php

//
//  Flow:
//    1. Receive POST request with user's message (JSON body)
//    2. Validate and sanitize the input
//    3. Search the faqs table using SQL LIKE
//    4. Return matched answer OR fallback message
//    5. Log the query to logs.txt
//
//  Security:
//    - All SQL uses prepared statements (no string concatenation)
//    - Input is trimmed and length-capped before use
//    - Errors are logged, never exposed in responses
//    - Only POST requests are accepted
// =============================================================

require_once __DIR__ . '/db.php';   // db_connect(), log_error(), log_query()

// Always respond with JSON
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');  // prevent MIME sniffing
header('X-Frame-Options: DENY');            // prevent clickjacking

// ── Only accept POST ─────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed.']);
    exit;
}

// ── Session: track this browser visit only ───────────────────
// The session holds only a counter for rate limiting.
// No personal data is stored.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ── Rate limiting: max 80 messages per session ───────────────
$_SESSION['req_count'] = ($_SESSION['req_count'] ?? 0) + 1;
if ($_SESSION['req_count'] > 80) {
    http_response_code(429);
    echo json_encode(['error' => 'Too many messages. Please wait a moment and try again.']);
    exit;
}

// ── Read and decode JSON input ───────────────────────────────
$raw   = file_get_contents('php://input');
$input = json_decode($raw, true);

// Handle malformed JSON
if (!is_array($input)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid request format.']);
    exit;
}

$action = trim($input['action'] ?? 'chat');

// ── Action: init (first open of chat window) ─────────────────
if ($action === 'init') {
    echo json_encode([
        'greeting'  => BOT_GREETING,
        'bot_name'  => BOT_NAME,
    ]);
    exit;
}

// ── Action: chat (main flow) ─────────────────────────────────

// Step 1: Get and validate the message
$rawMessage = $input['message'] ?? '';

// trim() removes leading/trailing whitespace
// mb_substr() caps length to 1000 characters
$message = mb_substr(trim($rawMessage), 0, 1000);

// Reject empty messages
if ($message === '') {
    http_response_code(400);
    echo json_encode(['error' => 'Please type a message before sending.']);
    exit;
}

// Step 2: Search database and return answer
try {
    $answer = find_answer($message);
} catch (Exception $e) {
    log_error('process.php find_answer failed: ' . $e->getMessage());
    // Return fallback — never crash or expose the error
    $answer = ['reply' => BOT_FALLBACK, 'source' => 'error'];
}

// Step 3: Log the query (timestamp + question + result)
log_query($message, $answer['source']);

// Step 4: Send response
echo json_encode([
    'reply'  => $answer['reply'],
    'source' => $answer['source'],
]);
exit;

// =============================================================
//  find_answer()
//  Searches the faqs table for a matching question using LIKE.
//
//  Strategy (simple, fast, no NLP):
//    1. Try exact match on the question column
//    2. Try LIKE match on question OR keywords columns
//    3. If nothing found → return fallback message
//
//  All queries use prepared statements with bound parameters.
//  The % wildcards are added in PHP, not injected into SQL.
// =============================================================

function find_answer(string $message): array {

    $pdo = db_connect();

    // Sanitize for LIKE: escape any % or _ characters in the user input
    // so they are treated as literals, not SQL wildcards
    $safeLike = '%' . strtr($message, ['%' => '\%', '_' => '\_']) . '%';

    // ── Step 1: Exact match on the question column ────────────
    // Most reliable — user typed exactly the stored question
    $stmt = $pdo->prepare(
        'SELECT answer FROM faqs
         WHERE LOWER(question) = LOWER(?)
           AND is_active = 1
         LIMIT 1'
    );
    $stmt->execute([$message]);
    $row = $stmt->fetch();

    if ($row) {
        return ['reply' => $row['answer'], 'source' => 'exact'];
    }

    // ── Step 2: LIKE match on question or keywords ────────────
    // Finds rows where the user's message appears as a substring
    $stmt = $pdo->prepare(
        'SELECT answer FROM faqs
         WHERE (question LIKE ? OR keywords LIKE ?)
           AND is_active = 1
         ORDER BY hit_count DESC
         LIMIT 1'
    );
    $stmt->execute([$safeLike, $safeLike]);
    $row = $stmt->fetch();

    if ($row) {
        return ['reply' => $row['answer'], 'source' => 'like'];
    }

    // ── Step 3: Word-by-word fallback ─────────────────────────
    // Split the user message into individual words and search
    // for any FAQ that contains at least one significant word.
    // This helps when the exact phrase doesn't match but key
    // words like "vpn" or "password" do.
    $words = extract_keywords($message);

    if (!empty($words)) {
        // Build: (question LIKE ? OR keywords LIKE ?) OR (question LIKE ? ...)
        $clauses = [];
        $params  = [];

        foreach ($words as $word) {
            $wordLike  = '%' . strtr($word, ['%' => '\%', '_' => '\_']) . '%';
            $clauses[] = '(question LIKE ? OR keywords LIKE ?)';
            $params[]  = $wordLike;
            $params[]  = $wordLike;
        }

        $sql = 'SELECT answer, hit_count FROM faqs
                WHERE (' . implode(' OR ', $clauses) . ')
                  AND is_active = 1
                ORDER BY hit_count DESC
                LIMIT 1';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();

        if ($row) {
            return ['reply' => $row['answer'], 'source' => 'keyword'];
        }
    }

    // ── No match found ────────────────────────────────────────
    save_unanswered($pdo, $message);
    return ['reply' => BOT_FALLBACK, 'source' => 'no_match'];
}

// =============================================================
//  extract_keywords()
//  Splits a message into meaningful words, ignoring common
//  filler words (stop words) and very short tokens.
//  Returns an array of lowercase words, de-duplicated.
// =============================================================

function extract_keywords(string $message): array {

    $stopWords = [
        'the','and','for','are','but','not','you','all','can','was','one',
        'our','out','get','has','how','its','may','now','use','who','did',
        'put','set','why','let','off','yet','from','this','that','with',
        'have','they','been','will','what','when','your','there','would',
        'could','should','about','which','some','into','just','also','more',
        'very','here','then','than','want','need','help','please',
    ];

    // Lowercase, remove punctuation, split into words
    $clean = mb_strtolower(trim($message));
    $clean = preg_replace('/[^\w\s]/u', ' ', $clean);
    $words = preg_split('/\s+/', $clean, -1, PREG_SPLIT_NO_EMPTY);

    $result = [];
    foreach ($words as $word) {
        if (strlen($word) >= 3 && !in_array($word, $stopWords, true)) {
            $result[] = $word;
        }
    }

    return array_unique($result);
}

// =============================================================
//  save_unanswered()
//  Stores questions the bot couldn't answer so the admin
//  can review them and add proper FAQ entries.
//  If the same question was asked before, increments the count.
// =============================================================

function save_unanswered(PDO $pdo, string $question): void {
    try {
        // Check if this exact question already exists
        $stmt = $pdo->prepare(
            'SELECT id FROM unanswered WHERE question = ? LIMIT 1'
        );
        $stmt->execute([$question]);
        $existing = $stmt->fetchColumn();

        if ($existing) {
            // Already recorded — just increase how often it was asked
            $pdo->prepare(
                'UPDATE unanswered SET frequency = frequency + 1 WHERE id = ?'
            )->execute([$existing]);
        } else {
            // First time this question was asked — save it
            $pdo->prepare(
                'INSERT INTO unanswered (question) VALUES (?)'
            )->execute([$question]);
        }
    } catch (PDOException $e) {
        // Non-fatal — log it and continue
        log_error('save_unanswered failed: ' . $e->getMessage());
    }
}
