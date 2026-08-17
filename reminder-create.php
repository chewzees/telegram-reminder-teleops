<?php
require_once __DIR__ . '/includes/layout.php';
$admin = require_login_page();
render_header('Create Reminder', 'reminders', $admin);
?>
  <header class="page-header">
    <div>
      <p class="eyebrow">Compose</p>
      <h1>Create Reminder</h1>
      <p class="page-sub">Title, schedule, message sequence, and recipients.</p>
    </div>
  </header>

  <div id="alert" class="alert error" hidden></div>

  <form class="create-form" id="createForm">
    <section class="panel">
      <h2>Basics</h2>
      <div class="grid-2">
        <label>Title <input name="title" id="title" required></label>
        <label>
          First scheduled send
          <div class="password-row">
            <div class="calendar-field">
              <input type="datetime-local" name="scheduled_at" id="scheduled_at" required>
            </div>
            <button type="button" class="btn ghost" id="startNow">Start now</button>
          </div>
        </label>
      </div>
      <div class="grid-2" style="margin-top:0.9rem">
        <label class="tick" for="repeat_enabled">
          <input type="checkbox" id="repeat_enabled">
          <span class="tick-box" aria-hidden="true"></span>
          <span class="tick-text">Repeat</span>
        </label>
        <div class="password-row" id="repeatFields" hidden>
          <input type="number" min="1" value="2" id="repeat_interval">
          <select id="repeat_unit">
            <option value="minutes">Minutes</option>
            <option value="hours" selected>Hours</option>
            <option value="days">Days</option>
          </select>
        </div>
      </div>
    </section>

    <section class="panel">
      <div class="page-header" style="margin-bottom:0.8rem">
        <h2>Messages</h2>
        <button type="button" class="btn ghost small" id="addMessage">Add message</button>
      </div>
      <div id="messages"></div>
    </section>

    <section class="panel">
      <h2>Recipients</h2>
      <div class="recipient-checks" id="recipients"></div>
    </section>

    <div class="row-actions">
      <a class="btn ghost" href="reminders.php">Cancel</a>
      <button class="btn primary" type="submit" id="submitBtn">Create reminder</button>
    </div>
  </form>
<?php render_footer(); ?>
<script>
const MESSAGE_TYPES = ['text', 'photo', 'video', 'document', 'voice', 'location'];
const messagesEl = document.getElementById('messages');
const recipientsEl = document.getElementById('recipients');
const alertEl = document.getElementById('alert');
let messages = [];

function uid() { return crypto.randomUUID ? crypto.randomUUID() : String(Date.now() + Math.random()); }

function blankMessage(order = 1) {
  return {
    key: uid(),
    message_type: 'text',
    content: '',
    file_path: '',
    file_name: '',
    caption: '',
    latitude: '',
    longitude: '',
    delay_seconds: order === 1 ? 0 : 30,
  };
}

function showError(msg) {
  alertEl.hidden = !msg;
  alertEl.textContent = msg || '';
}

function renderMessages() {
  messagesEl.innerHTML = messages.map((m, i) => {
    const media = ['photo', 'video', 'document', 'voice'].includes(m.message_type);
    const loc = m.message_type === 'location';
    const text = m.message_type === 'text';
    return `
      <div class="message-block" data-key="${m.key}">
        <header>
          <strong>Message ${i + 1}</strong>
          <button type="button" class="btn danger small" data-remove="${m.key}" ${messages.length === 1 ? 'disabled' : ''}>Remove</button>
        </header>
        <div class="grid-2">
          <label>Type
            <select data-field="message_type">
              ${MESSAGE_TYPES.map((t) => `<option value="${t}" ${m.message_type === t ? 'selected' : ''}>${t}</option>`).join('')}
            </select>
          </label>
          <label>Delay (seconds)
            <input type="number" min="0" data-field="delay_seconds" value="${m.delay_seconds}" ${i === 0 ? 'disabled' : ''}>
          </label>
          ${text ? `<label style="grid-column:1/-1">Content <textarea data-field="content">${TeleOpsUI.escape(m.content)}</textarea></label>` : ''}
          ${media ? `
            <label>File
              <input type="file" data-upload>
              <small>${m.file_name ? TeleOpsUI.escape(m.file_name) : (m.file_path || 'No file')}</small>
            </label>
            <label>Caption <input data-field="caption" value="${TeleOpsUI.escape(m.caption)}"></label>
          ` : ''}
          ${loc ? `
            <label>Latitude <input data-field="latitude" value="${TeleOpsUI.escape(m.latitude)}"></label>
            <label>Longitude <input data-field="longitude" value="${TeleOpsUI.escape(m.longitude)}"></label>
          ` : ''}
        </div>
      </div>
    `;
  }).join('');
  if (window.TeleOpsControls) TeleOpsControls.enhanceAll(messagesEl);
}

