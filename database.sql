-- ============================================================
-- AI Assistant — Database Schema
-- Import this file into MySQL before running the application.
-- Example (CLI):  mysql -u root -p ai_assistant < database.sql
-- Example (phpMyAdmin): create a database named "ai_assistant",
--   then use Import and select this file.
-- ============================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE DATABASE IF NOT EXISTS `ai_assistant` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `ai_assistant`;

-- ------------------------------------------------------------
-- users
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(100) NOT NULL,
    `email` VARCHAR(190) NOT NULL,
    `password` VARCHAR(255) NULL COMMENT 'NULL for Google-only accounts',
    `google_id` VARCHAR(100) NULL,
    `avatar` VARCHAR(500) NULL,
    `is_admin` TINYINT(1) NOT NULL DEFAULT 0,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `theme_preference` ENUM('light','dark','system') NOT NULL DEFAULT 'dark',
    `last_login` DATETIME NULL,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_users_email` (`email`),
    UNIQUE KEY `uniq_users_google_id` (`google_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- conversations
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `conversations`;
CREATE TABLE `conversations` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(150) NOT NULL DEFAULT 'New conversation',
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_conversations_user` (`user_id`),
    KEY `idx_conversations_updated` (`updated_at`),
    CONSTRAINT `fk_conversations_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- messages
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `messages`;
CREATE TABLE `messages` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `conversation_id` INT UNSIGNED NOT NULL,
    `role` ENUM('user','assistant') NOT NULL,
    `content` MEDIUMTEXT NOT NULL,
    `message_type` ENUM('text','image','image_request','image_result','file') NOT NULL DEFAULT 'text',
    `image_url` VARCHAR(500) NULL,
    `file_name` VARCHAR(255) NULL,
    `feedback` ENUM('none','like','dislike') NOT NULL DEFAULT 'none',
    `created_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_messages_conversation` (`conversation_id`),
    KEY `idx_messages_content` (`conversation_id`, `created_at`),
    FULLTEXT KEY `ft_messages_content` (`content`),
    CONSTRAINT `fk_messages_conversation` FOREIGN KEY (`conversation_id`) REFERENCES `conversations` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- uploads (metadata for files/images attached to chats)
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `uploads`;
CREATE TABLE `uploads` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `original_name` VARCHAR(255) NOT NULL,
    `stored_name` VARCHAR(255) NOT NULL,
    `file_type` VARCHAR(20) NOT NULL,
    `mime_category` ENUM('image','document') NOT NULL,
    `created_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_uploads_user` (`user_id`),
    CONSTRAINT `fk_uploads_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- password_resets
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `password_resets`;
CREATE TABLE `password_resets` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `token` VARCHAR(64) NOT NULL COMMENT 'SHA-256 hash of the raw token sent by email',
    `expires_at` DATETIME NOT NULL,
    `used_at` DATETIME NULL,
    `created_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_password_resets_token` (`token`),
    KEY `idx_password_resets_user` (`user_id`),
    CONSTRAINT `fk_password_resets_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- rate_limits (sliding-window request counters)
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `rate_limits`;
CREATE TABLE `rate_limits` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `identifier` VARCHAR(100) NOT NULL COMMENT 'e.g. user:123 or ip:1.2.3.4',
    `action` VARCHAR(50) NOT NULL,
    `created_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_rate_limits_lookup` (`identifier`, `action`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- ------------------------------------------------------------
-- Default admin account
-- Email:    admin@example.com
-- Password: ChangeMe123!
-- IMPORTANT: log in and change this password immediately, or
-- delete this row and promote a real user via the admin panel.
-- Hash below is password_hash('ChangeMe123!', PASSWORD_DEFAULT)
-- ------------------------------------------------------------
INSERT INTO `users` (`name`, `email`, `password`, `is_admin`, `is_active`, `theme_preference`, `created_at`, `updated_at`)
VALUES (
    'Administrator',
    'admin@example.com',
    '$2b$10$0UOAyDj0l/z2L/dwYeLbF.5WydtmO4ofMSPZFp7Zx.m/ueIaHkrhq',
    1,
    1,
    'dark',
    NOW(),
    NOW()
);
