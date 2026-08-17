# TeleOps — Telegram Reminder Management (PHP / MySQL / HTML / JS / CSS)

Admin dashboard for scheduling and sending Telegram reminder sequences.

## Screenshots

### Login

![Login](docs/screenshots/01-login.png)

### Dashboard

![Dashboard](docs/screenshots/02-dashboard.png)

### Recipients

![Recipients](docs/screenshots/03-recipients.png)

### Reminders

![Reminders](docs/screenshots/04-reminders.png)

### Create reminder

![Create reminder](docs/screenshots/05-reminder-create.png)

### Bot settings

![Settings](docs/screenshots/06-settings.png)

## Requirements

- XAMPP (Apache + MySQL + PHP 8.0+)
- PHP extensions: `pdo_mysql`, `curl`, `fileinfo`
- A Telegram bot token from [@BotFather](https://t.me/BotFather)

## Setup

1. Start **Apache** and **MySQL** in XAMPP.
2. Open [http://localhost/telegram/install.php](http://localhost/telegram/install.php)  
   This creates the `teleops` database, tables, uploads folder, and default admin.
3. Open **Bot Settings** in the sidebar after login and paste your Telegram bot token from [@BotFather](https://t.me/BotFather).
   (You can still set `telegram_bot_token` in `config/config.php` as a fallback.)
4. Adjust DB user/password in `config/config.php` if your MySQL is not the XAMPP default (`root` / empty).
5. Delete `install.php` after a successful install.
6. Sign in at [http://localhost/telegram/login.php](http://localhost/telegram/login.php)

**Default login:** `admin` / `admin123`

## Scheduler

Automatic sends need a once-per-minute trigger.

### Option A — Windows Task Scheduler

```
php C:\xampp\htdocs\telegram\cron\scheduler.php
```

Run every 1 minute.

### Option B — Browser / curl ping

```
http://localhost/telegram/cron/scheduler.php?key=teleops-cron
```

The app also runs a lightweight due-check on authenticated API requests (about once per minute), so short demos work even without Task Scheduler.

## Stack

| Layer | Tech |
|-------|------|
| Frontend | HTML, CSS, vanilla JS |
| Backend | PHP |
| Database | MySQL |
| Messaging | Telegram Bot API |

## App pages

- `login.php` — admin login
- `dashboard.php` — stats + upcoming reminders
- `recipients.php` — manage Telegram recipients
- `reminders.php` — list / search / send / delete
- `reminder-create.php` — compose reminder sequences
- `reminder-view.php` — messages, recipients, delivery logs

## API

All routes are under `/telegram/api/...` (see `api/index.php`).

## Notes

- Uploaded media is stored in `uploads/` (50 MB limit).
- Scheduler precision is about 60 seconds.
- Change the default password before any public use.
- This project uses **only** HTML, CSS, JavaScript, PHP, and MySQL — no Node.js, React, or npm.
