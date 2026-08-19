<?php
// =============================================================
//  index.php
//  User-facing chat page.
// =============================================================

require_once __DIR__ . '/config.php';

// Determine the base URL path so JavaScript can call process.php
// Works whether the project is at the root or in a subdirectory
$basePath = rtrim(dirname($_SERVER['PHP_SELF']), '/');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars(BOT_NAME) ?> — IT Support</title>

    <!-- Security headers set by PHP above; CSP via meta as extra layer -->
    <meta http-equiv="X-Content-Type-Options" content="nosniff">

    <style>
    /* ── Reset ─────────────────────────────────── */
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

    body {
        font-family: system-ui, -apple-system, sans-serif;
        background: linear-gradient(135deg, #eff6ff 0%, #f0fdf4 100%);
        min-height: 100vh;
        display: flex; align-items: center; justify-content: center;
        padding: 20px; color: #1e293b;
    }

    /* ── Landing card ───────────────────────────── */
    .card {
        background: #fff; border-radius: 20px;
        padding: 48px 40px; max-width: 460px; width: 100%;
        box-shadow: 0 4px 40px rgba(0,0,0,.08); text-align: center;
    }
    .card .logo { font-size: 52px; margin-bottom: 14px; }
    .card h1    { font-size: 22px; font-weight: 700; margin-bottom: 10px; }
    .card p     { color: #64748b; font-size: 14px; line-height: 1.65; }
    .card .hint {
        margin-top: 28px; font-size: 14px; font-weight: 600;
        color: #2563eb;
        animation: bounce 1.6s ease-in-out infinite;
    }
    @keyframes bounce {
        0%, 100% { transform: translateY(0); }
        50%       { transform: translateY(6px); }
    }
    .card .company { margin-top: 20px; font-size: 12px; color: #94a3b8; }

    /* ── Toggle button (floating, bottom-right) ─── */
    #chatbot-toggle {
        position: fixed; bottom: 24px; right: 24px; z-index: 9000;
        width: 56px; height: 56px; border-radius: 50%;
        background: #2563eb; color: #fff; border: none; cursor: pointer;
        display: flex; align-items: center; justify-content: center;
        box-shadow: 0 4px 20px rgba(37,99,235,.45);
        transition: transform .2s, box-shadow .2s;
    }
    #chatbot-toggle:hover {
        transform: scale(1.08);
        box-shadow: 0 6px 28px rgba(37,99,235,.55);
    }
    #chatbot-toggle svg { width: 26px; height: 26px; }

    /* Red dot to invite the user */
    #chatbot-toggle .badge {
        position: absolute; top: -2px; right: -2px;
        width: 14px; height: 14px; border-radius: 50%;
        background: #ef4444; border: 2px solid #fff; display: none;
    }

    /* ── Chat window panel ──────────────────────── */
    #chatbot-window {
        position: fixed; bottom: 90px; right: 24px; z-index: 9001;
        width: 360px; height: 520px;
        background: #fff; border-radius: 16px;
        box-shadow: 0 8px 40px rgba(0,0,0,.18);
        display: none; flex-direction: column; overflow: hidden;
        border: 1px solid #e2e8f0;
        font-family: system-ui, sans-serif; font-size: 14px;
    }
    #chatbot-window.open {
        display: flex;
        animation: slideIn .2s ease;
    }
    @keyframes slideIn {
        from { opacity: 0; transform: translateY(12px); }
        to   { opacity: 1; transform: none; }
    }

    /* ── Header ─────────────────────────────────── */
    #chat-header {
        display: flex; align-items: center; gap: 10px;
        padding: 14px 16px;
        background: #2563eb; color: #fff; flex-shrink: 0;
    }
    #chat-header .avatar {
        width: 36px; height: 36px; border-radius: 50%;
        background: rgba(255,255,255,.2);
        display: flex; align-items: center; justify-content: center;
        font-size: 18px; flex-shrink: 0;
    }
    #chat-header .info .name   { font-weight: 600; font-size: 14px; }
    #chat-header .info .status { font-size: 11px; color: rgba(255,255,255,.8); }
    #chat-header .close-btn {
        margin-left: auto; background: none; border: none;
        color: rgba(255,255,255,.8); cursor: pointer;
        padding: 4px; border-radius: 6px;
        display: flex; align-items: center; justify-content: center;
        transition: background .15s;
    }
    #chat-header .close-btn:hover { background: rgba(255,255,255,.15); }

    /* ── Messages area ──────────────────────────── */
    #chat-messages {
        flex: 1; overflow-y: auto;
        padding: 14px; display: flex; flex-direction: column; gap: 10px;
        scroll-behavior: smooth; background: #f8fafc;
    }
    #chat-messages::-webkit-scrollbar      { width: 5px; }
    #chat-messages::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 3px; }

    /* Individual message bubble */
    .chat-msg {
        display: flex; gap: 8px; max-width: 88%;
        animation: msgIn .18s ease;
    }
    @keyframes msgIn {
        from { opacity: 0; transform: translateY(5px); }
        to   { opacity: 1; transform: none; }
    }
    .chat-msg.user { align-self: flex-end;   flex-direction: row-reverse; }
    .chat-msg.bot  { align-self: flex-start; }

    .chat-msg .icon {
        width: 28px; height: 28px; border-radius: 50%; flex-shrink: 0;
        display: flex; align-items: center; justify-content: center;
        font-size: 14px; margin-top: 2px;
    }
    .chat-msg.bot  .icon { background: #dbeafe; }
    .chat-msg.user .icon { background: #e2e8f0; }

    .chat-msg .bubble {
        padding: 10px 14px; border-radius: 14px;
        font-size: 13px; line-height: 1.55;
        white-space: pre-wrap; word-break: break-word;
    }
    .chat-msg.bot  .bubble {
        background: #fff; border: 1px solid #e2e8f0;
        border-bottom-left-radius: 4px; color: #1e293b;
    }
    .chat-msg.user .bubble {
        background: #2563eb; color: #fff;
        border-bottom-right-radius: 4px;
    }

    /* Typing dots animation */
    .typing { display: flex; gap: 4px; padding: 12px 14px; }
    .typing span {
        width: 7px; height: 7px; border-radius: 50%;
        background: #94a3b8; animation: dot .9s ease-in-out infinite;
    }
    .typing span:nth-child(2) { animation-delay: .15s; }
    .typing span:nth-child(3) { animation-delay: .30s; }
    @keyframes dot {
        0%,80%,100% { transform: scale(.7); opacity: .5; }
        40%          { transform: scale(1.1); opacity: 1;  }
    }

    /* "Create a ticket" box shown on fallback */
    .ticket-box {
        margin-top: 6px; padding: 10px 14px;
        background: #fff7ed; border: 1px solid #fed7aa;
        border-radius: 10px; font-size: 12px; color: #9a3412;
    }
    .ticket-box a {
        display: inline-block; margin-top: 6px;
        padding: 5px 12px; background: #ea580c; color: #fff;
        border-radius: 6px; font-size: 12px; font-weight: 600;
        text-decoration: none;
    }
    .ticket-box a:hover { opacity: .85; }

    /* ── Quick reply chips ──────────────────────── */
    #quick-replies {
        display: flex; flex-wrap: wrap; gap: 6px;
        padding: 0 12px 8px; background: #f8fafc;
    }
    .chip {
        padding: 5px 12px; border: 1px solid #cbd5e1;
        border-radius: 20px; background: #fff; font-size: 12px;
        cursor: pointer; color: #475569;
        transition: border-color .15s, background .15s;
        font-family: inherit;
    }
    .chip:hover { border-color: #2563eb; background: #eff6ff; color: #2563eb; }

    /* ── Input area ─────────────────────────────── */
    #chat-input-area {
        display: flex; align-items: flex-end; gap: 8px;
        padding: 10px 12px; border-top: 1px solid #e2e8f0;
        background: #fff; flex-shrink: 0;
    }
    #chat-input {
        flex: 1; padding: 9px 13px;
        border: 1px solid #cbd5e1; border-radius: 10px;
        font-size: 13px; font-family: inherit; resize: none;
        outline: none; max-height: 100px; overflow-y: auto;
        line-height: 1.5; transition: border-color .2s;
    }
    #chat-input:focus      { border-color: #2563eb; }
    #chat-input::placeholder { color: #94a3b8; }

    #chat-send {
        width: 38px; height: 38px; flex-shrink: 0;
        border-radius: 10px; background: #2563eb;
        color: #fff; border: none; cursor: pointer;
        display: flex; align-items: center; justify-content: center;
        transition: opacity .15s;
    }
    #chat-send:hover    { opacity: .85; }
    #chat-send:disabled { opacity: .4; cursor: default; }
    #chat-send svg      { width: 18px; height: 18px; }

    /* ── Responsive ─────────────────────────────── */
    @media (max-width: 420px) {
        #chatbot-window  { width: calc(100vw - 16px); right: 8px; bottom: 80px; }
        #chatbot-toggle  { right: 16px; bottom: 16px; }
    }
    </style>
