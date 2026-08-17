<?php
/**
 * TeleOps scheduler — run every minute via Task Scheduler / cron:
 *   php C:\xampp\htdocs\telegram\cron\scheduler.php
 * Or hit: http://localhost/telegram/cron/scheduler.php?key=teleops-cron
 */

require_once dirname(__DIR__) . '/includes/dispatcher.php';

app_set_timezone();

$isCli = PHP_SAPI === 'cli';
if (!$isCli) {
    $key = $_GET['key'] ?? '';
    if ($key !== 'teleops-cron') {
        http_response_code(403);
        echo 'Forbidden';
        exit;
    }
}

$count = process_due_reminders();
$message = date('c') . " processed {$count} reminder(s)\n";

if ($isCli) {
    echo $message;
} else {
    header('Content-Type: text/plain; charset=utf-8');
    echo $message;
}
