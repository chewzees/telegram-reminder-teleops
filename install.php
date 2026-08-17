<?php
/**
 * One-time installer: creates tables and default admin in the configured database.
 * Open /install.php once, then delete this file.
 *
 * Shared hosting tip: create an empty MySQL database in cPanel first,
 * then put that exact database name / user / password in config/config.php.
 */

$config = require __DIR__ . '/config/config.php';
$cfg = $config['db'];
$messages = [];
$ok = false;

function run_schema(PDO $pdo, string $schemaFile): void
{
    $sql = file_get_contents($schemaFile);
    // Remove CREATE DATABASE / USE — we already selected the DB
    $sql = preg_replace('/CREATE DATABASE.*?;/is', '', $sql);
    $sql = preg_replace('/USE\s+[`\w]+\s*;/i', '', $sql);

    foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
        if ($statement === '' || str_starts_with($statement, '--')) {
            continue;
        }
        $pdo->exec($statement);
    }
}

try {
    $dbName = $cfg['name'];
    $safeName = str_replace('`', '``', $dbName);

    // Try creating the DB (works on XAMPP). On shared hosting this often fails — that's OK.
    try {
        $dsnServer = sprintf('mysql:host=%s;port=%d;charset=%s', $cfg['host'], $cfg['port'], $cfg['charset']);
        $pdoServer = new PDO($dsnServer, $cfg['user'], $cfg['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        $pdoServer->exec('CREATE DATABASE IF NOT EXISTS `' . $safeName . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $messages[] = 'Database check: `' . $dbName . '`';
    } catch (Throwable $e) {
        $messages[] = 'Could not auto-create database (normal on shared hosting). Using existing DB from config.';
    }

    // Connect to the target database and create tables
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        $cfg['host'],
        $cfg['port'],
        $dbName,
        $cfg['charset']
    );
    $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);

    run_schema($pdo, __DIR__ . '/sql/schema.sql');

    // Ensure default admin exists / password is admin123
    $hash = password_hash('admin123', PASSWORD_DEFAULT);
    $stmt = $pdo->prepare('SELECT id FROM admins WHERE username = ?');
    $stmt->execute(['admin']);
    if ($stmt->fetch()) {
        $pdo->prepare('UPDATE admins SET password_hash = ?, email = ? WHERE username = ?')
            ->execute([$hash, 'admin@teleops.local', 'admin']);
    } else {
        $pdo->prepare('INSERT INTO admins (username, email, password_hash) VALUES (?, ?, ?)')
            ->execute(['admin', 'admin@teleops.local', $hash]);
    }

    $uploadDir = $config['upload_dir'];
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0775, true);
    }

    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $ok = true;
    $messages[] = 'Tables ready: ' . implode(', ', $tables);
    $messages[] = 'Default login: admin / admin123';
    $messages[] = 'Open Bot Settings after login to paste your Telegram bot token.';
    $messages[] = 'Delete install.php after setup.';
} catch (Throwable $e) {
    $messages[] = 'Install failed: ' . $e->getMessage();
    $messages[] = 'Check config/config.php db host, name, user, and password.';
    $messages[] = 'On cPanel, create the MySQL database first, then use the full name (often like account_dbname).';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>TeleOps Install</title>
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="auth-body">
  <main class="auth-card" style="width:min(520px,100%)">
    <p class="brand">TeleOps</p>
    <h1>Installer</h1>
    <p class="auth-hint">Database: <code><?= htmlspecialchars($cfg['name']) ?></code> @ <?= htmlspecialchars($cfg['host']) ?></p>
    <?php foreach ($messages as $m): ?>
      <p class="<?= $ok ? 'ok-text' : 'error-text' ?>"><?= htmlspecialchars($m) ?></p>
    <?php endforeach; ?>
    <?php if ($ok): ?>
      <a class="btn primary" href="login.php">Open login</a>
    <?php else: ?>
      <a class="btn ghost" href="install.php">Try again</a>
    <?php endif; ?>
  </main>
</body>
</html>
