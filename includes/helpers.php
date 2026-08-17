<?php

function app_config(): array
{
    static $config = null;
    if ($config === null) {
        $config = require dirname(__DIR__) . '/config/config.php';
    }
    return $config;
}

function app_set_timezone(): void
{
    $tz = app_config()['timezone'] ?? 'UTC';
    date_default_timezone_set($tz);
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $cfg = app_config()['db'];
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        $cfg['host'],
        $cfg['port'],
        $cfg['name'],
        $cfg['charset']
    );

    $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $pdo;
}

function json_response($data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function json_error(string $message, int $status = 400): void
{
    json_response(['error' => $message], $status);
}

function read_json_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || $raw === '') {
        return [];
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function request_method(): string
{
    return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
}

function bool_val($value): bool
{
    return filter_var($value, FILTER_VALIDATE_BOOLEAN) || $value === 1 || $value === '1';
}

function format_datetime(?string $value): ?string
{
    if ($value === null || $value === '') {
        return null;
    }
    try {
        return (new DateTimeImmutable($value))->format('Y-m-d H:i:s');
    } catch (Exception $e) {
        return null;
    }
}

function to_iso(?string $value): ?string
{
    if ($value === null || $value === '') {
        return null;
    }
    try {
        return (new DateTimeImmutable($value))->format(DateTimeInterface::ATOM);
    } catch (Exception $e) {
        return $value;
    }
}

function enrich_reminder(array $row): array
{
    $pdo = db();

    $msg = $pdo->prepare('SELECT COUNT(*) FROM reminder_messages WHERE reminder_id = ?');
    $msg->execute([(int) $row['id']]);
    $messageCount = (int) $msg->fetchColumn();

    $rec = $pdo->prepare('SELECT COUNT(*) FROM reminder_recipients WHERE reminder_id = ?');
    $rec->execute([(int) $row['id']]);
    $recipientCount = (int) $rec->fetchColumn();

    $row['repeat_enabled'] = (bool) ((int) $row['repeat_enabled']);
    $row['message_count'] = $messageCount;
    $row['recipient_count'] = $recipientCount;
    $row['scheduled_at'] = to_iso($row['scheduled_at']);
    $row['sent_at'] = to_iso($row['sent_at'] ?? null);
    $row['created_at'] = to_iso($row['created_at'] ?? null);
    return $row;
}

function status_label(string $status): string
{
    return match ($status) {
        'pending' => 'Pending',
        'processing' => 'Processing',
        'sent' => 'Sent',
        'failed' => 'Failed',
        'partially_sent' => 'Partially Sent',
        default => ucfirst($status),
    };
}

function repeat_label(array $reminder): string
{
    if (empty($reminder['repeat_enabled'])) {
        return '';
    }
    $interval = (int) ($reminder['repeat_interval'] ?? 0);
    $unit = (string) ($reminder['repeat_unit'] ?? '');
    $short = match ($unit) {
        'minutes' => 'm',
        'hours' => 'h',
        'days' => 'd',
        default => $unit,
    };
    return "every {$interval}{$short}";
}

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
