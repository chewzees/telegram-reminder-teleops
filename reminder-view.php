<?php
require_once __DIR__ . '/includes/layout.php';
$admin = require_login_page();
$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($id < 1) {
    header('Location: reminders.php');
    exit;
}
render_header('Reminder Detail', 'reminders', $admin);
?>
  <header class="page-header">
    <div>
      <p class="eyebrow">Detail</p>
      <h1 id="title">Reminder</h1>
      <div class="meta-row" id="meta"></div>
    </div>
    <div class="row-actions">
      <button class="btn primary" id="sendNow">Send Now</button>
      <button class="btn danger" id="deleteBtn">Delete</button>
    </div>
  </header>

  <div id="alert" class="alert" hidden></div>

  <div class="tabs">
    <button class="tab-btn active" data-tab="messages">Messages</button>
    <button class="tab-btn" data-tab="recipients">Recipients</button>
    <button class="tab-btn" data-tab="logs">Delivery Logs</button>
  </div>

  <section class="panel tab-panel active" id="tab-messages">
    <div class="page-header" style="margin-bottom:0.8rem">
      <h2>Message sequence</h2>
      <button type="button" class="btn ghost small" id="addMessageBtn">Add Message</button>
    </div>
    <div id="messagesList"></div>
  </section>

  <section class="panel tab-panel" id="tab-recipients">
    <div class="page-header" style="margin-bottom:0.8rem">
      <h2>Assigned recipients</h2>
      <button type="button" class="btn ghost small" id="addRecipientBtn">Add Recipient</button>
    </div>
    <div id="recipientsList"></div>
  </section>

  <section class="panel tab-panel" id="tab-logs">
    <h2>Delivery logs</h2>
    <div class="table-wrap" style="margin-top:0.8rem">
      <table>
        <thead>
          <tr>
            <th>When</th>
            <th>Seq</th>
            <th>Recipient</th>
            <th>Status</th>
            <th>Error</th>
          </tr>
        </thead>
        <tbody id="logsList"></tbody>
      </table>
    </div>
  </section>

  <dialog id="msgDialog" class="panel" style="border:none;max-width:520px;width:calc(100% - 2rem)">
    <h2>Add message</h2>
    <form id="msgForm" class="create-form" style="margin-top:1rem">
      <label>Type
        <select name="message_type" id="msgType">
          <option value="text">text</option>
          <option value="photo">photo</option>
          <option value="video">video</option>
          <option value="document">document</option>
          <option value="voice">voice</option>
          <option value="location">location</option>
        </select>
      </label>
      <label>Delay seconds <input type="number" name="delay_seconds" value="30" min="0"></label>
      <label id="contentField">Content <textarea name="content"></textarea></label>
      <label id="fileField" hidden>File <input type="file" id="msgFile"></label>
      <label id="captionField" hidden>Caption <input name="caption"></label>
      <div class="grid-2" id="locFields" hidden>
        <label>Latitude <input name="latitude"></label>
        <label>Longitude <input name="longitude"></label>
      </div>
      <input type="hidden" name="file_path" id="msgFilePath">
      <div class="row-actions">
        <button type="button" class="btn ghost" id="cancelMsg">Cancel</button>
        <button type="submit" class="btn primary">Save</button>
      </div>
    </form>
  </dialog>

  <dialog id="recDialog" class="panel" style="border:none;max-width:480px;width:calc(100% - 2rem)">
    <h2>Add recipient</h2>
    <form id="recForm" class="create-form" style="margin-top:1rem">
      <div class="recipient-checks" id="availableRecipients"></div>
      <div class="row-actions">
        <button type="button" class="btn ghost" id="cancelRec">Cancel</button>
        <button type="submit" class="btn primary">Assign</button>
      </div>
    </form>
  </dialog>
<?php render_footer(); ?>
<script>
const reminderId = <?= (int) $id ?>;
const alertEl = document.getElementById('alert');
let reminder = null;
let assignedIds = new Set();

function flash(msg, type = 'error') {
  alertEl.hidden = !msg;
  alertEl.className = `alert ${type}`;
  alertEl.textContent = msg || '';
}

