<?php
require_once __DIR__ . '/includes/layout.php';
$admin = require_login_page();
render_header('Reminders', 'reminders', $admin);
?>
  <header class="page-header">
    <div>
      <p class="eyebrow">Campaigns</p>
      <h1>Reminders</h1>
      <p class="page-sub">Search, filter, send, and manage scheduled reminders.</p>
    </div>
    <a class="btn primary" href="reminder-create.php">Create Reminder</a>
  </header>

  <div id="alert" class="alert" hidden></div>

  <section class="panel">
    <div class="toolbar">
      <input id="search" placeholder="Search by title">
      <select id="status">
        <option value="all">All statuses</option>
        <option value="pending">Pending</option>
        <option value="sent">Sent</option>
        <option value="failed">Failed</option>
        <option value="partially_sent">Partially sent</option>
      </select>
    </div>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Title</th>
            <th>Scheduled</th>
            <th>Status</th>
            <th>Repeat</th>
            <th>Messages</th>
            <th>Recipients</th>
            <th></th>
          </tr>
        </thead>
        <tbody id="rows"></tbody>
      </table>
    </div>
  </section>
<?php render_footer(); ?>
<script>
const alertEl = document.getElementById('alert');
const rowsEl = document.getElementById('rows');

function flash(msg, type = 'error') {
  alertEl.hidden = !msg;
  alertEl.className = `alert ${type}`;
  alertEl.textContent = msg || '';
}

function repeatLabel(r) {
  if (!r.repeat_enabled) return '—';
  const unit = { minutes: 'm', hours: 'h', days: 'd' }[r.repeat_unit] || r.repeat_unit;
  return `↻ every ${r.repeat_interval}${unit}`;
}

async function load() {
  const q = document.getElementById('search').value.trim();
  const status = document.getElementById('status').value;
  const params = new URLSearchParams();
  if (q) params.set('q', q);
  if (status) params.set('status', status);
  const data = await TeleOpsAPI.get('reminders?' + params.toString());
  if (!data.length) {
    rowsEl.innerHTML = '<tr><td colspan="7" class="empty">No reminders found.</td></tr>';
    return;
  }
  rowsEl.innerHTML = data.map((r) => `
    <tr>
      <td><strong>${TeleOpsUI.escape(r.title)}</strong></td>
      <td>${TeleOpsUI.formatDate(r.scheduled_at)}</td>
      <td>${TeleOpsUI.statusBadge(r.status)}</td>
      <td>${TeleOpsUI.escape(repeatLabel(r))}</td>
      <td>${r.message_count}</td>
      <td>${r.recipient_count}</td>
      <td class="row-actions">
        <button class="btn ghost small" data-send="${r.id}">Send now</button>
        <a class="btn ghost small" href="reminder-view.php?id=${r.id}">Open</a>
        <button class="btn danger small" data-del="${r.id}">Delete</button>
      </td>
    </tr>
  `).join('');
}

document.getElementById('search').addEventListener('input', () => load().catch((e) => flash(e.message)));
document.getElementById('status').addEventListener('change', () => load().catch((e) => flash(e.message)));

rowsEl.addEventListener('click', async (e) => {
  const send = e.target.closest('[data-send]');
  const del = e.target.closest('[data-del]');
  if (send) {
    try {
      const res = await TeleOpsAPI.post(`reminders/${send.dataset.send}/send`);
      flash(res.message || 'Sending reminder...', 'info');
      setTimeout(() => load().catch(() => {}), 1500);
    } catch (err) {
      flash(err.message);
    }
  }
  if (del) {
    if (!confirm('Delete this reminder? This cannot be undone.')) return;
    try {
      await TeleOpsAPI.del(`reminders/${del.dataset.del}`);
      await load();
    } catch (err) {
      flash(err.message);
    }
  }
});

load().catch((e) => flash(e.message));
</script>
