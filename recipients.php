<?php
require_once __DIR__ . '/includes/layout.php';
$admin = require_login_page();
render_header('Recipients', 'recipients', $admin);
?>
  <header class="page-header">
    <div>
      <p class="eyebrow">Contacts</p>
      <h1>Recipients</h1>
      <p class="page-sub">Telegram users who receive reminder sequences.</p>
    </div>
  </header>

  <div id="alert" class="alert error" hidden></div>

  <section class="panel">
    <h2>Add Recipient</h2>
    <form id="addForm" class="grid-2">
      <label>Name <input name="name" required></label>
      <label>Telegram chat ID <input name="chat_id" required></label>
      <label style="grid-column:1/-1">Notes <textarea name="notes" rows="2"></textarea></label>
      <div style="grid-column:1/-1">
        <button class="btn primary" type="submit">Save recipient</button>
      </div>
    </form>
  </section>

  <section class="panel">
    <div class="toolbar">
      <input id="search" placeholder="Search name or chat ID">
    </div>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Name</th>
            <th>Chat ID</th>
            <th>Notes</th>
            <th>Added</th>
            <th></th>
          </tr>
        </thead>
        <tbody id="rows"></tbody>
      </table>
    </div>
  </section>

  <dialog id="editDialog" class="panel" style="border:none;max-width:480px;width:calc(100% - 2rem)">
    <h2>Edit recipient</h2>
    <form id="editForm" class="create-form" style="margin-top:1rem">
      <input type="hidden" name="id">
      <label>Name <input name="name" required></label>
      <label>Chat ID <input name="chat_id" required></label>
      <label>Notes <textarea name="notes" rows="2"></textarea></label>
      <div class="row-actions">
        <button type="button" class="btn ghost" id="cancelEdit">Cancel</button>
        <button type="submit" class="btn primary">Update</button>
      </div>
    </form>
  </dialog>
<?php render_footer(); ?>
<script>
const alertEl = document.getElementById('alert');
const rowsEl = document.getElementById('rows');
const dialog = document.getElementById('editDialog');

function showError(msg) {
  alertEl.hidden = !msg;
  alertEl.textContent = msg || '';
  alertEl.className = 'alert error';
}

async function loadRecipients() {
  const q = document.getElementById('search').value.trim();
  const data = await TeleOpsAPI.get('recipients' + (q ? `?q=${encodeURIComponent(q)}` : ''));
  if (!data.length) {
    rowsEl.innerHTML = '<tr><td colspan="5" class="empty">No recipients yet.</td></tr>';
    return;
  }
  rowsEl.innerHTML = data.map((r) => `
    <tr>
      <td><strong>${TeleOpsUI.escape(r.name)}</strong></td>
      <td><code>${TeleOpsUI.escape(r.chat_id)}</code></td>
      <td>${TeleOpsUI.escape(r.notes || '—')}</td>
      <td>${TeleOpsUI.formatDate(r.created_at)}</td>
      <td class="row-actions">
        <button class="btn ghost small" data-edit='${JSON.stringify(r).replace(/'/g, "&#39;")}'>Edit</button>
        <button class="btn danger small" data-del="${r.id}">Delete</button>
      </td>
    </tr>
  `).join('');
}

document.getElementById('addForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  showError('');
  const fd = new FormData(e.target);
  try {
    await TeleOpsAPI.post('recipients', {
      name: fd.get('name'),
      chat_id: fd.get('chat_id'),
      notes: fd.get('notes'),
    });
    e.target.reset();
    await loadRecipients();
  } catch (err) {
    showError(err.message);
  }
});

document.getElementById('search').addEventListener('input', () => {
  loadRecipients().catch((err) => showError(err.message));
});

rowsEl.addEventListener('click', async (e) => {
  const del = e.target.closest('[data-del]');
  const edit = e.target.closest('[data-edit]');
  if (del) {
    if (!confirm('Delete this recipient permanently?')) return;
    try {
      await TeleOpsAPI.del(`recipients/${del.dataset.del}`);
      await loadRecipients();
    } catch (err) {
      showError(err.message);
    }
  }
  if (edit) {
    const r = JSON.parse(edit.getAttribute('data-edit'));
    const form = document.getElementById('editForm');
    form.id.value = r.id;
    form.name.value = r.name;
    form.chat_id.value = r.chat_id;
    form.notes.value = r.notes || '';
    dialog.showModal();
  }
});

document.getElementById('cancelEdit').addEventListener('click', () => dialog.close());
document.getElementById('editForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const fd = new FormData(e.target);
  try {
    await TeleOpsAPI.patch(`recipients/${fd.get('id')}`, {
      name: fd.get('name'),
      chat_id: fd.get('chat_id'),
      notes: fd.get('notes'),
    });
    dialog.close();
    await loadRecipients();
  } catch (err) {
    showError(err.message);
  }
});

loadRecipients().catch((err) => showError(err.message));
</script>
