-- =============================================================================
-- DGM Facility Services — Public Website Database Schema (MySQL 8 / MariaDB)
-- =============================================================================
-- Standalone schema for the simplified public website + PHP backend.
-- Contains ONLY the 4 active tables required for:
--   1. services               (9 approved property maintenance services)
--   2. enquiries              (contact enquiries + email delivery tracking)
--   3. enquiry_status_history (submission audit timeline)
--   4. rate_limits            (sliding-window throttling)
--
-- How to import:
--   - Local XAMPP phpMyAdmin : Create/select database `dgm_facility_services`,
--                              then import this file.
--   - Hostinger phpMyAdmin   : Select your hosting database, then import this file.
--
-- Optional for local CLI import:
--   CREATE DATABASE IF NOT EXISTS `dgm_facility_services`
--     DEFAULT CHARACTER SET utf8mb4
--     COLLATE utf8mb4_unicode_ci;
--   USE `dgm_facility_services`;
-- =============================================================================

SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;
SET time_zone = '+00:00';

-- -----------------------------------------------------------------------------
-- 1. services (Exact 9 approved DGM services)
--    Note: Maintenance Contracts uses enquiries.enquiry_type = 'maintenance_contract'.
--    Note: AMC / General Enquiry uses enquiries.service_id = NULL.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `services` (
    `id` TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `slug` VARCHAR(60) NOT NULL,
    `name` VARCHAR(100) NOT NULL,
    `display_order` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_services_slug` (`slug`),
    KEY `idx_services_active_order` (`is_active`, `display_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `services` (`id`, `slug`, `name`, `display_order`, `is_active`)
VALUES
    (1, 'electrical-services', 'Electrical Services', 1, 1),
    (2, 'plumbing-services', 'Plumbing Services', 2, 1),
    (3, 'ac-services', 'AC Services', 3, 1),
    (4, 'deep-cleaning', 'Deep Cleaning', 4, 1),
    (5, 'pest-control-services', 'Pest Control Services', 5, 1),
    (6, 'painting-services', 'Painting Services', 6, 1),
    (7, 'carpentry-services', 'Carpentry Services', 7, 1),
    (8, 'structural-repairs', 'Structural Repairs', 8, 1),
    (9, 'waterproofing-services', 'Waterproofing Services', 9, 1)
ON DUPLICATE KEY UPDATE
    `name` = VALUES(`name`),
    `display_order` = VALUES(`display_order`),
    `is_active` = VALUES(`is_active`);

-- -----------------------------------------------------------------------------
-- 2. enquiries (Public contact enquiries + SMTP delivery tracking)
--    Email tracking columns:
--      - email_notified_at : UTC timestamp when SMTP notification succeeded
--      - last_mail_error   : Sanitized non-secret failure summary (if failed)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `enquiries` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `reference_code` VARCHAR(24) NOT NULL,
    `full_name` VARCHAR(120) NOT NULL,
    `email` VARCHAR(190) NOT NULL,
    `phone` VARCHAR(30) NOT NULL,
    `phone_digits` VARCHAR(20) NOT NULL,
    `property_type` ENUM(
        'independent_house',
        'apartment',
        'residential_association',
        'office',
        'commercial_building',
        'other'
    ) NOT NULL,
    `enquiry_type` ENUM(
        'residential_maintenance',
        'commercial_maintenance',
        'maintenance_contract',
        'individual_service',
        'general_enquiry'
    ) NOT NULL,
    `service_id` TINYINT UNSIGNED NULL DEFAULT NULL,
    `location` VARCHAR(120) NOT NULL,
    `message` TEXT NOT NULL,
    `enquiry_source` VARCHAR(60) NOT NULL DEFAULT 'contact',
    `consent_accepted` TINYINT(1) NOT NULL DEFAULT 1,
    `consent_accepted_at` DATETIME NOT NULL,
    `privacy_policy_version` VARCHAR(32) NOT NULL,
    `submission_fingerprint` CHAR(64) NOT NULL,
    `ip_address` VARCHAR(45) NULL DEFAULT NULL,
    `status` ENUM('new', 'contacted', 'follow_up', 'quoted', 'converted', 'closed') NOT NULL DEFAULT 'new',
    `assigned_admin_id` INT UNSIGNED NULL DEFAULT NULL,
    `email_notified_at` DATETIME NULL DEFAULT NULL,
    `last_mail_error` VARCHAR(500) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_enquiries_ref` (`reference_code`),
    KEY `idx_enquiries_status_created` (`status`, `created_at` DESC),
    KEY `idx_enquiries_service_created` (`service_id`, `created_at` DESC),
    KEY `idx_enquiries_type` (`enquiry_type`),
    KEY `idx_enquiries_property` (`property_type`),
    KEY `idx_enquiries_phone_digits` (`phone_digits`),
    KEY `idx_enquiries_email` (`email`),
    KEY `idx_enquiries_fingerprint_created` (`submission_fingerprint`, `created_at` DESC),
    KEY `idx_enquiries_assigned` (`assigned_admin_id`, `status`),
    CONSTRAINT `fk_enquiries_service`
        FOREIGN KEY (`service_id`) REFERENCES `services` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 3. enquiry_status_history (Initial submission & status timeline)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `enquiry_status_history` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `enquiry_id` BIGINT UNSIGNED NOT NULL,
    `entry_type` ENUM('status_change', 'note') NOT NULL DEFAULT 'status_change',
    `old_status` ENUM('new', 'contacted', 'follow_up', 'quoted', 'converted', 'closed') NULL DEFAULT NULL,
    `new_status` ENUM('new', 'contacted', 'follow_up', 'quoted', 'converted', 'closed') NOT NULL,
    `changed_by_admin_id` INT UNSIGNED NULL DEFAULT NULL,
    `remark` VARCHAR(1000) NULL DEFAULT NULL,
    `follow_up_at` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_history_enquiry_created` (`enquiry_id`, `created_at` DESC),
    KEY `idx_history_followup` (`follow_up_at`),
    KEY `idx_history_changed_by` (`changed_by_admin_id`),
    CONSTRAINT `fk_history_enquiry`
        FOREIGN KEY (`enquiry_id`) REFERENCES `enquiries` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 4. rate_limits (Sliding-window throttling for public endpoints)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `rate_limits` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `scope_key` CHAR(64) NOT NULL,
    `attempts` SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    `window_started_at` DATETIME NOT NULL,
    `blocked_until` DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_rate_limits_scope_key` (`scope_key`),
    KEY `idx_rate_window` (`window_started_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