document.querySelectorAll('.tab-btn').forEach((btn) => {
  btn.addEventListener('click', () => {
    document.querySelectorAll('.tab-btn').forEach((b) => b.classList.remove('active'));
    document.querySelectorAll('.tab-panel').forEach((p) => p.classList.remove('active'));
    btn.classList.add('active');
    document.getElementById('tab-' + btn.dataset.tab).classList.add('active');
  });
});

function repeatText(r) {
  if (!r.repeat_enabled) return 'One-time';
  return `Every ${r.repeat_interval} ${r.repeat_unit}`;
}

async function loadReminder() {
  reminder = await TeleOpsAPI.get(`reminders/${reminderId}`);
  document.getElementById('title').textContent = reminder.title;
  document.getElementById('meta').innerHTML = `
    <span>${TeleOpsUI.formatDate(reminder.scheduled_at)}</span>
    ${TeleOpsUI.statusBadge(reminder.status)}
    <span>${TeleOpsUI.escape(repeatText(reminder))}</span>
  `;
}

async function loadMessages() {
  const rows = await TeleOpsAPI.get(`reminders/${reminderId}/messages`);
  const el = document.getElementById('messagesList');
  if (!rows.length) {
    el.innerHTML = '<p class="empty">No messages.</p>';
    return;
  }
  el.innerHTML = rows.map((m) => `
    <div class="message-block">
      <header>
        <strong>#${m.sequence_order} · ${TeleOpsUI.escape(m.message_type)}</strong>
        <button class="btn danger small" data-del-msg="${m.id}">Delete</button>
      </header>
      <div class="page-sub">Delay: ${m.delay_seconds}s</div>
      <p style="margin-top:0.45rem">${TeleOpsUI.escape(m.content || m.caption || m.file_path || (m.latitude != null ? `${m.latitude}, ${m.longitude}` : '—'))}</p>
    </div>
  `).join('');
}

async function loadRecipients() {
  const rows = await TeleOpsAPI.get(`reminders/${reminderId}/recipients`);
  assignedIds = new Set(rows.map((r) => r.id));
  const el = document.getElementById('recipientsList');
  if (!rows.length) {
    el.innerHTML = '<p class="empty">No recipients assigned.</p>';
    return;
  }
  el.innerHTML = `
    <div class="table-wrap"><table>
      <thead><tr><th>Name</th><th>Chat ID</th><th></th></tr></thead>
      <tbody>
        ${rows.map((r) => `
          <tr>
            <td>${TeleOpsUI.escape(r.name)}</td>
            <td><code>${TeleOpsUI.escape(r.chat_id)}</code></td>
            <td><button class="btn danger small" data-del-rec="${r.id}">Remove</button></td>
          </tr>
        `).join('')}
      </tbody>
    </table></div>
  `;
}

async function loadLogs() {
  const rows = await TeleOpsAPI.get(`reminders/${reminderId}/logs`);
  const el = document.getElementById('logsList');
  if (!rows.length) {
    el.innerHTML = '<tr><td colspan="5" class="empty">No delivery attempts yet.</td></tr>';
    return;
  }
  el.innerHTML = rows.map((l) => `
    <tr>
      <td>${TeleOpsUI.formatDate(l.created_at)}</td>
      <td>${l.message_sequence ?? '—'}</td>
      <td>${TeleOpsUI.escape(l.recipient_name || '—')}</td>
      <td>${TeleOpsUI.statusBadge(l.status)}</td>
      <td>${TeleOpsUI.escape(l.error_message || '—')}</td>
    </tr>
  `).join('');
}

document.getElementById('sendNow').addEventListener('click', async () => {
  try {
    const res = await TeleOpsAPI.post(`reminders/${reminderId}/send`);
    flash(res.message || 'Sending reminder...', 'info');
    setTimeout(async () => {
      await loadReminder();
      await loadLogs();
    }, 1500);
  } catch (err) {
    flash(err.message);
  }
});

document.getElementById('deleteBtn').addEventListener('click', async () => {
  if (!confirm('Delete this reminder? This cannot be undone.')) return;
  try {
    await TeleOpsAPI.del(`reminders/${reminderId}`);
    window.location.href = 'reminders.php';
  } catch (err) {
    flash(err.message);
  }
});

