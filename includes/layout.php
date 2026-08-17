<?php
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/dispatcher.php';

app_set_timezone();
start_app_session();
maybe_run_scheduler();

function render_header(string $title, string $active = '', ?array $admin = null): void
{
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
  <title><?= e($title) ?> · TeleOps</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,400;0,9..40,500;0,9..40,600;0,9..40,700;1,9..40,400&family=Instrument+Serif:ital@0;1&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<?php if ($admin): ?>
<div class="app-shell">
  <aside class="sidebar">
    <div class="sidebar-brand">
      <span class="logo-mark">T</span>
      <div>
        <strong>TeleOps</strong>
        <small>Reminder ops</small>
      </div>
    </div>
    <nav class="side-nav">
      <a href="dashboard.php" class="<?= $active === 'dashboard' ? 'active' : '' ?>">Dashboard</a>
      <a href="reminders.php" class="<?= $active === 'reminders' ? 'active' : '' ?>">Reminders</a>
      <a href="recipients.php" class="<?= $active === 'recipients' ? 'active' : '' ?>">Recipients</a>
      <a href="settings.php" class="<?= $active === 'settings' ? 'active' : '' ?>">Bot Settings</a>
    </nav>
    <div class="sidebar-foot">
      <div class="admin-chip">
        <strong><?= e($admin['username']) ?></strong>
        <span>Admin</span>
      </div>
      <div class="sidebar-actions">
        <button type="button" class="btn ghost theme-toggle" data-theme-toggle aria-label="Toggle theme">Theme</button>
        <a class="btn ghost" href="logout.php">Logout</a>
      </div>
    </div>
  </aside>
  <div class="main-wrap">
<?php else: ?>
<?php endif;
}

function render_footer(bool $withShell = true): void
{
    if ($withShell) {
        echo '</div></div>';
    }
    ?>
  <script src="assets/js/api.js"></script>
  <script src="assets/js/app.js"></script>
  <script src="assets/js/controls.js"></script>
</body>
</html>
<?php
}
