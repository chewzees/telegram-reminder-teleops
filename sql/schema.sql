CREATE DATABASE IF NOT EXISTS teleops CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE teleops;

CREATE TABLE IF NOT EXISTS admins (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(100) NOT NULL UNIQUE,
  email VARCHAR(255) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS recipients (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(255) NOT NULL,
  chat_id VARCHAR(100) NOT NULL,
  notes TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS reminders (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(255) NOT NULL,
  scheduled_at DATETIME NOT NULL,
  status ENUM('pending', 'processing', 'sent', 'failed', 'partially_sent') NOT NULL DEFAULT 'pending',
  sent_at DATETIME NULL,
  repeat_enabled TINYINT(1) NOT NULL DEFAULT 0,
  repeat_interval INT UNSIGNED NULL,
  repeat_unit ENUM('minutes', 'hours', 'days') NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_reminders_status_scheduled (status, scheduled_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS reminder_messages (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  reminder_id INT UNSIGNED NOT NULL,
  message_type ENUM('text', 'photo', 'video', 'document', 'voice', 'location') NOT NULL,
  content TEXT NULL,
  file_path VARCHAR(500) NULL,
  caption TEXT NULL,
  latitude DECIMAL(10, 7) NULL,
  longitude DECIMAL(10, 7) NULL,
  sequence_order INT NOT NULL DEFAULT 1,
  delay_seconds INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_messages_reminder
    FOREIGN KEY (reminder_id) REFERENCES reminders(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS reminder_recipients (
  reminder_id INT UNSIGNED NOT NULL,
  recipient_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (reminder_id, recipient_id),
  CONSTRAINT fk_rr_reminder
    FOREIGN KEY (reminder_id) REFERENCES reminders(id) ON DELETE CASCADE,
  CONSTRAINT fk_rr_recipient
    FOREIGN KEY (recipient_id) REFERENCES recipients(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS delivery_logs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  reminder_id INT UNSIGNED NOT NULL,
  recipient_id INT UNSIGNED NULL,
  message_id INT UNSIGNED NULL,
  status ENUM('sent', 'failed') NOT NULL,
  error_message TEXT NULL,
  sent_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_logs_reminder
    FOREIGN KEY (reminder_id) REFERENCES reminders(id) ON DELETE CASCADE,
  CONSTRAINT fk_logs_recipient
    FOREIGN KEY (recipient_id) REFERENCES recipients(id) ON DELETE SET NULL,
  CONSTRAINT fk_logs_message
    FOREIGN KEY (message_id) REFERENCES reminder_messages(id) ON DELETE SET NULL,
  INDEX idx_logs_reminder (reminder_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS settings (
  setting_key VARCHAR(100) NOT NULL PRIMARY KEY,
  setting_value TEXT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Default admin: username admin / password admin123
INSERT INTO admins (username, email, password_hash)
SELECT 'admin', 'admin@teleops.local', '$2y$10$KwACeK7ZtWHo0Zz1yneU3.fE9OVOe6lvBm8840gC1JBNJpiJZjDD2'
WHERE NOT EXISTS (SELECT 1 FROM admins WHERE username = 'admin');