document.getElementById('messagesList').addEventListener('click', async (e) => {
  const btn = e.target.closest('[data-del-msg]');
  if (!btn) return;
  if (!confirm('Delete this message?')) return;
  try {
    await TeleOpsAPI.del(`reminders/${reminderId}/messages/${btn.dataset.delMsg}`);
    await loadMessages();
  } catch (err) {
    flash(err.message);
  }
});

document.getElementById('recipientsList').addEventListener('click', async (e) => {
  const btn = e.target.closest('[data-del-rec]');
  if (!btn) return;
  try {
    await TeleOpsAPI.del(`reminders/${reminderId}/recipients/${btn.dataset.delRec}`);
    await loadRecipients();
  } catch (err) {
    flash(err.message);
  }
});

const msgDialog = document.getElementById('msgDialog');
const recDialog = document.getElementById('recDialog');
let uploadedPath = '';

function syncMsgFields() {
  const type = document.getElementById('msgType').value;
  const media = ['photo', 'video', 'document', 'voice'].includes(type);
  document.getElementById('contentField').hidden = type !== 'text';
  document.getElementById('fileField').hidden = !media;
  document.getElementById('captionField').hidden = !['photo', 'video', 'document'].includes(type);
  document.getElementById('locFields').hidden = type !== 'location';
}

document.getElementById('msgType').addEventListener('change', syncMsgFields);
document.getElementById('addMessageBtn').addEventListener('click', () => {
  document.getElementById('msgForm').reset();
  uploadedPath = '';
  document.getElementById('msgFilePath').value = '';
  syncMsgFields();
  msgDialog.showModal();
});
document.getElementById('cancelMsg').addEventListener('click', () => msgDialog.close());
document.getElementById('msgFile').addEventListener('change', async (e) => {
  const file = e.target.files?.[0];
  if (!file) return;
  try {
    const up = await TeleOpsAPI.upload(file);
    uploadedPath = up.file_path;
    document.getElementById('msgFilePath').value = up.file_path;
  } catch (err) {
    flash(err.message);
  }
});
document.getElementById('msgForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const fd = new FormData(e.target);
  try {
    await TeleOpsAPI.post(`reminders/${reminderId}/messages`, {
      message_type: fd.get('message_type'),
      content: fd.get('content') || null,
      file_path: fd.get('file_path') || uploadedPath || null,
      caption: fd.get('caption') || null,
      latitude: fd.get('latitude') || null,
      longitude: fd.get('longitude') || null,
      delay_seconds: Number(fd.get('delay_seconds') || 0),
    });
    msgDialog.close();
    await loadMessages();
  } catch (err) {
    flash(err.message);
  }
});

document.getElementById('addRecipientBtn').addEventListener('click', async () => {
  try {
    const all = await TeleOpsAPI.get('recipients');
    const available = all.filter((r) => !assignedIds.has(r.id));
    const box = document.getElementById('availableRecipients');
    if (!available.length) {
      box.innerHTML = '<p class="empty">All recipients are already assigned.</p>';
    } else {
      box.innerHTML = available.map((r) => `
        <label class="tick">
          <input type="checkbox" name="ids" value="${r.id}">
          <span class="tick-box" aria-hidden="true"></span>
          <span class="tick-text">${TeleOpsUI.escape(r.name)} · ${TeleOpsUI.escape(r.chat_id)}</span>
        </label>
      `).join('');
    }
    recDialog.showModal();
  } catch (err) {
    flash(err.message);
  }
});
document.getElementById('cancelRec').addEventListener('click', () => recDialog.close());
document.getElementById('recForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const ids = [...e.target.querySelectorAll('input[name="ids"]:checked')].map((el) => Number(el.value));
  if (!ids.length) return;
  try {
    await TeleOpsAPI.post(`reminders/${reminderId}/recipients`, { recipient_ids: ids });
    recDialog.close();
    await loadRecipients();
  } catch (err) {
    flash(err.message);
  }
});

(async () => {
  try {
    await loadReminder();
    await Promise.all([loadMessages(), loadRecipients(), loadLogs()]);
  } catch (err) {
    flash(err.message);
  }
})();
</script>
