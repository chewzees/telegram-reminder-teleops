<?php
require_once __DIR__ . '/includes/layout.php';

if (current_admin()) {
    header('Location: dashboard.php');
    exit;
}

$theme = $_COOKIE['teleops_theme'] ?? 'light';
if (!in_array($theme, ['light', 'dark'], true)) {
    $theme = 'light';
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="<?= e($theme) ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Login · TeleOps</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Instrument+Serif&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="auth-body">
  <main class="auth-card">
    <p class="brand">TeleOps</p>
    <h1>Admin sign in</h1>
    <p class="auth-hint">Telegram reminder management for administrators.</p>
    <div id="error" class="alert error" hidden></div>
    <form class="auth-form" id="loginForm" autocomplete="on">
      <label>
        Username
        <input name="username" id="username" value="admin" autocomplete="username" required>
      </label>
      <label>
        Password
        <div class="password-row">
          <input type="password" name="password" id="password" value="admin123" autocomplete="current-password" required>
          <button type="button" class="btn ghost" id="togglePass">Show</button>
        </div>
      </label>
      <label class="tick remember-row" for="rememberMe">
        <input type="checkbox" id="rememberMe" checked>
        <span class="tick-box" aria-hidden="true"></span>
        <span class="tick-text">Remember username on this device</span>
      </label>
      <div class="auth-actions">
        <button type="button" class="btn ghost" data-theme-toggle>Theme</button>
        <button type="submit" class="btn primary" id="submitBtn">Continue</button>
      </div>
    </form>
    <div class="auth-links">
      <button type="button" class="btn ghost small" id="autofillBtn">Autofill</button>
      <button type="button" class="btn ghost small" id="manualBtn">User Manual</button>
    </div>
  </main>

  <div class="manual-overlay" id="manualOverlay" hidden>
    <div class="manual-dialog" role="dialog" aria-modal="true" aria-labelledby="manualTitle">
      <header class="manual-header">
        <div>
          <p class="eyebrow">TeleOps</p>
          <h2 id="manualTitle">User Manual</h2>
        </div>
        <button type="button" class="btn ghost small" id="manualClose">Close</button>
      </header>
      <nav class="manual-toc">
        <a href="#m-start">Getting started</a>
        <a href="#m-nav">Navigation</a>
        <a href="#m-recipients">Recipients</a>
        <a href="#m-reminders">Reminders</a>
        <a href="#m-messages">Messages</a>
        <a href="#m-send">Sending</a>
        <a href="#m-status">Statuses</a>
        <a href="#m-logs">Delivery logs</a>
        <a href="#m-notes">Notes</a>
      </nav>
      <div class="manual-body">
        <section id="m-start">
          <h3>1. Getting started</h3>
          <p>TeleOps is an admin dashboard for scheduling and sending automated Telegram reminders.</p>
          <ul>
            <li>Default login: <strong>admin</strong> / <strong>admin123</strong></li>
            <li>Use <strong>Autofill</strong> on this page to fill those credentials instantly.</li>
            <li>After sign-in, open <strong>Bot Settings</strong> and paste your Telegram bot token from @BotFather.</li>
            <li>After sign-in, sessions last up to 7 days unless you log out.</li>
          </ul>
        </section>

        <section id="m-nav">
          <h3>2. Main navigation</h3>
          <ul>
            <li><strong>Dashboard</strong> — totals, statuses, and upcoming reminders</li>
            <li><strong>Reminders</strong> — create, search, filter, send, inspect, and delete</li>
            <li><strong>Recipients</strong> — manage Telegram users who receive messages</li>
          </ul>
          <p>The sidebar also has theme toggle, admin name, and logout.</p>
        </section>

        <section id="m-recipients">
          <h3>3. Recipients</h3>
          <p>Each recipient needs a name and Telegram chat ID. Notes are optional.</p>
          <ul>
            <li>Search by name or chat ID</li>
            <li>Edit name, chat ID, or notes anytime</li>
            <li>Deleting a recipient removes them from future assignments</li>
          </ul>
        </section>

        <section id="m-reminders">
          <h3>4. Creating reminders</h3>
          <p>A reminder needs a title, scheduled time, at least one message, and at least one recipient.</p>
          <ul>
            <li><strong>One-time</strong> — sends at the scheduled date/time</li>
            <li><strong>Repeat</strong> — every N minutes, hours, or days after the first send</li>
            <li>Turning on Repeat with no schedule fills the first send time with now</li>
            <li>Use <strong>Start now</strong> for an immediate first send time</li>
          </ul>
        </section>

        <section id="m-messages">
          <h3>5. Message sequences</h3>
          <p>Messages send in sequence order. Supported types:</p>
          <ul>
            <li>Text, Photo, Video, Document, Voice note, Location</li>
            <li>Media uploads are limited to 50 MB per file</li>
            <li>Photos, videos, and documents can include a caption</li>
            <li>Delay (seconds) waits before that message; the first message sends immediately</li>
          </ul>
          <p>Example: Message 1 now → wait 30s → Message 2 → wait 60s → Message 3. Delays apply per recipient.</p>
        </section>

        <section id="m-send">
          <h3>6. Sending</h3>
          <ul>
            <li><strong>Automatic scheduler</strong> checks due reminders about every 60 seconds</li>
            <li><strong>Send Now</strong> starts delivery immediately in the background</li>
            <li>Repeating reminders are re-queued after each cycle (status returns to pending)</li>
            <li>Apache/PHP must stay running for scheduled sends to continue</li>
          </ul>
        </section>

        <section id="m-status">
          <h3>7. Reminder statuses</h3>
          <ul>
            <li><strong>Pending</strong> — waiting for schedule (also after a successful repeat cycle)</li>
            <li><strong>Sent</strong> — all messages delivered to all recipients</li>
            <li><strong>Failed</strong> — nothing delivered (bad token, chat ID, missing file, etc.)</li>
            <li><strong>Partially Sent</strong> — some deliveries succeeded and some failed</li>
          </ul>
        </section>

        <section id="m-logs">
          <h3>8. Delivery logs</h3>
          <p>Open a reminder’s <strong>Delivery Logs</strong> tab to see each attempt: time, message sequence, recipient, sent/failed status, and Telegram error text when available.</p>
        </section>

        <section id="m-notes">
          <h3>9. Important notes</h3>
          <ul>
            <li>Valid Telegram chat IDs are required; the bot must be able to message that chat</li>
            <li>Uploaded files live in the server <code>uploads/</code> folder</li>
            <li>Repeat settings are set at create time; delete a reminder to stop repeats</li>
            <li>Change the default password before sharing the app publicly</li>
            <li>Scheduler precision is about one minute, not exact seconds</li>
          </ul>
        </section>
      </div>
    </div>
  </div>

  <script src="assets/js/api.js"></script>
  <script src="assets/js/app.js"></script>
  <script>
    const DEFAULT_USER = 'admin';
    const DEFAULT_PASS = 'admin123';
    const STORAGE_USER = 'teleops_login_user';
    const STORAGE_REMEMBER = 'teleops_login_remember';

    const form = document.getElementById('loginForm');
    const errorEl = document.getElementById('error');
    const userInput = document.getElementById('username');
    const pass = document.getElementById('password');
    const rememberMe = document.getElementById('rememberMe');
    const overlay = document.getElementById('manualOverlay');

    function autofillCredentials() {
      let savedUser = '';
      try {
        if (localStorage.getItem(STORAGE_REMEMBER) !== '0') {
          savedUser = localStorage.getItem(STORAGE_USER) || '';
        }
      } catch (_) {}
      userInput.value = savedUser || DEFAULT_USER;
      pass.value = DEFAULT_PASS;
      userInput.focus();
    }

    // Restore remembered username, keep default password filled for private admin use
    try {
      const remember = localStorage.getItem(STORAGE_REMEMBER);
      rememberMe.checked = remember !== '0';
      const savedUser = localStorage.getItem(STORAGE_USER);
      if (rememberMe.checked && savedUser) {
        userInput.value = savedUser;
      }
    } catch (_) {}

    document.getElementById('autofillBtn').addEventListener('click', autofillCredentials);

    document.getElementById('togglePass').addEventListener('click', (e) => {
      const show = pass.type === 'password';
      pass.type = show ? 'text' : 'password';
      e.currentTarget.textContent = show ? 'Hide' : 'Show';
    });

    function openManual() {
      overlay.hidden = false;
      document.body.classList.add('manual-open');
      document.getElementById('manualClose').focus();
    }
    function closeManual() {
      overlay.hidden = true;
      document.body.classList.remove('manual-open');
    }

    document.getElementById('manualBtn').addEventListener('click', openManual);
    document.getElementById('manualClose').addEventListener('click', closeManual);
    overlay.addEventListener('click', (e) => {
      if (e.target === overlay) closeManual();
    });
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && !overlay.hidden) closeManual();
    });

    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      errorEl.hidden = true;
      const btn = document.getElementById('submitBtn');
      btn.disabled = true;
      const username = userInput.value.trim();
      try {
        await TeleOpsAPI.post('auth/login', {
          username,
          password: pass.value,
        });
        try {
          if (rememberMe.checked) {
            localStorage.setItem(STORAGE_REMEMBER, '1');
            localStorage.setItem(STORAGE_USER, username);
          } else {
            localStorage.setItem(STORAGE_REMEMBER, '0');
            localStorage.removeItem(STORAGE_USER);
          }
        } catch (_) {}
        window.location.href = 'dashboard.php';
      } catch (err) {
        errorEl.textContent = err.message;
        errorEl.hidden = false;
      } finally {
        btn.disabled = false;
      }
    });
  </script>
</body>
</html>
