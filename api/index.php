<?php

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/dispatcher.php';

start_app_session();
app_set_timezone();
maybe_run_scheduler();

header('Access-Control-Allow-Credentials: true');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    header('Access-Control-Allow-Methods: GET, POST, PATCH, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
    http_response_code(204);
    exit;
}

$uri = $_SERVER['REQUEST_URI'] ?? '/';
$path = parse_url($uri, PHP_URL_PATH) ?: '/';

// Normalize: /telegram/api/... or /api/...
if (preg_match('#/api(?:/index\.php)?(?:/(.*))?$#', $path, $m)) {
    $route = trim($m[1] ?? '', '/');
} else {
    $route = trim($path, '/');
}

$method = request_method();
$parts = $route === '' ? [] : explode('/', $route);

try {
    route_api($method, $parts);
} catch (Throwable $e) {
    json_error($e->getMessage(), 500);
}

function route_api(string $method, array $parts): void
{
    $a = $parts[0] ?? '';
    $b = $parts[1] ?? null;
    $c = $parts[2] ?? null;
    $d = $parts[3] ?? null;
    $e = $parts[4] ?? null;

    // Auth
    if ($a === 'auth' && $b === 'login' && $method === 'POST') {
        $body = read_json_body();
        $username = trim((string) ($body['username'] ?? ''));
        $password = (string) ($body['password'] ?? '');
        if ($username === '' || $password === '') {
            json_error('Username and password are required');
        }
        try {
            $admin = login_admin($username, $password);
            json_response(['admin' => $admin]);
        } catch (RuntimeException $ex) {
            json_error($ex->getMessage(), 401);
        }
    }

    if ($a === 'auth' && $b === 'logout' && $method === 'POST') {
        logout_admin();
        json_response(['ok' => true]);
    }

    if ($a === 'auth' && $b === 'me' && $method === 'GET') {
        $admin = current_admin();
        if (!$admin) {
            json_error('Unauthorized', 401);
        }
        json_response(['admin' => $admin]);
    }

    require_api_auth();

    // Dashboard
    if ($a === 'dashboard' && $b === 'stats' && $method === 'GET') {
        $pdo = db();
        $stats = [
            'total_reminders' => (int) $pdo->query('SELECT COUNT(*) FROM reminders')->fetchColumn(),
            'pending' => (int) $pdo->query("SELECT COUNT(*) FROM reminders WHERE status = 'pending'")->fetchColumn(),
            'sent' => (int) $pdo->query("SELECT COUNT(*) FROM reminders WHERE status = 'sent'")->fetchColumn(),
            'failed' => (int) $pdo->query("SELECT COUNT(*) FROM reminders WHERE status = 'failed'")->fetchColumn(),
            'partially_sent' => (int) $pdo->query("SELECT COUNT(*) FROM reminders WHERE status = 'partially_sent'")->fetchColumn(),
            'total_recipients' => (int) $pdo->query('SELECT COUNT(*) FROM recipients')->fetchColumn(),
            'total_messages' => (int) $pdo->query('SELECT COUNT(*) FROM reminder_messages')->fetchColumn(),
            'upcoming' => (int) $pdo->query("SELECT COUNT(*) FROM reminders WHERE status = 'pending'")->fetchColumn(),
        ];
        json_response($stats);
    }

    if ($a === 'dashboard' && $b === 'recent' && $method === 'GET') {
        $stmt = db()->query(
            "SELECT * FROM reminders
             WHERE status = 'pending'
             ORDER BY scheduled_at ASC
             LIMIT 5"
        );
        json_response(array_map('enrich_reminder', $stmt->fetchAll()));
    }

    // Settings / Telegram bot setup
    if ($a === 'settings' && $b === null) {
        if ($method === 'GET') {
            $token = telegram_token();
            json_response([
                'telegram_bot_token_set' => $token !== '',
                'telegram_bot_token_masked' => mask_token($token),
                'timezone' => app_config()['timezone'] ?? 'UTC',
            ]);
        }
        if ($method === 'PATCH' || $method === 'POST') {
            $body = read_json_body();
            if (!array_key_exists('telegram_bot_token', $body)) {
                json_error('telegram_bot_token is required');
            }
            $token = trim((string) $body['telegram_bot_token']);
            if ($token === '') {
                set_setting('telegram_bot_token', '');
                json_response([
                    'ok' => true,
                    'telegram_bot_token_set' => false,
                    'telegram_bot_token_masked' => '',
                    'message' => 'Bot token cleared',
                ]);
            }
            // Basic shape check: 123456:ABC...
            if (!preg_match('/^\d+:[A-Za-z0-9_-]+$/', $token)) {
                json_error('That does not look like a valid Telegram bot token');
            }
            set_setting('telegram_bot_token', $token);
            json_response([
                'ok' => true,
                'telegram_bot_token_set' => true,
                'telegram_bot_token_masked' => mask_token($token),
                'message' => 'Bot token saved',
            ]);
        }
    }

    if ($a === 'settings' && $b === 'telegram' && $c === 'test' && $method === 'POST') {
        $token = telegram_token();
        if ($token === '') {
            json_error('Save a Telegram bot token first');
        }
        try {
            $bot = telegram_bot_info();
            json_response([
                'ok' => true,
                'message' => 'Connected to Telegram',
                'bot' => $bot,
            ]);
        } catch (Throwable $ex) {
            json_error($ex->getMessage(), 400);
        }
    }

    // Recipients
    if ($a === 'recipients' && $b === null) {
        if ($method === 'GET') {
            $q = trim((string) ($_GET['q'] ?? ''));
            if ($q !== '') {
                $stmt = db()->prepare(
                    'SELECT * FROM recipients
                     WHERE name LIKE ? OR chat_id LIKE ?
                     ORDER BY name ASC'
                );
                $like = '%' . $q . '%';
                $stmt->execute([$like, $like]);
            } else {
                $stmt = db()->query('SELECT * FROM recipients ORDER BY name ASC');
            }
            $rows = $stmt->fetchAll();
            foreach ($rows as &$row) {
                $row['created_at'] = to_iso($row['created_at']);
            }
            json_response($rows);
        }

        if ($method === 'POST') {
            $body = read_json_body();
            $name = trim((string) ($body['name'] ?? ''));
            $chatId = trim((string) ($body['chat_id'] ?? ''));
            $notes = trim((string) ($body['notes'] ?? ''));
            if ($name === '' || $chatId === '') {
                json_error('Name and chat ID are required');
            }
            $stmt = db()->prepare('INSERT INTO recipients (name, chat_id, notes) VALUES (?, ?, ?)');
            $stmt->execute([$name, $chatId, $notes !== '' ? $notes : null]);
            $id = (int) db()->lastInsertId();
            $get = db()->prepare('SELECT * FROM recipients WHERE id = ?');
            $get->execute([$id]);
            $row = $get->fetch();
            $row['created_at'] = to_iso($row['created_at']);
            json_response($row, 201);
        }
    }

    if ($a === 'recipients' && $b !== null && ctype_digit($b) && $c === null) {
        $id = (int) $b;
        if ($method === 'GET') {
            $stmt = db()->prepare('SELECT * FROM recipients WHERE id = ?');
            $stmt->execute([$id]);
            $row = $stmt->fetch();
            if (!$row) {
                json_error('Recipient not found', 404);
            }
            $row['created_at'] = to_iso($row['created_at']);
            json_response($row);
        }

        if ($method === 'PATCH') {
            $stmt = db()->prepare('SELECT * FROM recipients WHERE id = ?');
            $stmt->execute([$id]);
            $existing = $stmt->fetch();
            if (!$existing) {
                json_error('Recipient not found', 404);
            }
            $body = read_json_body();
            $name = array_key_exists('name', $body) ? trim((string) $body['name']) : $existing['name'];
            $chatId = array_key_exists('chat_id', $body) ? trim((string) $body['chat_id']) : $existing['chat_id'];
            $notes = array_key_exists('notes', $body) ? trim((string) $body['notes']) : $existing['notes'];
            if ($name === '' || $chatId === '') {
                json_error('Name and chat ID are required');
            }
            $upd = db()->prepare('UPDATE recipients SET name = ?, chat_id = ?, notes = ? WHERE id = ?');
            $upd->execute([$name, $chatId, $notes !== '' ? $notes : null, $id]);
            $get = db()->prepare('SELECT * FROM recipients WHERE id = ?');
            $get->execute([$id]);
            $row = $get->fetch();
            $row['created_at'] = to_iso($row['created_at']);
            json_response($row);
        }

        if ($method === 'DELETE') {
            $del = db()->prepare('DELETE FROM recipients WHERE id = ?');
            $del->execute([$id]);
            if ($del->rowCount() === 0) {
                json_error('Recipient not found', 404);
            }
            json_response(['ok' => true]);
        }
    }

    // Upload
    if ($a === 'upload' && $method === 'POST') {
        handle_upload();
    }

    // Reminders collection
    if ($a === 'reminders' && $b === null) {
        if ($method === 'GET') {
            list_reminders();
        }
        if ($method === 'POST') {
            create_reminder();
        }
    }

    if ($a === 'reminders' && $b !== null && ctype_digit($b)) {
        $id = (int) $b;

        if ($c === null) {
            if ($method === 'GET') {
                $stmt = db()->prepare('SELECT * FROM reminders WHERE id = ?');
                $stmt->execute([$id]);
                $row = $stmt->fetch();
                if (!$row) {
                    json_error('Reminder not found', 404);
                }
                json_response(enrich_reminder($row));
            }
            if ($method === 'PATCH') {
                patch_reminder($id);
            }
            if ($method === 'DELETE') {
                $del = db()->prepare('DELETE FROM reminders WHERE id = ?');
                $del->execute([$id]);
                if ($del->rowCount() === 0) {
                    json_error('Reminder not found', 404);
                }
                json_response(['ok' => true]);
            }
        }

        if ($c === 'send' && $method === 'POST') {
            $stmt = db()->prepare('SELECT id FROM reminders WHERE id = ?');
            $stmt->execute([$id]);
            if (!$stmt->fetch()) {
                json_error('Reminder not found', 404);
            }

            // Respond immediately, then continue sending.
            ignore_user_abort(true);
            @set_time_limit(0);
            $payload = json_encode(['message' => 'Sending reminder...']);
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Length: ' . strlen($payload));
            echo $payload;
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            } else {
                if (ob_get_level()) {
                    @ob_end_flush();
                }
                @flush();
            }
            try {
                dispatch_reminder($id);
            } catch (Throwable $ex) {
                error_log('Send now failed: ' . $ex->getMessage());
            }
            exit;
        }

        if ($c === 'messages') {
            handle_reminder_messages($id, $d, $method);
        }

        if ($c === 'recipients') {
            handle_reminder_recipients($id, $d, $method);
        }

        if ($c === 'logs' && $method === 'GET') {
            $stmt = db()->prepare('SELECT id FROM reminders WHERE id = ?');
            $stmt->execute([$id]);
            if (!$stmt->fetch()) {
                json_error('Reminder not found', 404);
            }
            $logs = db()->prepare(
                'SELECT dl.*, r.name AS recipient_name, r.chat_id AS recipient_chat_id,
                        rm.sequence_order AS message_sequence, rm.message_type
                 FROM delivery_logs dl
                 LEFT JOIN recipients r ON r.id = dl.recipient_id
                 LEFT JOIN reminder_messages rm ON rm.id = dl.message_id
                 WHERE dl.reminder_id = ?
                 ORDER BY dl.created_at DESC, dl.id DESC'
            );
            $logs->execute([$id]);
            $rows = $logs->fetchAll();
            foreach ($rows as &$row) {
                $row['sent_at'] = to_iso($row['sent_at']);
                $row['created_at'] = to_iso($row['created_at']);
            }
            json_response($rows);
        }
    }

    json_error('Not found', 404);
}