</head>
<body>

<!-- ── Floating toggle button ─────────────────────────────── -->
<button id="chatbot-toggle" aria-label="Open support chat" aria-expanded="false">
    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
         stroke="currentColor" stroke-width="2">
        <path stroke-linecap="round" stroke-linejoin="round"
              d="M8 10h.01M12 10h.01M16 10h.01
                 M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2v10z"/>
    </svg>
    <span class="badge" id="chat-badge"></span>
</button>

<!-- ── Chat window ────────────────────────────────────────── -->
<div id="chatbot-window" role="dialog" aria-label="IT Support Chat" aria-modal="true">

    <div id="chat-header">
        <div class="avatar">🤖</div>
        <div class="info">
            <div class="name"><?= htmlspecialchars(BOT_NAME) ?></div>
            <div class="status">Online · Answers instantly</div>
        </div>
        <button class="close-btn" id="chat-close-btn" aria-label="Close chat">
            <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="none"
                 viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                <path stroke-linecap="round" stroke-linejoin="round"
                      d="M6 18L18 6M6 6l12 12"/>
            </svg>
        </button>
    </div>

    <div id="chat-messages" aria-live="polite" aria-atomic="false"></div>

    <div id="quick-replies"></div>

    <div id="chat-input-area">
        <textarea id="chat-input" rows="1" maxlength="1000"
                  placeholder="Type your IT question…"
                  aria-label="Your message"></textarea>
        <button id="chat-send" aria-label="Send message">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
                 stroke="currentColor" stroke-width="2.5">
                <path stroke-linecap="round" stroke-linejoin="round"
                      d="M22 2L11 13M22 2L15 22l-4-9-9-4 20-7z"/>
            </svg>
        </button>
    </div>

