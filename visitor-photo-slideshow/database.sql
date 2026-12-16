-- Visitor Photo Slideshow - database schema
-- phpMyAdmin: Import tab -> choose this file -> Go.
-- WARNING: re-importing drops the tables and deletes all data.

CREATE DATABASE IF NOT EXISTS photo_slideshow CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE photo_slideshow;

DROP TABLE IF EXISTS playback_queue;
DROP TABLE IF EXISTS photos;
DROP TABLE IF EXISTS visitor_tokens;
DROP TABLE IF EXISTS visitors;
DROP TABLE IF EXISTS login_attempts;

-- One row per person. The consent columns record WHAT they agreed to and WHEN.
CREATE TABLE visitors (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name            VARCHAR(40) NOT NULL,                 -- display name, not unique
  code            CHAR(6) NOT NULL UNIQUE,              -- visitor code for signing in on another device
  consent_version VARCHAR(10) NOT NULL,
  consent_at      DATETIME NOT NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_seen_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- One row per browser/device that is recognised as a visitor.
-- Only the SHA-256 hash of the cookie token is stored.
CREATE TABLE visitor_tokens (
  token_hash CHAR(64) PRIMARY KEY,
  visitor_id INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_token_visitor FOREIGN KEY (visitor_id) REFERENCES visitors(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE photos (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  visitor_id INT UNSIGNED NOT NULL,
  filename   CHAR(36) NOT NULL UNIQUE,                  -- random 32 hex + ".jpg"
  width      SMALLINT UNSIGNED NOT NULL,
  height     SMALLINT UNSIGNED NOT NULL,
  bytes      INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_photo_visitor FOREIGN KEY (visitor_id) REFERENCES visitors(id) ON DELETE CASCADE,
  INDEX idx_photo_visitor (visitor_id, created_at),
  INDEX idx_photo_created (created_at)
) ENGINE=InnoDB;

-- The slideshow works through this table. kind='new' = just uploaded, 'replay' = earlier photo.
CREATE TABLE playback_queue (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  photo_id    INT UNSIGNED NOT NULL,
  kind        ENUM('new','replay') NOT NULL,
  enqueued_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  claimed_at  DATETIME NULL,
  claim_token CHAR(16) NULL,
  CONSTRAINT fk_queue_photo FOREIGN KEY (photo_id) REFERENCES photos(id) ON DELETE CASCADE,
  INDEX idx_queue_pending (claimed_at, kind, id)
) ENGINE=InnoDB;

-- Failed sign-in attempts, used to slow down guessing of visitor codes / the admin password.
CREATE TABLE login_attempts (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kind         ENUM('recover','admin') NOT NULL,
  ip           VARCHAR(45) NOT NULL,
  attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_attempts (kind, ip, attempted_at)
) ENGINE=InnoDB;
