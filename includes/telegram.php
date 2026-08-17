<?php

require_once __DIR__ . '/helpers.php';

function telegram_token(): string
{
    ensure_settings_table();
    try {
        $stmt = db()->prepare('SELECT setting_value FROM settings WHERE setting_key = ?');
        $stmt->execute(['telegram_bot_token']);
        $row = $stmt->fetch();
        if ($row && trim((string) $row['setting_value']) !== '') {
            return trim((string) $row['setting_value']);
        }
    } catch (Throwable $e) {
        // Fall through to config file.
    }
    return trim((string) (app_config()['telegram_bot_token'] ?? ''));
}

function ensure_settings_table(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    db()->exec(
        'CREATE TABLE IF NOT EXISTS settings (
            setting_key VARCHAR(100) NOT NULL PRIMARY KEY,
            setting_value TEXT NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
         ) ENGINE=InnoDB'
    );
    $ready = true;
}

function get_setting(string $key, ?string $default = null): ?string
{
    ensure_settings_table();
    $stmt = db()->prepare('SELECT setting_value FROM settings WHERE setting_key = ?');
    $stmt->execute([$key]);
    $row = $stmt->fetch();
    if (!$row) {
        return $default;
    }
    $value = $row['setting_value'];
    return $value === null ? $default : (string) $value;
}

function set_setting(string $key, ?string $value): void
{
    ensure_settings_table();
    $stmt = db()->prepare(
        'INSERT INTO settings (setting_key, setting_value)
         VALUES (?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    );
    $stmt->execute([$key, $value]);
}

function mask_token(string $token): string
{
    $token = trim($token);
    if ($token === '') {
        return '';
    }
    if (strlen($token) <= 8) {
        return str_repeat('•', strlen($token));
    }
    return substr($token, 0, 4) . str_repeat('•', max(6, strlen($token) - 8)) . substr($token, -4);
}

function telegram_bot_info(): array
{
    $result = telegram_api('getMe');
    $bot = $result['result'] ?? [];
    return [
        'id' => $bot['id'] ?? null,
        'username' => $bot['username'] ?? null,
        'first_name' => $bot['first_name'] ?? null,
        'can_join_groups' => $bot['can_join_groups'] ?? null,
        'can_read_all_group_messages' => $bot['can_read_all_group_messages'] ?? null,
    ];
}

function telegram_api(string $method, array $params = [], ?string $fileField = null, ?string $filePath = null): array
{
    $token = telegram_token();
    if ($token === '') {
        throw new RuntimeException('Telegram bot token is not configured');
    }

    $url = 'https://api.telegram.org/bot' . $token . '/' . $method;
    $ch = curl_init($url);
    if ($ch === false) {
        throw new RuntimeException('Failed to initialize cURL');
    }

    if ($fileField && $filePath) {
        if (!is_file($filePath)) {
            throw new RuntimeException('Media file not found: ' . $filePath);
        }
        $params[$fileField] = new CURLFile($filePath);
    }

    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 120,
        CURLOPT_POSTFIELDS => $params,
    ]);

    $raw = curl_exec($ch);
    $errno = curl_errno($ch);
    $error = curl_error($ch);
    curl_close($ch);

    if ($errno) {
        throw new RuntimeException('Telegram network error: ' . $error);
    }

    $data = json_decode((string) $raw, true);
    if (!is_array($data)) {
        throw new RuntimeException('Invalid Telegram response');
    }
    if (empty($data['ok'])) {
        $desc = $data['description'] ?? 'Telegram API rejected the request';
        throw new RuntimeException($desc);
    }

    return $data;
}

function absolute_upload_path(?string $relative): ?string
{
    if ($relative === null || $relative === '') {
        return null;
    }
    if (str_starts_with($relative, '/') || preg_match('/^[A-Za-z]:\\\\/', $relative)) {
        return $relative;
    }
    $root = dirname(__DIR__);
    return $root . DIRECTORY_SEPARATOR . ltrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relative), DIRECTORY_SEPARATOR);
}

function send_telegram_message(array $message, string $chatId): void
{
    $type = $message['message_type'];
    $chatId = (string) $chatId;

    switch ($type) {
        case 'text':
            telegram_api('sendMessage', [
                'chat_id' => $chatId,
                'text' => (string) ($message['content'] ?? ''),
            ]);
            break;

        case 'photo':
            telegram_api('sendPhoto', array_filter([
                'chat_id' => $chatId,
                'caption' => $message['caption'] ?? null,
            ], fn($v) => $v !== null && $v !== ''), 'photo', absolute_upload_path($message['file_path']));
            break;

        case 'video':
            telegram_api('sendVideo', array_filter([
                'chat_id' => $chatId,
                'caption' => $message['caption'] ?? null,
            ], fn($v) => $v !== null && $v !== ''), 'video', absolute_upload_path($message['file_path']));
            break;

        case 'document':
            telegram_api('sendDocument', array_filter([
                'chat_id' => $chatId,
                'caption' => $message['caption'] ?? null,
            ], fn($v) => $v !== null && $v !== ''), 'document', absolute_upload_path($message['file_path']));
            break;

        case 'voice':
            telegram_api('sendVoice', [
                'chat_id' => $chatId,
            ], 'voice', absolute_upload_path($message['file_path']));
            break;

        case 'location':
            telegram_api('sendLocation', [
                'chat_id' => $chatId,
                'latitude' => (float) $message['latitude'],
                'longitude' => (float) $message['longitude'],
            ]);
            break;

        default:
            throw new RuntimeException('Unsupported message type: ' . $type);
    }
}
