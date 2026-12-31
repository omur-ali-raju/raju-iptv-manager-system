-- Raju IPTV Manager - MySQL / MariaDB Database Schema
-- Charset: utf8mb4, Engine: InnoDB

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS `admins` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(100) NOT NULL,
    `email` VARCHAR(190) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `role` VARCHAR(32) NOT NULL DEFAULT 'admin',
    `last_login_at` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_admins_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `categories` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(100) NOT NULL,
    `slug` VARCHAR(120) NOT NULL,
    `icon_url` VARCHAR(500) NULL DEFAULT NULL,
    `sort_order` INT NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_categories_name` (`name`),
    UNIQUE KEY `uk_categories_slug` (`slug`),
    KEY `idx_categories_sort` (`sort_order`, `name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `channels` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `category_id` INT UNSIGNED NULL DEFAULT NULL,
    `name` VARCHAR(150) NOT NULL,
    `logo_url` VARCHAR(500) NULL DEFAULT NULL,
    `stream_url` VARCHAR(1000) NOT NULL,
    `language` VARCHAR(80) NOT NULL DEFAULT 'Bangla',
    `country` VARCHAR(80) NOT NULL DEFAULT 'Bangladesh',
    `epg_id` VARCHAR(150) NULL DEFAULT NULL,
    `description` TEXT NULL DEFAULT NULL,
    `sort_order` INT NOT NULL DEFAULT 0,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `stream_status` ENUM('online', 'offline', 'unknown') NOT NULL DEFAULT 'unknown',
    `url_reachable` TINYINT(1) NOT NULL DEFAULT 0,
    `manifest_accessible` TINYINT(1) NOT NULL DEFAULT 0,
    `playback_verified` TINYINT(1) NOT NULL DEFAULT 0,
    `last_http_status` INT NULL DEFAULT NULL,
    `last_response_ms` INT NULL DEFAULT NULL,
    `last_check_error` VARCHAR(500) NULL DEFAULT NULL,
    `last_checked_at` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_channels_category` (`category_id`),
    KEY `idx_channels_active` (`is_active`),
    KEY `idx_channels_status` (`stream_status`),
    KEY `idx_channels_sort` (`sort_order`, `name`),
    KEY `idx_channels_name` (`name`),
    CONSTRAINT `fk_channels_category`
        FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `settings` (
    `setting_key` VARCHAR(100) NOT NULL,
    `setting_value` TEXT NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `activity_logs` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `admin_id` INT UNSIGNED NULL DEFAULT NULL,
    `action` VARCHAR(100) NOT NULL,
    `entity_type` VARCHAR(50) NULL DEFAULT NULL,
    `entity_id` INT UNSIGNED NULL DEFAULT NULL,
    `details` TEXT NULL DEFAULT NULL,
    `ip_address` VARCHAR(45) NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_activity_created` (`created_at`),
    KEY `idx_activity_admin` (`admin_id`),
    CONSTRAINT `fk_activity_admin`
        FOREIGN KEY (`admin_id`) REFERENCES `admins` (`id`)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `stream_check_logs` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `channel_id` INT UNSIGNED NOT NULL,
    `status` ENUM('online', 'offline', 'unknown') NOT NULL DEFAULT 'unknown',
    `url_reachable` TINYINT(1) NOT NULL DEFAULT 0,
    `manifest_accessible` TINYINT(1) NOT NULL DEFAULT 0,
    `playback_verified` TINYINT(1) NOT NULL DEFAULT 0,
    `http_status` INT NULL DEFAULT NULL,
    `response_time_ms` INT NULL DEFAULT NULL,
    `content_type` VARCHAR(150) NULL DEFAULT NULL,
    `error_message` VARCHAR(500) NULL DEFAULT NULL,
    `checked_by` INT UNSIGNED NULL DEFAULT NULL,
    `checked_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_stream_logs_channel` (`channel_id`, `checked_at`),
    KEY `idx_stream_logs_checked_at` (`checked_at`),
    CONSTRAINT `fk_stream_logs_channel`
        FOREIGN KEY (`channel_id`) REFERENCES `channels` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_stream_logs_admin`
        FOREIGN KEY (`checked_by`) REFERENCES `admins` (`id`)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `login_attempts` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `ip_address` VARCHAR(45) NOT NULL,
    `email` VARCHAR(190) NOT NULL DEFAULT '',
    `attempted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_login_attempts_ip` (`ip_address`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Default application settings (safe non-secret defaults)
INSERT IGNORE INTO `settings` (`setting_key`, `setting_value`) VALUES
('app_name', 'Raju IPTV Manager'),
('default_playlist_format', 'm3u'),
('playlist_token_enabled', '0'),
('playlist_token', ''),
('default_language', 'Bangla'),
('default_country', 'Bangladesh'),
('stream_timeout', '8'),
('pagination_size', '20');

SET FOREIGN_KEY_CHECKS = 1;