function list_reminders(): void
{
    $q = trim((string) ($_GET['q'] ?? ''));
    $status = trim((string) ($_GET['status'] ?? ''));
    $clauses = [];
    $params = [];
    if ($q !== '') {
        $clauses[] = 'title LIKE ?';
        $params[] = '%' . $q . '%';
    }
    if ($status !== '' && $status !== 'all') {
        $clauses[] = 'status = ?';
        $params[] = $status;
    }
    $where = $clauses ? 'WHERE ' . implode(' AND ', $clauses) : '';
    $stmt = db()->prepare("SELECT * FROM reminders {$where} ORDER BY scheduled_at DESC, id DESC");
    $stmt->execute($params);
    json_response(array_map('enrich_reminder', $stmt->fetchAll()));
}

function create_reminder(): void
{
    $body = read_json_body();
    $title = trim((string) ($body['title'] ?? ''));
    $scheduledAt = format_datetime((string) ($body['scheduled_at'] ?? ''));
    $messages = $body['messages'] ?? null;
    $recipientIds = $body['recipient_ids'] ?? null;
    $repeatOn = bool_val($body['repeat_enabled'] ?? false);
    $repeatInterval = isset($body['repeat_interval']) ? (int) $body['repeat_interval'] : null;
    $repeatUnit = $body['repeat_unit'] ?? null;

    if ($title === '') {
        json_error('Title is required');
    }
    if (!$scheduledAt) {
        json_error('Scheduled time is required');
    }
    if (!is_array($messages) || count($messages) === 0) {
        json_error('At least one message is required');
    }
    if (!is_array($recipientIds) || count($recipientIds) === 0) {
        json_error('At least one recipient is required');
    }
    if ($repeatOn) {
        if (!$repeatInterval || $repeatInterval < 1) {
            json_error('Repeat interval must be at least 1');
        }
        if (!in_array($repeatUnit, ['minutes', 'hours', 'days'], true)) {
            json_error('Invalid repeat unit');
        }
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $ins = $pdo->prepare(
            'INSERT INTO reminders (title, scheduled_at, status, repeat_enabled, repeat_interval, repeat_unit)
             VALUES (?, ?, \'pending\', ?, ?, ?)'
        );
        $ins->execute([
            $title,
            $scheduledAt,
            $repeatOn ? 1 : 0,
            $repeatOn ? $repeatInterval : null,
            $repeatOn ? $repeatUnit : null,
        ]);
        $reminderId = (int) $pdo->lastInsertId();

        $msgIns = $pdo->prepare(
            'INSERT INTO reminder_messages
             (reminder_id, message_type, content, file_path, caption, latitude, longitude, sequence_order, delay_seconds)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($messages as $index => $msg) {
            $type = $msg['message_type'] ?? 'text';
            $allowed = ['text', 'photo', 'video', 'document', 'voice', 'location'];
            if (!in_array($type, $allowed, true)) {
                throw new RuntimeException('Invalid message type');
            }
            $msgIns->execute([
                $reminderId,
                $type,
                $msg['content'] ?? null,
                $msg['file_path'] ?? null,
                $msg['caption'] ?? null,
                $msg['latitude'] ?? null,
                $msg['longitude'] ?? null,
                $msg['sequence_order'] ?? ($index + 1),
                (int) ($msg['delay_seconds'] ?? 0),
            ]);
        }

        $recIns = $pdo->prepare(
            'INSERT INTO reminder_recipients (reminder_id, recipient_id) VALUES (?, ?)'
        );
        foreach ($recipientIds as $rid) {
            $recIns->execute([$reminderId, (int) $rid]);
        }

        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        json_error($ex->getMessage(), 400);
    }

    $get = $pdo->prepare('SELECT * FROM reminders WHERE id = ?');
    $get->execute([$reminderId]);
    json_response(enrich_reminder($get->fetch()), 201);
}

function patch_reminder(int $id): void
{
    $stmt = db()->prepare('SELECT * FROM reminders WHERE id = ?');
    $stmt->execute([$id]);
    $existing = $stmt->fetch();
    if (!$existing) {
        json_error('Reminder not found', 404);
    }
    $body = read_json_body();
    $title = array_key_exists('title', $body) ? trim((string) $body['title']) : $existing['title'];
    $scheduledAt = array_key_exists('scheduled_at', $body)
        ? format_datetime((string) $body['scheduled_at'])
        : $existing['scheduled_at'];
    $status = array_key_exists('status', $body) ? (string) $body['status'] : $existing['status'];
    if ($title === '') {
        json_error('Title is required');
    }
    if (!$scheduledAt) {
        json_error('Invalid scheduled time');
    }
    $upd = db()->prepare('UPDATE reminders SET title = ?, scheduled_at = ?, status = ? WHERE id = ?');
    $upd->execute([$title, $scheduledAt, $status, $id]);
    $get = db()->prepare('SELECT * FROM reminders WHERE id = ?');
    $get->execute([$id]);
    json_response(enrich_reminder($get->fetch()));
}

function handle_reminder_messages(int $reminderId, ?string $messageId, string $method): void
{
    $check = db()->prepare('SELECT id FROM reminders WHERE id = ?');
    $check->execute([$reminderId]);
    if (!$check->fetch()) {
        json_error('Reminder not found', 404);
    }

    if ($messageId === null) {
        if ($method === 'GET') {
            $stmt = db()->prepare(
                'SELECT * FROM reminder_messages WHERE reminder_id = ? ORDER BY sequence_order ASC, id ASC'
            );
            $stmt->execute([$reminderId]);
            $rows = $stmt->fetchAll();
            foreach ($rows as &$row) {
                $row['created_at'] = to_iso($row['created_at']);
            }
            json_response($rows);
        }
        if ($method === 'POST') {
            $body = read_json_body();
            $type = $body['message_type'] ?? '';
            $allowed = ['text', 'photo', 'video', 'document', 'voice', 'location'];
            if (!in_array($type, $allowed, true)) {
                json_error('Invalid message type');
            }
            $max = db()->prepare('SELECT COALESCE(MAX(sequence_order), 0) FROM reminder_messages WHERE reminder_id = ?');
            $max->execute([$reminderId]);
            $maxSeq = (int) $max->fetchColumn();
            $ins = db()->prepare(
                'INSERT INTO reminder_messages
                 (reminder_id, message_type, content, file_path, caption, latitude, longitude, sequence_order, delay_seconds)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $ins->execute([
                $reminderId,
                $type,
                $body['content'] ?? null,
                $body['file_path'] ?? null,
                $body['caption'] ?? null,
                $body['latitude'] ?? null,
                $body['longitude'] ?? null,
                $body['sequence_order'] ?? ($maxSeq + 1),
                (int) ($body['delay_seconds'] ?? 0),
            ]);
            $id = (int) db()->lastInsertId();
            $get = db()->prepare('SELECT * FROM reminder_messages WHERE id = ?');
            $get->execute([$id]);
            $row = $get->fetch();
            $row['created_at'] = to_iso($row['created_at']);
            json_response($row, 201);
        }
    }

    if ($messageId !== null && ctype_digit($messageId)) {
        $mid = (int) $messageId;
        if ($method === 'PATCH') {
            $stmt = db()->prepare('SELECT * FROM reminder_messages WHERE id = ? AND reminder_id = ?');
            $stmt->execute([$mid, $reminderId]);
            $existing = $stmt->fetch();
            if (!$existing) {
                json_error('Message not found', 404);
            }
            $body = read_json_body();
            $fields = [
                'message_type' => $body['message_type'] ?? $existing['message_type'],
                'content' => array_key_exists('content', $body) ? $body['content'] : $existing['content'],
                'file_path' => array_key_exists('file_path', $body) ? $body['file_path'] : $existing['file_path'],
                'caption' => array_key_exists('caption', $body) ? $body['caption'] : $existing['caption'],
                'latitude' => array_key_exists('latitude', $body) ? $body['latitude'] : $existing['latitude'],
                'longitude' => array_key_exists('longitude', $body) ? $body['longitude'] : $existing['longitude'],
                'sequence_order' => array_key_exists('sequence_order', $body) ? $body['sequence_order'] : $existing['sequence_order'],
                'delay_seconds' => array_key_exists('delay_seconds', $body) ? (int) $body['delay_seconds'] : $existing['delay_seconds'],
            ];
            $upd = db()->prepare(
                'UPDATE reminder_messages SET
                   message_type = ?, content = ?, file_path = ?, caption = ?,
                   latitude = ?, longitude = ?, sequence_order = ?, delay_seconds = ?
                 WHERE id = ?'
            );
            $upd->execute([
                $fields['message_type'],
                $fields['content'],
                $fields['file_path'],
                $fields['caption'],
                $fields['latitude'],
                $fields['longitude'],
                $fields['sequence_order'],
                $fields['delay_seconds'],
                $mid,
            ]);
            $get = db()->prepare('SELECT * FROM reminder_messages WHERE id = ?');
            $get->execute([$mid]);
            $row = $get->fetch();
            $row['created_at'] = to_iso($row['created_at']);
            json_response($row);
        }
        if ($method === 'DELETE') {
            $del = db()->prepare('DELETE FROM reminder_messages WHERE id = ? AND reminder_id = ?');
            $del->execute([$mid, $reminderId]);
            if ($del->rowCount() === 0) {
                json_error('Message not found', 404);
            }
            json_response(['ok' => true]);
        }
    }

    json_error('Not found', 404);
}

function handle_reminder_recipients(int $reminderId, ?string $recipientId, string $method): void
{
    $check = db()->prepare('SELECT id FROM reminders WHERE id = ?');
    $check->execute([$reminderId]);
    if (!$check->fetch()) {
        json_error('Reminder not found', 404);
    }

    if ($recipientId === null) {
        if ($method === 'GET') {
            $stmt = db()->prepare(
                'SELECT r.* FROM recipients r
                 INNER JOIN reminder_recipients rr ON rr.recipient_id = r.id
                 WHERE rr.reminder_id = ?
                 ORDER BY r.name ASC'
            );
            $stmt->execute([$reminderId]);
            $rows = $stmt->fetchAll();
            foreach ($rows as &$row) {
                $row['created_at'] = to_iso($row['created_at']);
            }
            json_response($rows);
        }
        if ($method === 'POST') {
            $body = read_json_body();
            $ids = $body['recipient_ids'] ?? null;
            if (!$ids && isset($body['recipient_id'])) {
                $ids = [$body['recipient_id']];
            }
            if (!is_array($ids) || !$ids) {
                json_error('recipient_id is required');
            }
            $ins = db()->prepare(
                'INSERT IGNORE INTO reminder_recipients (reminder_id, recipient_id) VALUES (?, ?)'
            );
            foreach ($ids as $rid) {
                $ins->execute([$reminderId, (int) $rid]);
            }
            $stmt = db()->prepare(
                'SELECT r.* FROM recipients r
                 INNER JOIN reminder_recipients rr ON rr.recipient_id = r.id
                 WHERE rr.reminder_id = ?'
            );
            $stmt->execute([$reminderId]);
            $rows = $stmt->fetchAll();
            foreach ($rows as &$row) {
                $row['created_at'] = to_iso($row['created_at']);
            }
            json_response($rows, 201);
        }
    }

    if ($recipientId !== null && ctype_digit($recipientId) && $method === 'DELETE') {
        $del = db()->prepare(
            'DELETE FROM reminder_recipients WHERE reminder_id = ? AND recipient_id = ?'
        );
        $del->execute([$reminderId, (int) $recipientId]);
        if ($del->rowCount() === 0) {
            json_error('Assignment not found', 404);
        }
        json_response(['ok' => true]);
    }

    json_error('Not found', 404);
}

function handle_upload(): void
{
    if (empty($_FILES['file'])) {
        json_error('No file uploaded');
    }
    $file = $_FILES['file'];
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        json_error('Upload failed');
    }

    $cfg = app_config();
    if (($file['size'] ?? 0) > $cfg['upload_max_bytes']) {
        json_error('File exceeds 50 MB limit');
    }

    $allowed = [
        'image/jpeg', 'image/png', 'image/gif', 'image/webp',
        'video/mp4', 'video/mpeg', 'video/quicktime', 'video/webm',
        'audio/ogg', 'audio/mpeg', 'audio/mp4', 'audio/webm', 'audio/wav', 'audio/x-wav',
        'application/pdf', 'application/zip', 'application/x-zip-compressed',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'text/plain', 'text/csv', 'application/csv',
    ];

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']) ?: ($file['type'] ?? '');
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $extAllowed = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'mp4', 'mpeg', 'mpg', 'mov', 'webm', 'ogg', 'mp3', 'wav', 'pdf', 'zip', 'doc', 'docx', 'xls', 'xlsx', 'txt', 'csv'];

    if (!in_array($mime, $allowed, true) && !in_array($ext, $extAllowed, true)) {
        json_error('Unsupported file type');
    }

    $dir = $cfg['upload_dir'];
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }

    $safeExt = preg_replace('/[^a-z0-9]/i', '', $ext) ?: 'bin';
    $filename = date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $safeExt;
    $dest = $dir . DIRECTORY_SEPARATOR . $filename;
    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        json_error('Could not save uploaded file', 500);
    }

    json_response([
        'file_path' => 'uploads/' . $filename,
        'original_name' => $file['name'],
        'mime' => $mime,
        'size' => (int) $file['size'],
    ], 201);
}
