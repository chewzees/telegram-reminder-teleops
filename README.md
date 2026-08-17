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

## What you need

- XAMPP (Apache + MySQL + PHP 8.0+)
- PHP extensions: `pdo_mysql`, `curl`, `fileinfo`
- A Telegram bot token from [@BotFather](https://t.me/BotFather)

## Step-by-step setup

1. Install XAMPP and start **Apache** and **MySQL**.
2. Clone into `htdocs`:
   ```bash
   cd C:\xampp\htdocs
   git clone https://github.com/chewzees/telegram-reminder-teleops.git
   ```
3. If MySQL is not `root` with an empty password, edit `config/config.php`.
4. Open the installer:
   `http://localhost/telegram-reminder-teleops/install.php`  
   This creates the `teleops` database, tables, uploads folder, and default admin.
5. Delete `install.php` after it succeeds.
6. Open login:
   `http://localhost/telegram-reminder-teleops/login.php`
7. Sign in with **`admin` / `admin123`**.
8. Open **Bot Settings** (or `settings.php`) and paste your BotFather token. Save.

Original nested path: `http://localhost/everything%20that%20work/telegram/login.php`

## Step-by-step usage

1. Open **Dashboard** to see counts and upcoming reminders.
2. Open **Recipients** and add Telegram chat IDs / names.
3. Open **Create reminder**, write the message sequence, pick recipients and send time, then save.
4. Open **Reminders** to search, send now, or delete.
5. Open a reminder to view delivery logs.

## Scheduler (needed for automatic sends)

Run once per minute.

**Windows Task Scheduler**

```
php C:\xampp\htdocs\telegram-reminder-teleops\cron\scheduler.php
```

**Browser / curl**

```
http://localhost/telegram-reminder-teleops/cron/scheduler.php?key=teleops-cron
```

Short demos can still send from the dashboard without Task Scheduler.

## If something goes wrong

- **Installer error:** start MySQL and confirm `config/config.php` credentials.
- **Messages not sending:** bot token missing/invalid, or recipient chat ID is wrong. Message the bot first from Telegram.
- Change the default password before any public use.

## Stack

| Layer | Tech |
|-------|------|
| Frontend | HTML, CSS, vanilla JS |
| Backend | PHP |
| Database | MySQL |
| Messaging | Telegram Bot API |