</div>

<script>
// =============================================================
//  Inline JavaScript — no external libraries required
//  Handles: open/close, sending messages, rendering replies,
//           typing animation, quick replies, ticket fallback
// =============================================================

(function () {
    'use strict';

    // Path to process.php — works in root or subdirectory
    var API_URL    = '<?= htmlspecialchars($basePath) ?>/process.php';
    var TICKET_URL = '#create-ticket'; // Change to your ticketing system URL

    // Quick reply suggestions shown when chat first opens
    var QUICK = [
        'How do I reset my password?',
        'How do I connect to VPN?',
        'How do I create a support ticket?',
        'My printer is not working ?',
    ];

    // DOM elements
    var toggle   = document.getElementById('chatbot-toggle');
    var panel    = document.getElementById('chatbot-window');
    var closeBtn = document.getElementById('chat-close-btn');
    var messages = document.getElementById('chat-messages');
    var qrEl     = document.getElementById('quick-replies');
    var input    = document.getElementById('chat-input');
    var sendBtn  = document.getElementById('chat-send');
    var badge    = document.getElementById('chat-badge');

    var isOpen = false;

    // Show the red badge dot after 3 seconds to invite the user
    setTimeout(function () {
        if (!isOpen && badge) badge.style.display = 'block';
    }, 3000);

    // ── Open / Close ───────────────────────────────────────
    toggle.addEventListener('click', function () {
        isOpen ? closeChat() : openChat();
    });
    closeBtn.addEventListener('click', closeChat);

    function openChat() {
        isOpen = true;
        panel.classList.add('open');
        toggle.setAttribute('aria-expanded', 'true');
        badge.style.display = 'none';
        if (messages.children.length === 0) initChat();
        input.focus();
    }

    function closeChat() {
        isOpen = false;
        panel.classList.remove('open');
        toggle.setAttribute('aria-expanded', 'false');
    }

    // ── Init: show greeting and quick replies ──────────────
    function initChat() {
        post({ action: 'init' }, function (data) {
            if (data && data.greeting) {
                appendBot(data.greeting);
                showQuickReplies();
            }
        });
    }

    // ── Send a message ─────────────────────────────────────
    sendBtn.addEventListener('click', sendMessage);

    input.addEventListener('keydown', function (e) {
        // Enter = send, Shift+Enter = new line
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            sendMessage();
        }
    });

    // Auto-resize textarea as user types
    input.addEventListener('input', function () {
        this.style.height = 'auto';
        this.style.height = Math.min(this.scrollHeight, 100) + 'px';
    });

    function sendMessage() {
        var text = input.value.trim();
        if (!text || sendBtn.disabled) return;

        // Clear quick replies once conversation starts
        qrEl.innerHTML = '';

        appendUser(text);
        input.value = '';
        input.style.height = 'auto';
        sendBtn.disabled = true;

        var typingEl = appendTyping();

        post({ action: 'chat', message: text }, function (data) {
            typingEl.remove();
            sendBtn.disabled = false;

            if (!data || data.error) {
                appendBot(data && data.error
                    ? data.error
                    : 'Something went wrong. Please try again.');
            } else {
                appendBot(data.reply, data.source);
            }

            input.focus();
        });
    }

    // ── Append messages ────────────────────────────────────

    function appendUser(text) {
        var div = document.createElement('div');
        div.className = 'chat-msg user';
        div.innerHTML = '<div class="icon">👤</div>'
                      + '<div class="bubble">' + esc(text) + '</div>';
        messages.appendChild(div);
        scrollBottom();
    }

    function appendBot(text, source) {
        var div = document.createElement('div');
        div.className = 'chat-msg bot';

        var extra = '';
        // Show "Create a ticket" box when bot has no answer
        if (source === 'no_match') {
            extra = '<div class="ticket-box">'
                 // +   '<br><a href="' + TICKET_URL + '" target="_blank">'
                  +   '📋 Create a Ticket</a>'
                  + '</div>';
        }

        div.innerHTML = '<div class="icon">🤖</div>'
                      + '<div>'
                      +   '<div class="bubble">' + esc(text) + '</div>'
                      +   extra
                      + '</div>';
        messages.appendChild(div);
        scrollBottom();
    }

    function appendTyping() {
        var div = document.createElement('div');
        div.className = 'chat-msg bot';
        div.innerHTML = '<div class="icon">🤖</div>'
                      + '<div class="bubble">'
                      +   '<div class="typing">'
                      +     '<span></span><span></span><span></span>'
                      +   '</div>'
                      + '</div>';
        messages.appendChild(div);
        scrollBottom();
        return div;
    }

    // ── Quick reply chips ──────────────────────────────────
    function showQuickReplies() {
        qrEl.innerHTML = '';
        QUICK.forEach(function (label) {
            var btn = document.createElement('button');
            btn.className = 'chip';
            btn.textContent = label;
            btn.addEventListener('click', function () {
                input.value = label;
                sendMessage();
            });
            qrEl.appendChild(btn);
        });
    }

    // ── Utilities ──────────────────────────────────────────

    function scrollBottom() {
        messages.scrollTop = messages.scrollHeight;
    }

    // Escape HTML to prevent XSS in rendered messages
    function esc(str) {
        var d = document.createElement('div');
        d.textContent = str;
        return d.innerHTML;
    }

    // Simple fetch wrapper — posts JSON, returns parsed JSON
    function post(data, callback) {
        fetch(API_URL, {
            method:  'POST',
            headers: { 'Content-Type': 'application/json' },
            body:    JSON.stringify(data),
        })
        .then(function (res) { return res.json(); })
        .then(callback)
        .catch(function (err) {
            console.error('HelpBot:', err);
            callback({ error: 'Connection error. Please check your network.' });
        });
    }

})();
</script>
</body>
</html>
