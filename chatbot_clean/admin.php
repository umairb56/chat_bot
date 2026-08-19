<?php


require_once __DIR__ . '/config.php';  // BOT_NAME, ADMIN_PASS_HASH, LOG_FILE, etc.
require_once __DIR__ . '/db.php';      // db_connect(), log_error()


// with the chat widget session started in process.php
session_name('chatbot_admin');
session_set_cookie_params([
    'lifetime' => 0,           // cookie dies when browser closes
    'path'     => '/',
    'httponly' => true,        // JS cannot read the cookie
    'samesite' => 'Strict',   // blocks cross-site request forgery
]);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// =============================================================
//  IDLE TIMEOUT  — log out after ADMIN_TIMEOUT seconds of no action
// =============================================================
if (!empty($_SESSION['admin_logged_in'])) {
    $idle = time() - ($_SESSION['admin_last_active'] ?? 0);
    if ($idle > ADMIN_TIMEOUT) {
        $_SESSION = [];
        session_destroy();
        header('Location: admin.php?reason=timeout');
        exit;
    }
    $_SESSION['admin_last_active'] = time(); // reset clock on every page load
}

// =============================================================
//  LOGOUT
// =============================================================
if (isset($_GET['logout'])) {
    $_SESSION = [];
    session_destroy();
    header('Location: admin.php');
    exit;
}

// =============================================================
//  FORGOT PASSWORD FLOW  (handled entirely in this file)
//
//  To enable: open config.php and change ADMIN_RECOVERY_KEY
//  to a secret phrase only you know. Keep it somewhere safe.
//
//  Step 1 — admin enters the recovery key from config.php
//  Step 2 — admin sets a new password, hash written to config.php
// =============================================================

if (isset($_GET['forgot']) || !empty($_POST['fp_step'])) {
    handle_forgot_password();
    exit;
}

// =============================================================
//  LOGIN
// =============================================================
$loginError = '';

if (!empty($_POST['pass']) && empty($_SESSION['admin_logged_in'])) {

    $entered = $_POST['pass'];

    // password_verify() compares the entered plain-text password
    // against the bcrypt hash stored in config.php.
    // This is the only correct and secure way to do this.
    if (password_verify($entered, ADMIN_PASS_HASH)) {
        session_regenerate_id(true);           // prevents session fixation
        $_SESSION['admin_logged_in']   = true;
        $_SESSION['admin_last_active'] = time();
        header('Location: admin.php');
        exit;
    } else {
        sleep(1);   // slow down brute-force attempts
        $loginError = 'Incorrect password. Please try again.';
        log_error('Admin login failed from IP: ' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
    }
}

// Not authenticated — show login page
if (empty($_SESSION['admin_logged_in'])) {
    render_login($loginError);
    exit;
}

// =============================================================
//  ADMIN IS AUTHENTICATED — connect to database and proceed
// =============================================================

try {
    $pdo = db_connect();
} catch (Exception $e) {
    die('Database unavailable. Check logs.txt for details.');
}

$tab     = $_GET['tab'] ?? 'qa';
$msg     = '';
$msgType = 'success';


//  HANDLE ALL FORM ACTIONS (POST requests)


if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';

    try {

        // ── Add a new FAQ entry ───────────────────────────────
        if ($action === 'add_faq') {
            $q   = trim($_POST['question'] ?? '');
            $kw  = trim($_POST['keywords'] ?? '');
            $ans = trim($_POST['answer']   ?? '');
            $cat = trim($_POST['category'] ?? 'general');

            if ($q === '' || $ans === '') {
                $msg     = 'Question and Answer are required fields.';
                $msgType = 'error';
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO faqs (question, keywords, answer, category)
                     VALUES (?, ?, ?, ?)'
                );
                $stmt->execute([$q, $kw, $ans, $cat]);
                $msg = 'FAQ entry added successfully.';
            }
        }

        // ── Save edits to an existing FAQ entry ───────────────
        if ($action === 'edit_faq') {
            $id  = (int) ($_POST['id']       ?? 0);
            $q   = trim($_POST['question']   ?? '');
            $kw  = trim($_POST['keywords']   ?? '');
            $ans = trim($_POST['answer']     ?? '');
            $cat = trim($_POST['category']   ?? 'general');

            if ($id < 1 || $q === '' || $ans === '') {
                $msg     = 'Question and Answer are required.';
                $msgType = 'error';
            } else {
                $stmt = $pdo->prepare(
                    'UPDATE faqs
                     SET question = ?, keywords = ?, answer = ?, category = ?
                     WHERE id = ?'
                );
                $stmt->execute([$q, $kw, $ans, $cat, $id]);
                $msg = 'FAQ entry updated.';
            }
        }

        // ── Toggle active/inactive ────────────────────────────
        if ($action === 'toggle_faq' && !empty($_POST['id'])) {
            $stmt = $pdo->prepare(
                'UPDATE faqs SET is_active = NOT is_active WHERE id = ?'
            );
            $stmt->execute([(int) $_POST['id']]);
            $msg = 'Status updated.';
        }

        // ── Permanently delete an FAQ entry ───────────────────
        if ($action === 'delete_faq' && !empty($_POST['id'])) {
            $stmt = $pdo->prepare('DELETE FROM faqs WHERE id = ?');
            $stmt->execute([(int) $_POST['id']]);
            $msg = 'Entry deleted.';
        }

        // ── Convert unanswered question into a FAQ ────────────
        if ($action === 'convert_unanswered') {
            $uqId = (int) ($_POST['unanswered_id'] ?? 0);
            $q    = trim($_POST['question'] ?? '');
            $kw   = trim($_POST['keywords'] ?? '');
            $ans  = trim($_POST['answer']   ?? '');
            $cat  = trim($_POST['category'] ?? 'general');

            if ($q === '' || $ans === '') {
                $msg     = 'Question and Answer are required.';
                $msgType = 'error';
            } else {
                $pdo->prepare(
                    'INSERT INTO faqs (question, keywords, answer, category)
                     VALUES (?, ?, ?, ?)'
                )->execute([$q, $kw, $ans, $cat]);

                $pdo->prepare(
                    'UPDATE unanswered SET status = "converted" WHERE id = ?'
                )->execute([$uqId]);

                $msg = 'Saved to knowledge base and marked as converted.';
            }
        }

        // ── Ignore an unanswered question ─────────────────────
        if ($action === 'ignore_unanswered' && !empty($_POST['id'])) {
            $pdo->prepare(
                'UPDATE unanswered SET status = "ignored" WHERE id = ?'
            )->execute([(int) $_POST['id']]);
            $msg = 'Marked as ignored.';
        }

        // ── Delete an unanswered question record ──────────────
        if ($action === 'delete_unanswered' && !empty($_POST['id'])) {
            $pdo->prepare('DELETE FROM unanswered WHERE id = ?')
                ->execute([(int) $_POST['id']]);
            $msg = 'Record deleted.';
        }

        // ── Change admin password ─────────────────────────────
        if ($action === 'change_password') {
            $currentPass = $_POST['current_pass'] ?? '';
            $newPass     = $_POST['new_pass']     ?? '';
            $confirmPass = $_POST['confirm_pass'] ?? '';
            $tab         = 'settings';  // stay on settings if error

            if (!password_verify($currentPass, ADMIN_PASS_HASH)) {
                $msg     = 'Current password is incorrect.';
                $msgType = 'error';

            } elseif (strlen($newPass) < 8) {
                $msg     = 'New password must be at least 8 characters.';
                $msgType = 'error';

            } elseif ($newPass !== $confirmPass) {
                $msg     = 'Passwords do not match.';
                $msgType = 'error';

            } else {
                $newHash    = password_hash($newPass, PASSWORD_BCRYPT);
                $cfgPath    = __DIR__ . '/config.php';
                $cfgContent = file_get_contents($cfgPath);

                $updated = preg_replace(
                    "/define\('ADMIN_PASS_HASH',\s*'[^']+'\);/",
                    "define('ADMIN_PASS_HASH', '" . $newHash . "');",
                    $cfgContent
                );

                if ($updated && file_put_contents($cfgPath, $updated)) {
                    // Log out — must re-authenticate with new password
                    $_SESSION = [];
                    session_destroy();
                    header('Location: admin.php?reason=password_changed');
                    exit;
                } else {
                    $msg     = 'Could not write to config.php. '
                             . 'Run: chmod 664 config.php on your server.';
                    $msgType = 'error';
                }
            }
        }

    } catch (PDOException $e) {
        log_error('Admin action "' . htmlspecialchars($action) . '" failed: ' . $e->getMessage());
        $msg     = 'A database error occurred. The action was not completed. Check logs.txt.';
        $msgType = 'error';
    }
}

