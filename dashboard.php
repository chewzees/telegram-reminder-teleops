<?php
require_once __DIR__ . '/includes/layout.php';
$admin = require_login_page();
render_header('Dashboard', 'dashboard', $admin);
?>
  <header class="page-header">
    <div>
      <p class="eyebrow">Overview</p>
      <h1>Dashboard</h1>
      <p class="page-sub">Live status of reminders, recipients, and deliveries.</p>
    </div>
    <a class="btn primary" href="reminder-create.php">Create Reminder</a>
  </header>

  <div id="alert" class="alert error" hidden></div>

  <section class="stats-grid" id="stats">
    <div class="stat"><span>Total reminders</span><strong>—</strong></div>
    <div class="stat"><span>Pending</span><strong>—</strong></div>
    <div class="stat"><span>Sent</span><strong>—</strong></div>
    <div class="stat"><span>Failed</span><strong>—</strong></div>
    <div class="stat"><span>Partially sent</span><strong>—</strong></div>
    <div class="stat"><span>Recipients</span><strong>—</strong></div>
    <div class="stat"><span>Messages</span><strong>—</strong></div>
    <div class="stat"><span>Upcoming</span><strong>—</strong></div>
  </section>

  <section class="panel">
    <div class="page-header" style="margin-bottom:0.8rem">
      <h2>Upcoming reminders</h2>
      <a class="btn ghost small" href="reminders.php">View all</a>
    </div>
    <ul class="list-plain" id="upcoming"></ul>
  </section>
<?php render_footer(); ?>
<script>
(async () => {
  const alertEl = document.getElementById('alert');
  try {
    const [stats, recent] = await Promise.all([
      TeleOpsAPI.get('dashboard/stats'),
      TeleOpsAPI.get('dashboard/recent'),
    ]);
    const values = [
      stats.total_reminders, stats.pending, stats.sent, stats.failed,
      stats.partially_sent, stats.total_recipients, stats.total_messages, stats.upcoming,
    ];
    document.querySelectorAll('#stats .stat strong').forEach((el, i) => {
      el.textContent = values[i] ?? 0;
    });
    const list = document.getElementById('upcoming');
    if (!recent.length) {
      list.innerHTML = '<li class="empty">No pending reminders.</li>';
      return;
    }
    list.innerHTML = recent.map((r) => `
      <li>
        <a href="reminder-view.php?id=${r.id}">
          <div>
            <strong>${TeleOpsUI.escape(r.title)}</strong>
            <div class="page-sub">${TeleOpsUI.formatDate(r.scheduled_at)}</div>
          </div>
          ${TeleOpsUI.statusBadge(r.status)}
        </a>
      </li>
    `).join('');
  } catch (err) {
    alertEl.hidden = false;
    alertEl.textContent = err.message;
  }
})();
</script>