function updateMessage(key, patch) {
  messages = messages.map((m) => m.key === key ? { ...m, ...patch } : m);
  renderMessages();
}

const scheduledAt = document.getElementById('scheduled_at');
scheduledAt.value = TeleOpsUI.toLocalInputValue();
scheduledAt.dispatchEvent(new Event('input', { bubbles: true }));
scheduledAt.dispatchEvent(new Event('change', { bubbles: true }));
if (window.TeleOpsControls) TeleOpsControls.enhanceAll(document.getElementById('createForm'));
document.getElementById('startNow').addEventListener('click', () => {
  const el = document.getElementById('scheduled_at');
  el.value = TeleOpsUI.toLocalInputValue();
  el.dispatchEvent(new Event('input', { bubbles: true }));
  el.dispatchEvent(new Event('change', { bubbles: true }));
});
document.getElementById('repeat_enabled').addEventListener('change', (e) => {
  document.getElementById('repeatFields').hidden = !e.target.checked;
  if (e.target.checked && !document.getElementById('scheduled_at').value) {
    const el = document.getElementById('scheduled_at');
    el.value = TeleOpsUI.toLocalInputValue();
    el.dispatchEvent(new Event('input', { bubbles: true }));
    el.dispatchEvent(new Event('change', { bubbles: true }));
  }
});

document.getElementById('addMessage').addEventListener('click', () => {
  messages.push(blankMessage(messages.length + 1));
  renderMessages();
});

messagesEl.addEventListener('click', (e) => {
  const btn = e.target.closest('[data-remove]');
  if (!btn) return;
  messages = messages.filter((m) => m.key !== btn.dataset.remove).map((m, i) => ({
    ...m,
    delay_seconds: i === 0 ? 0 : m.delay_seconds,
  }));
  renderMessages();
});

messagesEl.addEventListener('change', async (e) => {
  const block = e.target.closest('.message-block');
  if (!block) return;
  const key = block.dataset.key;
  if (e.target.matches('[data-field]')) {
    updateMessage(key, { [e.target.dataset.field]: e.target.value });
  }
  if (e.target.matches('[data-upload]')) {
    const file = e.target.files?.[0];
    if (!file) return;
    try {
      const uploaded = await TeleOpsAPI.upload(file);
      updateMessage(key, {
        file_path: uploaded.file_path,
        file_name: uploaded.original_name,
      });
    } catch (err) {
      showError(err.message);
    }
  }
});

messagesEl.addEventListener('input', (e) => {
  const block = e.target.closest('.message-block');
  if (!block || !e.target.matches('[data-field]')) return;
  const key = block.dataset.key;
  const msg = messages.find((m) => m.key === key);
  if (msg) msg[e.target.dataset.field] = e.target.value;
});

async function loadRecipients() {
  const data = await TeleOpsAPI.get('recipients');
  if (!data.length) {
    recipientsEl.innerHTML = '<p class="empty">No recipients yet. Add some first.</p>';
    return;
  }
  recipientsEl.innerHTML = data.map((r) => `
    <label class="tick">
      <input type="checkbox" name="recipient_ids" value="${r.id}">
      <span class="tick-box" aria-hidden="true"></span>
      <span class="tick-text"><strong>${TeleOpsUI.escape(r.name)}</strong> · <code>${TeleOpsUI.escape(r.chat_id)}</code></span>
    </label>
  `).join('');
}

document.getElementById('createForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  showError('');
  const btn = document.getElementById('submitBtn');
  btn.disabled = true;
  try {
    const selected = [...document.querySelectorAll('input[name="recipient_ids"]:checked')].map((el) => Number(el.value));
    if (!selected.length) throw new Error('Select at least one recipient');
    if (!messages.length) throw new Error('Add at least one message');

    const payload = {
      title: document.getElementById('title').value.trim(),
      scheduled_at: new Date(document.getElementById('scheduled_at').value).toISOString(),
      repeat_enabled: document.getElementById('repeat_enabled').checked,
      repeat_interval: Number(document.getElementById('repeat_interval').value),
      repeat_unit: document.getElementById('repeat_unit').value,
      recipient_ids: selected,
      messages: messages.map((m, i) => ({
        message_type: m.message_type,
        content: m.content,
        file_path: m.file_path || null,
        caption: m.caption || null,
        latitude: m.latitude === '' ? null : Number(m.latitude),
        longitude: m.longitude === '' ? null : Number(m.longitude),
        sequence_order: i + 1,
        delay_seconds: i === 0 ? 0 : Number(m.delay_seconds) || 0,
      })),
    };
    const created = await TeleOpsAPI.post('reminders', payload);
    window.location.href = `reminder-view.php?id=${created.id}`;
  } catch (err) {
    showError(err.message);
  } finally {
    btn.disabled = false;
  }
});

messages = [blankMessage(1)];
renderMessages();
loadRecipients().catch((err) => showError(err.message));
</script>
