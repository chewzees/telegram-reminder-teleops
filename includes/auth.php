<?php

require_once __DIR__ . '/helpers.php';

function start_app_session(): void
{
    $cfg = app_config();
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    app_set_timezone();

    session_name($cfg['session_name']);
    session_set_cookie_params([
        'lifetime' => $cfg['session_lifetime'],
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function current_admin(): ?array
{
    start_app_session();
    if (empty($_SESSION['admin_id'])) {
        return null;
    }

    static $admin = null;
    if ($admin !== null) {
        return $admin;
    }

    $stmt = db()->prepare('SELECT id, username, email, created_at FROM admins WHERE id = ?');
    $stmt->execute([(int) $_SESSION['admin_id']]);
    $admin = $stmt->fetch() ?: null;
    if (!$admin) {
        unset($_SESSION['admin_id']);
    }
    return $admin ?: null;
}

function require_login_page(): array
{
    $admin = current_admin();
    if (!$admin) {
        header('Location: login.php');
        exit;
    }
    return $admin;
}

function require_api_auth(): array
{
    $admin = current_admin();
    if (!$admin) {
        json_error('Unauthorized', 401);
    }
    return $admin;
}

function login_admin(string $username, string $password): array
{
    $stmt = db()->prepare('SELECT * FROM admins WHERE username = ? LIMIT 1');
    $stmt->execute([$username]);
    $admin = $stmt->fetch();

    if (!$admin || !password_verify($password, $admin['password_hash'])) {
        throw new RuntimeException('Invalid username or password');
    }

    start_app_session();
    session_regenerate_id(true);
    $_SESSION['admin_id'] = (int) $admin['id'];
    $_SESSION['admin_username'] = $admin['username'];

    return [
        'id' => (int) $admin['id'],
        'username' => $admin['username'],
        'email' => $admin['email'],
    ];
}

function logout_admin(): void
{
    start_app_session();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'] ?? '', (bool) $params['secure'], (bool) $params['httponly']);
    }
    session_destroy();
}
