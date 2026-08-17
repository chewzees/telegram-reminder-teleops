<?php
/**
 * TeleOps configuration
 * Update telegram_bot_token before sending messages.
 */
return [
    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'teleops',
        'user' => 'root',
        'pass' => '',
        'charset' => 'utf8mb4',
    ],
    'telegram_bot_token' => getenv('TELEGRAM_BOT_TOKEN') ?: '',
    'session_name' => 'teleops_session',
    'session_lifetime' => 60 * 60 * 24 * 7, // 7 days
    'upload_max_bytes' => 50 * 1024 * 1024, // 50 MB
    'upload_dir' => dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads',
    'timezone' => 'Asia/Manila',
];
