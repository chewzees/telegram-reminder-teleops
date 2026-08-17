<?php
require_once __DIR__ . '/includes/auth.php';
start_app_session();
if (current_admin()) {
    header('Location: dashboard.php');
} else {
    header('Location: login.php');
}
exit;
