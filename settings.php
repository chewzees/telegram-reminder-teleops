<?php
require_once __DIR__ . '/includes/layout.php';
$admin = require_login_page();
render_header('Bot Settings', 'settings', $admin);
?>
  <header class="page-header">
    <div>
      <p class="eyebrow">Setup</p>
      <h1>Bot Settings</h1>
      <p class="page-sub">Connect your Telegram bot so TeleOps can send reminders.</p>
    </div>
  </header>

  <div id="alert" class="alert" hidden></div>

  <section class="panel">
    <h2>Telegram bot</h2>
    <p class="page-sub" style="margin-bottom:1rem">
      Create a bot with <a href="https://t.me/BotFather" target="_blank" rel="noopener">@BotFather</a>,
      copy the token, then paste it here. Recipients must start your bot before they can receive messages.
    </p>

    <div class="bot-status" id="botStatus">
      <span class="badge">Checking…</span>
    </div>

    <form id="botForm" class="create-form" style="margin-top:1rem">
      <label>
        Bot token
        <div class="password-row">
          <input type="password" id="token" name="telegram_bot_token" placeholder="123456789:AA..." autocomplete="off">
          <button type="button" class="btn ghost" id="toggleToken">Show</button>
        </div>
      </label>
      <p class="page-sub" id="maskedHint"></p>
      <div class="row-actions">
        <button type="button" class="btn ghost" id="testBtn">Test connection</button>
        <button type="button" class="btn ghost" id="clearBtn">Clear token</button>
        <button type="submit" class="btn primary" id="saveBtn">Save bot token</button>
      </div>
    </form>
  </section>

  <section class="panel">
    <h2>How to set it up</h2>
    <ol class="setup-steps">
      <li>Open Telegram and chat with <strong>@BotFather</strong>.</li>
      <li>Send <code>/newbot</code> and follow the prompts.</li>
      <li>Copy the bot token BotFather gives you.</li>
      <li>Paste it above and click <strong>Save bot token</strong>.</li>
      <li>Click <strong>Test connection</strong> to confirm TeleOps can reach Telegram.</li>
      <li>Add recipients with their chat IDs. Each user must press <strong>Start</strong> on your bot first.</li>
    </ol>
  </section>
<?php render_footer(); ?>
<script>
const alertEl = document.getElementById('alert');
const tokenInput = document.getElementById('token');
const statusEl = document.getElementById('botStatus');
const maskedHint = document.getElementById('maskedHint');

function flash(msg, type = 'error') {
  alertEl.hidden = !msg;
  alertEl.textContent = msg || '';
  alertEl.className = 'alert ' + type;
}

function renderStatus(data, bot = null) {
  if (!data.telegram_bot_token_set) {
    statusEl.innerHTML = '<span class="badge failed">Bot not configured</span>';
    maskedHint.textContent = 'No token saved yet.';
    return;
  }
  const name = bot?.username ? `@${bot.username}` : 'Telegram bot';
  statusEl.innerHTML = `<span class="badge sent">Connected</span> <span class="page-sub">${TeleOpsUI.escape(name)}</span>`;
  maskedHint.textContent = data.telegram_bot_token_masked
    ? `Saved token: ${data.telegram_bot_token_masked}`
    : '';
}

async function loadSettings() {
  flash('');
  const data = await TeleOpsAPI.get('settings');
  renderStatus(data);
  if (data.telegram_bot_token_set) {
    try {
      const test = await TeleOpsAPI.post('settings/telegram/test');
      renderStatus(data, test.bot);
    } catch (_) {
      statusEl.innerHTML = '<span class="badge pending">Token saved · not verified</span>';
    }
  }
}

document.getElementById('toggleToken').addEventListener('click', (e) => {
  const show = tokenInput.type === 'password';
  tokenInput.type = show ? 'text' : 'password';
  e.currentTarget.textContent = show ? 'Hide' : 'Show';
});

document.getElementById('botForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  flash('');
  const btn = document.getElementById('saveBtn');
  btn.disabled = true;
  try {
    const token = tokenInput.value.trim();
    if (!token) throw new Error('Paste your bot token first');
    const res = await TeleOpsAPI.patch('settings', { telegram_bot_token: token });
    tokenInput.value = '';
    flash(res.message || 'Saved', 'success');
    await loadSettings();
  } catch (err) {
    flash(err.message);
  } finally {
    btn.disabled = false;
  }
});

document.getElementById('clearBtn').addEventListener('click', async () => {
  if (!confirm('Clear the saved bot token? Reminders will fail until you add one again.')) return;
  try {
    const res = await TeleOpsAPI.patch('settings', { telegram_bot_token: '' });
    flash(res.message || 'Cleared', 'success');
    await loadSettings();
  } catch (err) {
    flash(err.message);
  }
});

document.getElementById('testBtn').addEventListener('click', async () => {
  flash('');
  const btn = document.getElementById('testBtn');
  btn.disabled = true;
  try {
    const res = await TeleOpsAPI.post('settings/telegram/test');
    const data = await TeleOpsAPI.get('settings');
    renderStatus(data, res.bot);
    flash(`${res.message}: @${res.bot.username || 'bot'}`, 'success');
  } catch (err) {
    flash(err.message);
  } finally {
    btn.disabled = false;
  }
});

loadSettings().catch((err) => flash(err.message));
</script>