// =============================================================
//  LOAD DATA FOR CURRENT TAB
// =============================================================

// Dashboard stats — using one query with subqueries
$stats = $pdo->query("
    SELECT
        (SELECT COUNT(*)   FROM faqs)                                AS total_qa,
        (SELECT COUNT(*)   FROM faqs      WHERE is_active = 1)       AS active_qa,
        (SELECT COUNT(*)   FROM unanswered WHERE status = 'pending')  AS pending_unanswered,
        (SELECT COUNT(*)   FROM unanswered)                           AS total_unanswered
")->fetch();

// All FAQ entries, most-used first
$faqs = $pdo->query(
    'SELECT * FROM faqs ORDER BY hit_count DESC, id DESC'
)->fetchAll();

// Unanswered questions — filtered by status tab
$allowedStatus = ['pending', 'converted', 'ignored'];
$uqStatus      = in_array($_GET['u_status'] ?? '', $allowedStatus, true)
               ? $_GET['u_status']
               : 'pending';

$uqStmt = $pdo->prepare(
    'SELECT * FROM unanswered
     WHERE status = ?
     ORDER BY frequency DESC, created_at DESC'
);
$uqStmt->execute([$uqStatus]);
$unanswered = $uqStmt->fetchAll();

// FAQ row being edited (if edit= is in the URL)
$editRow = null;
if ($tab === 'qa' && !empty($_GET['edit'])) {
    $editStmt = $pdo->prepare('SELECT * FROM faqs WHERE id = ?');
    $editStmt->execute([(int) $_GET['edit']]);
    $editRow = $editStmt->fetch() ?: null;
}

// =============================================================
//  HELPER: category dropdown options
// =============================================================
function category_options(string $selected = ''): void {
    $cats = ['general','tickets','account','network','hardware','email','software'];
    foreach ($cats as $c) {
        $sel = ($selected === $c) ? ' selected' : '';
        echo '<option value="' . $c . '"' . $sel . '>' . ucfirst($c) . '</option>';
    }
}

// =============================================================
//  RENDER: Login page
// =============================================================
function render_login(string $error = ''): void {
    $reason = htmlspecialchars($_GET['reason'] ?? '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Admin Login</title>
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
body{font-family:system-ui,sans-serif;background:#f1f5f9;
     display:flex;align-items:center;justify-content:center;min-height:100vh;padding:20px}
.card{background:#fff;border-radius:12px;padding:40px 36px;
      width:100%;max-width:360px;box-shadow:0 4px 24px rgba(0,0,0,.10)}
.logo{text-align:center;margin-bottom:24px}
.logo .icon{font-size:42px;display:block;margin-bottom:8px}
.logo h1{font-size:19px;font-weight:700;color:#1e293b}
.logo p{font-size:12px;color:#64748b;margin-top:3px}
label{display:block;font-size:12px;font-weight:600;color:#475569;margin-bottom:5px}
input[type=password]{width:100%;padding:10px 13px;border:1px solid #cbd5e1;
    border-radius:7px;font-size:14px;outline:none;font-family:inherit;
    transition:border-color .2s}
input:focus{border-color:#2563eb;box-shadow:0 0 0 3px rgba(37,99,235,.1)}
.btn{width:100%;margin-top:16px;padding:11px;background:#2563eb;color:#fff;
    border:none;border-radius:7px;font-size:14px;font-weight:600;
    cursor:pointer;transition:background .15s}
.btn:hover{background:#1d4ed8}
.err{background:#fef2f2;border:1px solid #fecaca;border-radius:7px;
    padding:10px 13px;font-size:13px;color:#dc2626;margin-bottom:14px}
.ok{background:#f0fdf4;border:1px solid #bbf7d0;border-radius:7px;
    padding:10px 13px;font-size:13px;color:#15803d;margin-bottom:14px}
.links{text-align:center;margin-top:14px}
.links a{font-size:13px;color:#64748b;text-decoration:none}
.links a:hover{color:#2563eb}
.hint{margin-top:14px;text-align:center;font-size:11px;color:#94a3b8;line-height:1.6}
</style>
</head>
<body>
<div class="card">
    <div class="logo">
        <span class="icon">🛡️</span>
        <h1>Chatbot Admin</h1>
        <p>Knowledge Base Management</p>
    </div>

    <?php if ($error): ?>
    <div class="err">⚠️ <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <?php if ($reason === 'timeout'): ?>
    <div class="err">⏱️ You were logged out .</div>
    <?php elseif ($reason === 'password_changed'): ?>
    <div class="ok">✅ Password changed. Please log in with your new password.</div>
    <?php elseif ($reason === 'password_reset'): ?>
    <div class="ok">✅ Password reset successfully. Please log in.</div>
    <?php endif; ?>

    <form method="POST" action="">
        <label for="pass">Admin Password</label>
        <input type="password" id="pass" name="pass"
               placeholder="Enter password"
               autocomplete="current-password" autofocus required>
        <button type="submit" class="btn">Sign In</button>
    </form>

    <div class="links">
        <a href="admin.php?forgot=1">🔑 Forgot your password?</a>
    </div>
</div>
</body>
</html>
<?php }

// =============================================================
//  RENDER: Forgot password page  (Steps 1 & 2)
// =============================================================
function handle_forgot_password(): void {

    // Init session for rate limiting
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    $step  = 1;
    $error = '';

    // ── POST: Step 1 — verify recovery key ───────────────────
    if (!empty($_POST['fp_step']) && $_POST['fp_step'] === '1') {

        $_SESSION['fp_attempts'] = ($_SESSION['fp_attempts'] ?? 0) + 1;

        $keyOk = defined('ADMIN_RECOVERY_KEY')
              && ADMIN_RECOVERY_KEY !== ''
              && ADMIN_RECOVERY_KEY !== 'change-this-to-your-own-secret-phrase';

        $entered = trim($_POST['recovery_key'] ?? '');

        if ($_SESSION['fp_attempts'] > 5) {
            $error = 'Too many failed attempts. Restart your browser and try again.';
        } elseif (!$keyOk) {
            $error = 'No recovery key is configured in config.php.';
        } elseif (!hash_equals(ADMIN_RECOVERY_KEY, $entered)) {
            sleep(1);
            $left  = max(0, 5 - (int) $_SESSION['fp_attempts']);
            $error = "Incorrect recovery key. {$left} attempt(s) remaining.";
        } else {
            $_SESSION['fp_verified']  = true;
            $_SESSION['fp_attempts']  = 0;
            $step = 2;
        }
    }

    // ── POST: Step 2 — save new password ─────────────────────
    if (!empty($_POST['fp_step']) && $_POST['fp_step'] === '2') {

        if (empty($_SESSION['fp_verified'])) {
            header('Location: admin.php?forgot=1');
            exit;
        }

        $newPass  = $_POST['fp_new']     ?? '';
        $confirm  = $_POST['fp_confirm'] ?? '';

        if (strlen($newPass) < 8) {
            $error = 'Password must be at least 8 characters.';
            $step  = 2;
        } elseif ($newPass !== $confirm) {
            $error = 'Passwords do not match.';
            $step  = 2;
        } else {
            $newHash = password_hash($newPass, PASSWORD_BCRYPT);
            $cfgPath = __DIR__ . '/config.php';
            $content = file_get_contents($cfgPath);
            $updated = preg_replace(
                "/define\('ADMIN_PASS_HASH',\s*'[^']+'\);/",
                "define('ADMIN_PASS_HASH', '" . $newHash . "');",
                $content
            );

            if ($updated && file_put_contents($cfgPath, $updated)) {
                unset($_SESSION['fp_verified'], $_SESSION['fp_attempts']);
                header('Location: admin.php?reason=password_reset');
                exit;
            } else {
                $error = 'Could not write to config.php. Run: chmod 664 config.php';
                $step  = 2;
            }
        }
    }

    // If already verified this session, skip to step 2
    if (!empty($_SESSION['fp_verified']) && $step === 1 && empty($_POST['fp_step'])) {
        $step = 2;
    }

    $keyConfigured = defined('ADMIN_RECOVERY_KEY')
                  && ADMIN_RECOVERY_KEY !== ''
                  && ADMIN_RECOVERY_KEY !== 'change-this-to-your-own-secret-phrase';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Forgot Password — Admin</title>
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
body{font-family:system-ui,sans-serif;background:#f1f5f9;
     display:flex;align-items:center;justify-content:center;min-height:100vh;padding:20px}
.card{background:#fff;border-radius:12px;padding:40px 36px;
      width:100%;max-width:400px;box-shadow:0 4px 24px rgba(0,0,0,.10)}
.logo{text-align:center;margin-bottom:20px}
.logo .icon{font-size:40px;display:block;margin-bottom:8px}
.logo h1{font-size:19px;font-weight:700;color:#1e293b}
.logo p{font-size:12px;color:#64748b;margin-top:3px}
.steps{display:flex;margin-bottom:20px;border:1px solid #e2e8f0;border-radius:8px;overflow:hidden}
.step{flex:1;text-align:center;padding:8px 4px;font-size:12px;font-weight:600;
    background:#f8fafc;color:#94a3b8;border-right:1px solid #e2e8f0}
.step:last-child{border-right:none}
.step.done{background:#dcfce7;color:#16a34a}
.step.active{background:#eff6ff;color:#2563eb}
label{display:block;font-size:12px;font-weight:600;color:#475569;margin:12px 0 5px}
input{width:100%;padding:10px 13px;border:1px solid #cbd5e1;border-radius:7px;
    font-size:14px;outline:none;font-family:inherit;transition:border-color .2s}
input:focus{border-color:#2563eb;box-shadow:0 0 0 3px rgba(37,99,235,.1)}
.btn{width:100%;margin-top:16px;padding:11px;background:#2563eb;color:#fff;
    border:none;border-radius:7px;font-size:14px;font-weight:600;
    cursor:pointer;transition:background .15s}
.btn:hover{background:#1d4ed8}
.btn:disabled{opacity:.5;cursor:default}
.btn-green{background:#16a34a}.btn-green:hover{background:#15803d}
.err{background:#fef2f2;border:1px solid #fecaca;border-radius:7px;
    padding:10px 13px;font-size:13px;color:#dc2626;margin-bottom:14px}
.ok{background:#f0fdf4;border:1px solid #bbf7d0;border-radius:7px;
    padding:10px 13px;font-size:13px;color:#15803d;margin-bottom:14px}
.info{background:#eff6ff;border:1px solid #bfdbfe;border-radius:7px;
    padding:12px 14px;font-size:12px;color:#1e40af;line-height:1.7;margin-top:14px}
.info strong{display:block;margin-bottom:4px;font-size:13px}
code{background:#e2e8f0;padding:2px 5px;border-radius:4px;font-size:11px}
.match{font-size:12px;margin-top:8px;min-height:16px}
.back{display:block;text-align:center;margin-top:16px;font-size:13px;
    color:#64748b;text-decoration:none}
.back:hover{color:#2563eb}
</style>
</head>
<body>
<div class="card">
    <div class="logo">
        <span class="icon">🔑</span>
        <h1>Forgot Password</h1>
        <p>Admin Recovery</p>
    </div>

    <div class="steps">
        <div class="step <?= $step > 1 ? 'done' : 'active' ?>"><?= $step > 1 ? '✓ ' : '' ?>1. Verify</div>
        <div class="step <?= $step >= 2 ? 'active' : '' ?>">2. New Password</div>
    </div>

    <?php if ($error): ?><div class="err">⚠️ <?= htmlspecialchars($error) ?></div><?php endif; ?>

    <?php if ($step === 1): ?>

    <p style="font-size:13px;color:#475569;margin-bottom:4px;line-height:1.6">
        Enter the <strong>Recovery Key</strong> you set in <code>config.php</code>.
    </p>

    <form method="POST" action="">
        <input type="hidden" name="fp_step" value="1">
        <label>Recovery Key</label>
        <input type="text" name="recovery_key" placeholder="Your secret recovery phrase"
               autocomplete="off" autofocus required>
        <button type="submit" class="btn">Verify →</button>
    </form>

    <?php if (!$keyConfigured): ?>
    <div class="info">
        <strong>⚙️ Recovery Key Not Set</strong>
        Open <code>config.php</code> and add or update:<br><br>
        <code>define('ADMIN_RECOVERY_KEY', 'your-phrase-here');</code><br><br>
        Save the file and write the phrase down somewhere safe.
    </div>
    <?php endif; ?>

    <?php else: ?>

    <div class="ok">✅ Identity verified. Choose a new password.</div>

    <form method="POST" action="" id="fpForm">
        <input type="hidden" name="fp_step" value="2">
        <label>New Password <span style="color:#94a3b8;font-weight:400">(min 8 chars)</span></label>
        <input type="password" id="fp_new" name="fp_new"
               placeholder="New password" minlength="8"
               autocomplete="new-password" autofocus required>
        <label>Confirm Password</label>
        <input type="password" id="fp_confirm" name="fp_confirm"
               placeholder="Repeat new password" minlength="8"
               autocomplete="new-password" required>
        <div class="match" id="matchMsg"></div>
        <button type="submit" class="btn btn-green" id="fpBtn">🔒 Reset Password</button>
    </form>

    <script>
    (function(){
        var n=document.getElementById('fp_new'),
            c=document.getElementById('fp_confirm'),
            m=document.getElementById('matchMsg'),
            b=document.getElementById('fpBtn');
        function chk(){
            if(!c.value){m.textContent='';return;}
            if(n.value===c.value){m.textContent='✅ Passwords match';m.style.color='#16a34a';b.disabled=false;}
            else{m.textContent='❌ Passwords do not match';m.style.color='#dc2626';b.disabled=true;}
        }
        n.addEventListener('input',chk); c.addEventListener('input',chk);
    })();
    </script>

    <?php endif; ?>

    <a href="admin.php" class="back">← Back to Login</a>
</div>
</body>
</html>
<?php }

// =============================================================
//  ADMIN PANEL HTML OUTPUT
// =============================================================
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Chatbot Admin Panel</title>
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
    --blue:#2563eb; --blue-soft:#eff6ff;
    --g50:#f8fafc; --g100:#f1f5f9; --g200:#e2e8f0;
    --g400:#94a3b8; --g600:#475569; --g800:#1e293b;
    --green:#16a34a; --red:#dc2626; --orange:#ea580c;
}
body{font-family:system-ui,sans-serif;background:var(--g100);color:var(--g800);font-size:14px}
a{color:var(--blue);text-decoration:none}
a:hover{text-decoration:underline}

/* ── Layout ── */
.layout{display:flex;min-height:100vh}

/* ── Sidebar ── */
.sidebar{width:220px;background:#0f172a;color:#cbd5e1;
    display:flex;flex-direction:column;flex-shrink:0}
.sb-brand{padding:18px 20px;font-size:14px;font-weight:700;
    color:#fff;border-bottom:1px solid #1e293b}
.sb-brand small{display:block;font-size:11px;font-weight:400;color:#64748b;margin-top:2px}
.sb-nav{padding:8px 0;flex:1}
.sb-nav a{display:flex;align-items:center;gap:10px;
    padding:10px 20px;color:#94a3b8;font-size:13px;font-weight:500;
    transition:background .15s,color .15s}
.sb-nav a:hover,.sb-nav a.on{background:#1e293b;color:#fff;text-decoration:none}
.nav-badge{margin-left:auto;background:var(--red);color:#fff;
    font-size:10px;font-weight:700;padding:2px 6px;border-radius:10px}

/* ── Main ── */
.main{flex:1;display:flex;flex-direction:column;min-width:0}
.topbar{background:#fff;border-bottom:1px solid var(--g200);
    padding:13px 24px;display:flex;align-items:center;
    justify-content:space-between;position:sticky;top:0;z-index:20}
.topbar h1{font-size:16px;font-weight:700}
.tb-right{display:flex;align-items:center;gap:12px}

/* Idle timer in topbar */
.idle{font-size:12px;color:var(--g400);
    display:flex;align-items:center;gap:4px;
    background:var(--g100);padding:5px 10px;
    border-radius:20px;border:1px solid var(--g200);
    font-variant-numeric:tabular-nums;
    transition:color .3s,background .3s,border-color .3s}
.idle.warn{color:#b45309;background:#fffbeb;border-color:#fde68a}
.idle.danger{color:var(--red);background:#fee2e2;border-color:#fecaca;
    animation:pulse 1s ease-in-out infinite}
@keyframes pulse{0%,100%{opacity:1}50%{opacity:.55}}

/* Logout button */
.btn-logout{display:inline-flex;align-items:center;gap:5px;
    padding:6px 13px;border-radius:7px;
    background:#fee2e2;color:var(--red);
    border:1px solid #fecaca;font-size:13px;font-weight:600;
    text-decoration:none;transition:background .15s,border-color .15s;white-space:nowrap}
.btn-logout:hover{background:#fecaca;border-color:#fca5a5;text-decoration:none}

.content{padding:22px 24px}

/* ── Stat cards ── */
.stats-row{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));
    gap:14px;margin-bottom:24px}
.scard{background:#fff;border:1px solid var(--g200);border-radius:10px;padding:16px}
.scard .n{font-size:28px;font-weight:700;color:var(--blue)}
.scard .l{font-size:12px;color:var(--g600);margin-top:4px}
.scard.warn .n{color:var(--orange)}

/* ── Cards ── */
.card{background:#fff;border:1px solid var(--g200);border-radius:10px;
    margin-bottom:18px;overflow:hidden}
.card-head{display:flex;align-items:center;justify-content:space-between;
    padding:13px 18px;border-bottom:1px solid var(--g200);
    font-weight:600;font-size:14px;gap:10px}

/* ── Table ── */
table{width:100%;border-collapse:collapse}
th,td{padding:9px 13px;text-align:left;border-bottom:1px solid var(--g200);vertical-align:top}
th{font-weight:600;background:var(--g50);font-size:11px;
    text-transform:uppercase;letter-spacing:.5px;color:var(--g600)}
tr:last-child td{border-bottom:none}
tr:hover td{background:#fafafa}
.trunc{max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}

/* ── Badges ── */
.badge{display:inline-block;padding:2px 8px;border-radius:12px;
    font-size:11px;font-weight:600;white-space:nowrap}
.bg{background:#dcfce7;color:var(--green)}
.br{background:#fee2e2;color:var(--red)}
.bb{background:var(--blue-soft);color:var(--blue)}
.bo{background:#fff7ed;color:var(--orange)}
.bk{background:var(--g200);color:var(--g600)}

/* ── Forms ── */
.fcard{background:#fff;border:1px solid var(--g200);border-radius:10px;
    padding:20px;margin-bottom:18px}
.fcard h3{font-size:15px;font-weight:700;margin-bottom:16px}
.frow{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:12px}
.frow.full{grid-template-columns:1fr}
.fg{display:flex;flex-direction:column}
.fg label{font-size:12px;font-weight:600;color:var(--g600);margin-bottom:4px}
input[type=text],input[type=password],select,textarea{
    width:100%;padding:8px 11px;
    border:1px solid var(--g200);border-radius:7px;
    font-size:13px;font-family:inherit;outline:none;
    transition:border-color .2s}
input:focus,textarea:focus,select:focus{
    border-color:var(--blue);box-shadow:0 0 0 3px rgba(37,99,235,.08)}
textarea{resize:vertical;min-height:88px}

/* ── Buttons ── */
.btn{display:inline-flex;align-items:center;gap:5px;
    padding:7px 14px;border-radius:7px;font-size:13px;
    font-weight:500;border:none;cursor:pointer;
    transition:opacity .15s;font-family:inherit}
.btn:hover{opacity:.85}
.btn-p{background:var(--blue);color:#fff}
.btn-s{background:var(--green);color:#fff}
.btn-d{background:var(--red);color:#fff}
.btn-g{background:var(--g200);color:var(--g800)}
.btn-sm{padding:4px 9px;font-size:12px}

/* ── Alerts ── */
.alert{padding:10px 14px;border-radius:8px;margin-bottom:16px;font-size:13px}
.a-ok{background:#dcfce7;color:var(--green);border:1px solid #bbf7d0}
.a-err{background:#fee2e2;color:var(--red);border:1px solid #fecaca}

/* ── Convert panel (inline expand) ── */
.cvt-panel{display:none;margin-top:10px;background:var(--g50);
    border:1px solid var(--g200);border-radius:8px;padding:14px}
.cvt-panel.open{display:block}
</style>
</head>
<body>
<div class="layout">

<!-- ── Sidebar ──────────────────────────────────────── -->
<aside class="sidebar">
    <div class="sb-brand">
        🤖 Chatbot Admin
        <small>FAQ Management Panel</small>
    </div>
    <nav class="sb-nav">
        <a href="admin.php?tab=qa"
           class="<?= $tab==='qa' ? 'on' : '' ?>">📋 &nbsp;Knowledge Base</a>

        <a href="admin.php?tab=unanswered"
           class="<?= $tab==='unanswered' ? 'on' : '' ?>">
            ❓ &nbsp;Unanswered
            <?php if ((int)$stats['pending_unanswered'] > 0): ?>
                <span class="nav-badge"><?= (int)$stats['pending_unanswered'] ?></span>
            <?php endif; ?>
        </a>

        <a href="admin.php?tab=stats"
           class="<?= $tab==='stats' ? 'on' : '' ?>">📊 &nbsp;Statistics</a>

        <a href="admin.php?tab=settings"
           class="<?= $tab==='settings' ? 'on' : '' ?>">⚙️ &nbsp;Settings</a>
    </nav>
</aside>

<!-- ── Main area ─────────────────────────────────────── -->
<div class="main">

<!-- Topbar with idle timer + logout button -->
<div class="topbar">
    <h1><?= ['qa'=>'Knowledge Base','unanswered'=>'Unanswered Questions',
             'stats'=>'Statistics','settings'=>'Settings'][$tab] ?? 'Admin' ?></h1>
    <div class="tb-right">
        </span>
        <a href="admin.php?logout=1" class="btn-logout"
           onclick="return confirm('Log out now?')">⬅ Log Out</a>
    </div>
</div>

<div class="content">

<?php if ($msg): ?>
<div class="alert <?= $msgType === 'error' ? 'a-err' : 'a-ok' ?>">
    <?= htmlspecialchars($msg) ?>
</div>
<?php endif; ?>


<!-- ════════════════════════════════════════════════════
     TAB: KNOWLEDGE BASE
     ════════════════════════════════════════════════════ -->
<?php if ($tab === 'qa'): ?>

<?php if ($editRow): ?>
<!-- EDIT FORM -->
<div class="fcard">
    <h3>✏️ Edit FAQ Entry #<?= (int)$editRow['id'] ?></h3>
    <form method="POST">
        <input type="hidden" name="action" value="edit_faq">
        <input type="hidden" name="id"     value="<?= (int)$editRow['id'] ?>">
        <div class="frow">
            <div class="fg">
                <label>Question</label>
                <input type="text" name="question"
                       value="<?= htmlspecialchars($editRow['question']) ?>" required>
            </div>
            <div class="fg">
                <label>Category</label>
                <select name="category"><?php category_options($editRow['category']); ?></select>
            </div>
        </div>
        <div class="frow full">
            <div class="fg">
                <label>Keywords (comma-separated)</label>
                <input type="text" name="keywords"
                       value="<?= htmlspecialchars($editRow['keywords']) ?>">
            </div>
        </div>
        <div class="frow full">
            <div class="fg">
                <label>Answer</label>
                <textarea name="answer" rows="6" required><?= htmlspecialchars($editRow['answer']) ?></textarea>
            </div>
        </div>
        <div style="display:flex;gap:10px">
            <button type="submit" class="btn btn-p">💾 Save Changes</button>
            <a href="admin.php?tab=qa" class="btn btn-g">Cancel</a>
        </div>
    </form>
</div>

<?php else: ?>
<!-- ADD FORM -->
<div class="fcard">
    <h3>➕ Add New FAQ Entry</h3>
    <form method="POST">
        <input type="hidden" name="action" value="add_faq">
        <div class="frow">
            <div class="fg">
                <label>Question — what the user will ask</label>
                <input type="text" name="question"
                       placeholder="e.g. How do I reset my password?" required>
            </div>
            <div class="fg">
                <label>Category</label>
                <select name="category"><?php category_options(); ?></select>
            </div>
        </div>
        <div class="frow full">
            <div class="fg">
                <label>Keywords — words users might type (comma-separated)</label>
                <input type="text" name="keywords"
                       placeholder="e.g. reset,password,forgot,locked">
            </div>
        </div>
        <div class="frow full">
            <div class="fg">
                <label>Answer — the full response the bot will give</label>
                <textarea name="answer" rows="5"
                          placeholder="Write a clear, helpful answer." required></textarea>
            </div>
        </div>
        <button type="submit" class="btn btn-p">Save FAQ Entry</button>
    </form>
</div>
<?php endif; ?>

<!-- FAQ TABLE -->
<div class="card">
    <div class="card-head">
        All FAQ Entries
        <span class="badge bb"><?= count($faqs) ?> total</span>
    </div>
    <table>
        <thead>
            <tr>
                <th>#</th>
                <th>Question</th>
                <th>Keywords</th>
                <th>Answer preview</th>
                <th>Category</th>
                <th>Hits</th>
                <th>Status</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($faqs as $row): ?>
        <tr>
            <td style="color:var(--g400);font-size:12px"><?= (int)$row['id'] ?></td>
            <td style="max-width:190px;white-space:normal;font-size:13px">
                <?= htmlspecialchars(mb_substr($row['question'], 0, 85)) ?>
            </td>
            <td class="trunc" style="font-size:12px;color:var(--g600)"
                title="<?= htmlspecialchars($row['keywords']) ?>">
                <?= htmlspecialchars($row['keywords']) ?>
            </td>
            <td class="trunc" style="font-size:12px"
                title="<?= htmlspecialchars($row['answer']) ?>">
                <?= htmlspecialchars(mb_substr($row['answer'], 0, 70)) ?>…
            </td>
            <td><span class="badge bk"><?= htmlspecialchars($row['category']) ?></span></td>
            <td><strong><?= number_format((int)$row['hit_count']) ?></strong></td>
            <td>
                <span class="badge <?= $row['is_active'] ? 'bg' : 'br' ?>">
                    <?= $row['is_active'] ? 'Active' : 'Inactive' ?>
                </span>
            </td>
            <td style="white-space:nowrap">
                <a href="admin.php?tab=qa&edit=<?= (int)$row['id'] ?>"
                   class="btn btn-g btn-sm">Edit</a>

                <form method="POST" style="display:inline">
                    <input type="hidden" name="action" value="toggle_faq">
                    <input type="hidden" name="id"     value="<?= (int)$row['id'] ?>">
                    <button class="btn btn-g btn-sm">
                        <?= $row['is_active'] ? 'Disable' : 'Enable' ?>
                    </button>
                </form>

                <form method="POST" style="display:inline"
                      onsubmit="return confirm('Delete this FAQ entry permanently?')">
                    <input type="hidden" name="action" value="delete_faq">
                    <input type="hidden" name="id"     value="<?= (int)$row['id'] ?>">
                    <button class="btn btn-d btn-sm">Delete</button>
                </form>
            </td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($faqs)): ?>
        <tr>
            <td colspan="8" style="text-align:center;color:var(--g400);padding:28px">
                No FAQ entries yet. Add your first one above.
            </td>
        </tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>


<!-- ════════════════════════════════════════════════════
     TAB: UNANSWERED QUESTIONS
     ════════════════════════════════════════════════════ -->
<?php elseif ($tab === 'unanswered'): ?>

<div style="display:flex;gap:8px;margin-bottom:16px">
    <a href="admin.php?tab=unanswered&u_status=pending"
       class="btn <?= $uqStatus==='pending'   ? 'btn-p' : 'btn-g' ?>">
       ⏳ Pending (<?= (int)$stats['pending_unanswered'] ?>)
    </a>
    <a href="admin.php?tab=unanswered&u_status=converted"
       class="btn <?= $uqStatus==='converted' ? 'btn-s' : 'btn-g' ?>">
       ✅ Converted
    </a>
    <a href="admin.php?tab=unanswered&u_status=ignored"
       class="btn btn-g">🚫 Ignored</a>
</div>

<?php if (empty($unanswered)): ?>
<div style="background:#fff;border:1px solid var(--g200);border-radius:10px;
            padding:36px;text-align:center;color:var(--g400)">
    <?= $uqStatus === 'pending'
        ? '🎉 No pending questions — great work!'
        : 'No records found.' ?>
</div>
<?php else: ?>
<div class="card">
    <div class="card-head">
        <?= ucfirst($uqStatus) ?> Questions
        <span class="badge bo"><?= count($unanswered) ?></span>
    </div>
    <table>
        <thead>
            <tr>
                <th>Question</th>
                <th>Asked</th>
                <th>Date</th>
                <?php if ($uqStatus === 'pending'): ?><th>Actions</th><?php endif; ?>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($unanswered as $uq): ?>
        <tr>
            <td style="max-width:380px;white-space:normal">
                <?= htmlspecialchars($uq['question']) ?>

                <?php if ($uqStatus === 'pending'): ?>
                <!-- Convert form — hidden until admin clicks Convert -->
                <div class="cvt-panel" id="cvt-<?= (int)$uq['id'] ?>">
                    <form method="POST">
                        <input type="hidden" name="action"        value="convert_unanswered">
                        <input type="hidden" name="unanswered_id" value="<?= (int)$uq['id'] ?>">
                        <div style="margin-bottom:8px">
                            <label style="font-size:12px;font-weight:600;color:var(--g600)">Question</label>
                            <input type="text" name="question"
                                   value="<?= htmlspecialchars($uq['question']) ?>" required>
                        </div>
                        <div style="margin-bottom:8px">
                            <label style="font-size:12px;font-weight:600;color:var(--g600)">Keywords</label>
                            <input type="text" name="keywords" placeholder="comma-separated">
                        </div>
                        <div style="margin-bottom:8px">
                            <label style="font-size:12px;font-weight:600;color:var(--g600)">Answer</label>
                            <textarea name="answer" rows="4"
                                      placeholder="Write a clear answer…" required></textarea>
                        </div>
                        <div style="margin-bottom:10px">
                            <label style="font-size:12px;font-weight:600;color:var(--g600)">Category</label>
                            <select name="category" style="width:auto">
                                <?php category_options(); ?>
                            </select>
                        </div>
                        <div style="display:flex;gap:8px">
                            <button type="submit" class="btn btn-s btn-sm">✅ Save to Knowledge Base</button>
                            <button type="button" class="btn btn-g btn-sm"
                                    onclick="toggleCvt(<?= (int)$uq['id'] ?>)">Cancel</button>
                        </div>
                    </form>
                </div>
                <?php endif; ?>
            </td>
            <td><span class="badge bo"><?= (int)$uq['frequency'] ?>×</span></td>
            <td style="font-size:12px;color:var(--g400);white-space:nowrap">
                <?= htmlspecialchars(date('d M Y', strtotime($uq['created_at']))) ?>
            </td>
            <?php if ($uqStatus === 'pending'): ?>
            <td style="white-space:nowrap">
                <button class="btn btn-p btn-sm"
                        onclick="toggleCvt(<?= (int)$uq['id'] ?>)">➕ Convert</button>

                <form method="POST" style="display:inline">
                    <input type="hidden" name="action" value="ignore_unanswered">
                    <input type="hidden" name="id"     value="<?= (int)$uq['id'] ?>">
                    <button class="btn btn-g btn-sm">🚫 Ignore</button>
                </form>

                <form method="POST" style="display:inline"
                      onsubmit="return confirm('Delete this record?')">
                    <input type="hidden" name="action" value="delete_unanswered">
                    <input type="hidden" name="id"     value="<?= (int)$uq['id'] ?>">
                    <button class="btn btn-d btn-sm">🗑️</button>
                </form>
            </td>
            <?php endif; ?>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>


<!-- ════════════════════════════════════════════════════
     TAB: STATISTICS
     ════════════════════════════════════════════════════ -->
<?php elseif ($tab === 'stats'): ?>

<div class="stats-row">
    <div class="scard">
        <div class="n"><?= (int)$stats['total_qa'] ?></div>
        <div class="l">Total FAQ Entries</div>
    </div>
    <div class="scard">
        <div class="n"><?= (int)$stats['active_qa'] ?></div>
        <div class="l">Active Entries</div>
    </div>
    <div class="scard">
        <div class="n"><?= (int)$stats['total_qa'] - (int)$stats['active_qa'] ?></div>
        <div class="l">Disabled Entries</div>
    </div>
    <div class="scard">
        <div class="n"><?= (int)$stats['total_unanswered'] ?></div>
        <div class="l">Total Unanswered Logged</div>
    </div>
    <?php if ((int)$stats['pending_unanswered'] > 0): ?>
    <div class="scard warn">
        <div class="n"><?= (int)$stats['pending_unanswered'] ?></div>
        <div class="l">⚠️ Pending Review</div>
    </div>
    <?php endif; ?>
</div>

<div class="card">
    <div class="card-head">Top 10 Most Used Answers</div>
    <table>
        <thead>
            <tr><th>Question</th><th>Category</th><th>Times Used</th></tr>
        </thead>
        <tbody>
        <?php foreach (array_slice($faqs, 0, 10) as $row): ?>
        <tr>
            <td><?= htmlspecialchars(mb_substr($row['question'], 0, 100)) ?></td>
            <td><span class="badge bk"><?= htmlspecialchars($row['category']) ?></span></td>
            <td><strong><?= number_format((int)$row['hit_count']) ?></strong></td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($faqs)): ?>
        <tr>
            <td colspan="3" style="text-align:center;color:var(--g400);padding:22px">
                No data yet.
            </td>
        </tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>


<!-- ════════════════════════════════════════════════════
     TAB: SETTINGS
     ════════════════════════════════════════════════════ -->
<?php elseif ($tab === 'settings'): ?>

<!-- Change Password -->
<div class="fcard" style="max-width:500px">
    <h3>🔑 Change Admin Password</h3>
    <p style="font-size:13px;color:var(--g600);line-height:1.6;margin-bottom:18px">
        Enter your current password, then type and confirm a new one.
        You will be logged out automatically once saved.
    </p>
    <form method="POST">
        <input type="hidden" name="action" value="change_password">
        <div class="frow full">
            <div class="fg">
                <label>Current Password</label>
                <input type="password" name="current_pass"
                       placeholder="Your current password"
                       autocomplete="current-password" required>
            </div>
        </div>
        <div class="frow full">
            <div class="fg">
                <label>New Password <span style="color:var(--g400);font-weight:400">(min 8 characters)</span></label>
                <input type="password" name="new_pass" id="np"
                       placeholder="New password" minlength="8"
                       autocomplete="new-password" required>
            </div>
        </div>
        <div class="frow full">
            <div class="fg">
                <label>Confirm New Password</label>
                <input type="password" name="confirm_pass" id="cp"
                       placeholder="Repeat new password" minlength="8"
                       autocomplete="new-password" required>
            </div>
        </div>
        <div id="pwMatch" style="font-size:12px;margin-bottom:12px;min-height:16px"></div>
        <button type="submit" class="btn btn-p" id="savePwBtn">🔒 Save New Password</button>
    </form>
</div>

<!-- Recovery key status -->
<div class="fcard" style="max-width:500px">
    <h3>🔓 Forgot Password Recovery Key</h3>
    <p style="font-size:13px;color:var(--g600);line-height:1.6;margin-bottom:14px">
        This key lets you reset your password from the
        <a href="admin.php?forgot=1">Forgot Password page</a>
        when you cannot log in.
    </p>
    <?php
    $keyOk = defined('ADMIN_RECOVERY_KEY')
           && ADMIN_RECOVERY_KEY !== ''
           && ADMIN_RECOVERY_KEY !== 'change-this-to-your-own-secret-phrase';
    if ($keyOk): ?>
    <div style="padding:11px 14px;background:#f0fdf4;border:1px solid #bbf7d0;
                border-radius:8px;font-size:13px;color:#15803d">
        ✅ Recovery key is configured. Forgot Password is active.
    </div>
    <?php else: ?>
    <div style="padding:11px 14px;background:#fef2f2;border:1px solid #fecaca;
                border-radius:8px;font-size:13px;color:var(--red);line-height:1.7">
        ⚠️ No recovery key set. If you forget your password you will be locked out.<br><br>
        Open <code style="background:#fee2e2;padding:2px 5px;border-radius:4px;font-size:11px">config.php</code>
        and add:<br>
        <code style="display:block;margin-top:8px;padding:8px;background:#fee2e2;
                     border-radius:6px;font-size:12px">
            define('ADMIN_RECOVERY_KEY', 'your-secret-phrase');
        </code>
    </div>
    <?php endif; ?>
</div>

<!-- Notes -->
<div class="fcard" style="max-width:500px;background:#fffbeb;border-color:#fde68a">
    <h3 style="color:#92400e">⚠️ Notes</h3>
    <ul style="font-size:13px;color:#78350f;line-height:2.1;padding-left:18px;margin-top:10px">
        <li>After a password change you will be logged out — log back in with the new password.</li>
        <li>The new hash is written to <code style="font-size:12px">config.php</code> automatically.</li>
        <li>If saving fails, run: <code style="font-size:12px">chmod 664 config.php</code> on your server.</li>
    </ul>
</div>

<script>
// Live password match indicator on Settings tab
(function(){
    var np=document.getElementById('np'),
        cp=document.getElementById('cp'),
        m=document.getElementById('pwMatch'),
        b=document.getElementById('savePwBtn');
    if(!np||!cp) return;
    function chk(){
        if(!cp.value){m.textContent='';return;}
        if(np.value===cp.value){m.textContent='✅ Passwords match';m.style.color='#16a34a';b.disabled=false;}
        else{m.textContent='❌ Passwords do not match';m.style.color='#dc2626';b.disabled=true;}
    }
    np.addEventListener('input',chk); cp.addEventListener('input',chk);
})();
</script>

<?php endif; ?>

</div><!-- /content -->
</div><!-- /main -->
</div><!-- /layout -->

<script>
// =============================================================
//  Idle logout timer
//  Counts down from ADMIN_TIMEOUT seconds.
//  Any activity (mouse, keyboard, scroll) resets the clock.
//  When it hits zero → redirects to logout.
// =============================================================
(function(){
    var TIMEOUT = <?= (int) ADMIN_TIMEOUT ?>;
    var el      = document.getElementById('idleEl');
    var countEl = document.getElementById('idleCount');
    var left    = TIMEOUT;

    function fmt(s){
        return String(Math.floor(s/60)).padStart(2,'0') + ':' + String(s%60).padStart(2,'0');
    }

    function reset(){
        left = TIMEOUT;
        if(el){ el.classList.remove('warn','danger'); }
    }

    function tick(){
        left--;
        if(left <= 0){
            window.location.href = 'admin.php?logout=1&reason=timeout';
            return;
        }
        if(countEl) countEl.textContent = fmt(left);
        if(el){
            if(left <= 30){ el.classList.add('danger'); el.classList.remove('warn'); }
            else if(left <= 60){ el.classList.add('warn'); el.classList.remove('danger'); }
        }
    }

    if(countEl) countEl.textContent = fmt(left);
    setInterval(tick, 1000);

    ['mousemove','mousedown','keydown','scroll','touchstart','click'].forEach(function(e){
        document.addEventListener(e, reset, {passive:true});
    });
})();

// =============================================================
//  Convert-to-FAQ panel toggle (Unanswered Questions tab)
// =============================================================
function toggleCvt(id){
    var panel = document.getElementById('cvt-' + id);
    if(!panel) return;
    document.querySelectorAll('.cvt-panel.open').forEach(function(p){
        if(p !== panel) p.classList.remove('open');
    });
    panel.classList.toggle('open');
    if(panel.classList.contains('open')){
        panel.scrollIntoView({behavior:'smooth', block:'nearest'});
    }
}
</script>
</body>
</html>
