<?php

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/telegram.php';

function next_scheduled_at(string $from, int $interval, string $unit): string
{
    $dt = new DateTimeImmutable($from);
    $modifier = match ($unit) {
        'minutes' => "+{$interval} minutes",
        'hours' => "+{$interval} hours",
        'days' => "+{$interval} days",
        default => throw new InvalidArgumentException('Invalid repeat unit'),
    };
    return $dt->modify($modifier)->format('Y-m-d H:i:s');
}

function log_delivery(int $reminderId, ?int $recipientId, ?int $messageId, string $status, ?string $error = null): void
{
    $stmt = db()->prepare(
        'INSERT INTO delivery_logs (reminder_id, recipient_id, message_id, status, error_message, sent_at)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $reminderId,
        $recipientId,
        $messageId,
        $status,
        $error,
        $status === 'sent' ? date('Y-m-d H:i:s') : null,
    ]);
}

function finalize_reminder(array $reminder, int $successCount, int $failCount): void
{
    $pdo = db();
    $id = (int) $reminder['id'];

    if ($successCount === 0 && $failCount === 0) {
        $status = 'failed';
    } elseif ($failCount === 0) {
        $status = 'sent';
    } elseif ($successCount === 0) {
        $status = 'failed';
    } else {
        $status = 'partially_sent';
    }

    $repeatEnabled = (int) $reminder['repeat_enabled'] === 1;
    $now = date('Y-m-d H:i:s');

    if ($repeatEnabled && (int) ($reminder['repeat_interval'] ?? 0) >= 1 && in_array($reminder['repeat_unit'], ['minutes', 'hours', 'days'], true)) {
        $next = next_scheduled_at(
            $reminder['scheduled_at'],
            (int) $reminder['repeat_interval'],
            (string) $reminder['repeat_unit']
        );
        // If next is still in the past (long sequence), keep advancing.
        while (strtotime($next) <= time()) {
            $next = next_scheduled_at($next, (int) $reminder['repeat_interval'], (string) $reminder['repeat_unit']);
        }

        $stmt = $pdo->prepare(
            'UPDATE reminders
             SET status = ?, sent_at = NULL, scheduled_at = ?
             WHERE id = ?'
        );
        $stmt->execute(['pending', $next, $id]);
        return;
    }

    $stmt = $pdo->prepare(
        'UPDATE reminders SET status = ?, sent_at = ? WHERE id = ?'
    );
    $stmt->execute([$status, $now, $id]);
}

function dispatch_reminder(int $reminderId): array
{
    $pdo = db();
    $stmt = $pdo->prepare('SELECT * FROM reminders WHERE id = ?');
    $stmt->execute([$reminderId]);
    $reminder = $stmt->fetch();
    if (!$reminder) {
        throw new RuntimeException('Reminder not found');
    }

    $pdo->prepare("UPDATE reminders SET status = 'processing' WHERE id = ?")->execute([$reminderId]);

    $msgStmt = $pdo->prepare(
        'SELECT * FROM reminder_messages WHERE reminder_id = ? ORDER BY sequence_order ASC, id ASC'
    );
    $msgStmt->execute([$reminderId]);
    $messages = $msgStmt->fetchAll();

    $recStmt = $pdo->prepare(
        'SELECT r.* FROM recipients r
         INNER JOIN reminder_recipients rr ON rr.recipient_id = r.id
         WHERE rr.reminder_id = ?
         ORDER BY r.name ASC'
    );
    $recStmt->execute([$reminderId]);
    $recipients = $recStmt->fetchAll();

    $success = 0;
    $failed = 0;

    if (!$messages) {
        log_delivery($reminderId, null, null, 'failed', 'No messages');
        $failed++;
        finalize_reminder($reminder, $success, $failed);
        return ['success' => $success, 'failed' => $failed];
    }

    if (!$recipients) {
        log_delivery($reminderId, null, null, 'failed', 'No recipients');
        $failed++;
        finalize_reminder($reminder, $success, $failed);
        return ['success' => $success, 'failed' => $failed];
    }

    foreach ($recipients as $recipient) {
        foreach ($messages as $index => $message) {
            $delay = (int) ($message['delay_seconds'] ?? 0);
            if ($index > 0 && $delay > 0) {
                sleep(min($delay, 300));
            }

            try {
                send_telegram_message($message, (string) $recipient['chat_id']);
                log_delivery($reminderId, (int) $recipient['id'], (int) $message['id'], 'sent');
                $success++;
            } catch (Throwable $e) {
                log_delivery($reminderId, (int) $recipient['id'], (int) $message['id'], 'failed', $e->getMessage());
                $failed++;
            }
        }
    }

    // Reload reminder for latest scheduled_at baseline
    $stmt->execute([$reminderId]);
    $reminder = $stmt->fetch() ?: $reminder;
    finalize_reminder($reminder, $success, $failed);

    return ['success' => $success, 'failed' => $failed];
}

function process_due_reminders(int $limit = 20): int
{
    $pdo = db();
    $stmt = $pdo->prepare(
        "SELECT id FROM reminders
         WHERE status = 'pending' AND scheduled_at <= NOW()
         ORDER BY scheduled_at ASC
         LIMIT ?"
    );
    $stmt->bindValue(1, $limit, PDO::PARAM_INT);
    $stmt->execute();
    $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);

    $count = 0;
    foreach ($ids as $id) {
        try {
            dispatch_reminder((int) $id);
            $count++;
        } catch (Throwable $e) {
            error_log('TeleOps scheduler error for reminder ' . $id . ': ' . $e->getMessage());
            $pdo->prepare("UPDATE reminders SET status = 'failed' WHERE id = ?")->execute([(int) $id]);
        }
    }
    return $count;
}

/**
 * Lightweight opportunistic scheduler tick (max once per ~55s per process/session).
 */
function maybe_run_scheduler(): void
{
    $lockFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'teleops_scheduler.lock';
    $now = time();
    $last = is_file($lockFile) ? (int) @file_get_contents($lockFile) : 0;
    if ($now - $last < 55) {
        return;
    }
    @file_put_contents($lockFile, (string) $now);
    process_due_reminders();
}
