CREATE DATABASE IF NOT EXISTS safecampus
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
USE safecampus;

CREATE TABLE IF NOT EXISTS reports (
  id CHAR(36) NOT NULL PRIMARY KEY,
  reference VARCHAR(36) NOT NULL UNIQUE,
  anonymous TINYINT(1) NOT NULL,
  contact_name VARCHAR(160) NOT NULL,
  contact_email VARCHAR(254) NOT NULL,
  incident_type VARCHAR(80) NOT NULL,
  incident_date DATE NOT NULL,
  location VARCHAR(300) NOT NULL,
  details TEXT NOT NULL,
  status VARCHAR(40) NOT NULL,
  created_at VARCHAR(32) NOT NULL,
  updated_at VARCHAR(32) NOT NULL,
  INDEX reports_created_at (created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS admin_users (
  id CHAR(36) NOT NULL PRIMARY KEY,
  username VARCHAR(40) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  created_at VARCHAR(32) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS report_status_history (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  report_id CHAR(36) NOT NULL,
  status VARCHAR(40) NOT NULL,
  changed_at VARCHAR(32) NOT NULL,
  INDEX report_history_order (report_id, id),
  CONSTRAINT report_history_report_fk
    FOREIGN KEY (report_id) REFERENCES reports (id)
    ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS app_locks (
  lock_id TINYINT UNSIGNED NOT NULL PRIMARY KEY
) ENGINE=InnoDB;

INSERT IGNORE INTO app_locks (lock_id) VALUES (1);

CREATE TABLE IF NOT EXISTS login_attempts (
  ip_hash CHAR(64) NOT NULL PRIMARY KEY,
  attempt_count TINYINT UNSIGNED NOT NULL,
  window_started_at DATETIME NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS students (
  matric_number VARCHAR(40) NOT NULL PRIMARY KEY,
  full_name VARCHAR(160) NOT NULL,
  department VARCHAR(160) NOT NULL,
  email VARCHAR(254) NOT NULL,
  phone VARCHAR(40) NOT NULL,
  updated_at VARCHAR(32) NOT NULL
) ENGINE=InnoDB;
