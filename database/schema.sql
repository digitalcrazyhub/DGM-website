-- DGM Facility Services - MySQL schema snapshot
-- Source of truth: backend/database/migrations/001-014.
-- DDL only: no seed records, administrator accounts, credentials, or destructive statements.
-- Select the intended database before importing this file.

SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;
SET time_zone = '+00:00';

CREATE TABLE IF NOT EXISTS `schema_migrations` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `migration` VARCHAR(140) NOT NULL,
    `checksum` CHAR(64) NOT NULL,
    `applied_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_schema_migrations_migration` (`migration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `admin_users` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `full_name` VARCHAR(120) NOT NULL,
    `email` VARCHAR(190) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `role` ENUM('super_admin', 'manager', 'staff') NOT NULL DEFAULT 'staff',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `last_login_at` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_admin_users_email` (`email`),
    KEY `idx_admin_users_active_role` (`is_active`, `role`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
        ON UPDATE CASCADE,
    CONSTRAINT `fk_enquiries_assigned_admin`
        FOREIGN KEY (`assigned_admin_id`) REFERENCES `admin_users` (`id`)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
        ON UPDATE CASCADE,
    CONSTRAINT `fk_history_changed_by_admin`
        FOREIGN KEY (`changed_by_admin_id`) REFERENCES `admin_users` (`id`)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `notifications` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `admin_user_id` INT UNSIGNED NULL DEFAULT NULL,
    `type` VARCHAR(40) NOT NULL,
    `title` VARCHAR(140) NOT NULL,
    `message` VARCHAR(500) NOT NULL,
    `entity_type` VARCHAR(40) NULL DEFAULT NULL,
    `entity_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `is_read` TINYINT(1) NOT NULL DEFAULT 0,
    `read_at` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_notifications_unread` (`is_read`, `admin_user_id`, `created_at` DESC),
    KEY `idx_notifications_admin` (`admin_user_id`),
    CONSTRAINT `fk_notifications_admin_user`
        FOREIGN KEY (`admin_user_id`) REFERENCES `admin_users` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `activity_logs` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `admin_user_id` INT UNSIGNED NULL DEFAULT NULL,
    `action_type` VARCHAR(50) NOT NULL,
    `entity_type` VARCHAR(40) NULL DEFAULT NULL,
    `entity_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `details_json` JSON NULL DEFAULT NULL,
    `ip_address` VARCHAR(45) NULL DEFAULT NULL,
    `user_agent` VARCHAR(255) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_activity_created` (`created_at` DESC),
    KEY `idx_activity_admin` (`admin_user_id`, `created_at` DESC),
    KEY `idx_activity_entity` (`entity_type`, `entity_id`),
    CONSTRAINT `fk_activity_admin_user`
        FOREIGN KEY (`admin_user_id`) REFERENCES `admin_users` (`id`)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

CREATE TABLE IF NOT EXISTS `cms_settings` (
    `setting_key` VARCHAR(100) NOT NULL,
    `setting_value` TEXT NULL DEFAULT NULL,
    `category` VARCHAR(50) NOT NULL DEFAULT 'general',
    `updated_by` INT UNSIGNED NULL DEFAULT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`setting_key`),
    KEY `idx_settings_category` (`category`),
    CONSTRAINT `fk_settings_updated_by`
        FOREIGN KEY (`updated_by`) REFERENCES `admin_users` (`id`)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cms_design_tokens` (
    `token_key` VARCHAR(100) NOT NULL,
    `token_value` VARCHAR(255) NOT NULL,
    `category` VARCHAR(50) NOT NULL DEFAULT 'color',
    `updated_by` INT UNSIGNED NULL DEFAULT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`token_key`),
    KEY `idx_tokens_category` (`category`),
    CONSTRAINT `fk_tokens_updated_by`
        FOREIGN KEY (`updated_by`) REFERENCES `admin_users` (`id`)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cms_media` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `filename` VARCHAR(190) NOT NULL,
    `original_name` VARCHAR(255) NOT NULL,
    `mime_type` VARCHAR(100) NOT NULL,
    `file_size` INT UNSIGNED NOT NULL,
    `width` SMALLINT UNSIGNED NULL DEFAULT NULL,
    `height` SMALLINT UNSIGNED NULL DEFAULT NULL,
    `alt_text` VARCHAR(255) NULL DEFAULT NULL,
    `folder` VARCHAR(60) NOT NULL DEFAULT 'uploads',
    `uploaded_by` INT UNSIGNED NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_cms_media_filename` (`filename`),
    KEY `idx_media_folder` (`folder`),
    KEY `idx_media_created` (`created_at` DESC),
    CONSTRAINT `fk_media_uploaded_by`
        FOREIGN KEY (`uploaded_by`) REFERENCES `admin_users` (`id`)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cms_pages` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `title` VARCHAR(160) NOT NULL,
    `slug` VARCHAR(160) NOT NULL,
    `template` VARCHAR(60) NOT NULL DEFAULT 'default',
    `nav_visible` TINYINT(1) NOT NULL DEFAULT 1,
    `nav_order` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `status` ENUM('draft', 'published', 'archived') NOT NULL DEFAULT 'published',
    `seo_title` VARCHAR(160) NULL DEFAULT NULL,
    `seo_description` VARCHAR(300) NULL DEFAULT NULL,
    `og_image_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `created_by` INT UNSIGNED NULL DEFAULT NULL,
    `updated_by` INT UNSIGNED NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_cms_pages_slug` (`slug`),
    KEY `idx_pages_status_nav` (`status`, `nav_visible`, `nav_order`),
    CONSTRAINT `fk_pages_og_image`
        FOREIGN KEY (`og_image_id`) REFERENCES `cms_media` (`id`)
        ON DELETE SET NULL
        ON UPDATE CASCADE,
    CONSTRAINT `fk_pages_created_by`
        FOREIGN KEY (`created_by`) REFERENCES `admin_users` (`id`)
        ON DELETE SET NULL
        ON UPDATE CASCADE,
    CONSTRAINT `fk_pages_updated_by`
        FOREIGN KEY (`updated_by`) REFERENCES `admin_users` (`id`)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cms_sections` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `page_id` INT UNSIGNED NOT NULL,
    `component_type` VARCHAR(60) NOT NULL,
    `display_order` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `background_style` VARCHAR(40) NOT NULL DEFAULT 'light',
    `content_json` JSON NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_sections_page_order` (`page_id`, `display_order`),
    CONSTRAINT `fk_sections_page`
        FOREIGN KEY (`page_id`) REFERENCES `cms_pages` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cms_navigation_menus` (
    `id` TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(60) NOT NULL,
    `slug` VARCHAR(60) NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_nav_menu_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cms_navigation_items` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `menu_id` TINYINT UNSIGNED NOT NULL,
    `parent_id` INT UNSIGNED NULL DEFAULT NULL,
    `label` VARCHAR(80) NOT NULL,
    `url` VARCHAR(255) NOT NULL,
    `page_id` INT UNSIGNED NULL DEFAULT NULL,
    `display_order` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `target_blank` TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `idx_nav_menu_order` (`menu_id`, `parent_id`, `display_order`),
    CONSTRAINT `fk_nav_menu`
        FOREIGN KEY (`menu_id`) REFERENCES `cms_navigation_menus` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT `fk_nav_parent`
        FOREIGN KEY (`parent_id`) REFERENCES `cms_navigation_items` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT `fk_nav_page`
        FOREIGN KEY (`page_id`) REFERENCES `cms_pages` (`id`)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cms_footer_columns` (
    `id` TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `title` VARCHAR(80) NOT NULL,
    `display_order` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `idx_footer_col_order` (`display_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cms_footer_links` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `column_id` TINYINT UNSIGNED NOT NULL,
    `label` VARCHAR(80) NOT NULL,
    `url` VARCHAR(255) NOT NULL,
    `display_order` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `idx_footer_link_order` (`column_id`, `display_order`),
    CONSTRAINT `fk_footer_column`
        FOREIGN KEY (`column_id`) REFERENCES `cms_footer_columns` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cms_page_revisions` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `page_id` INT UNSIGNED NOT NULL,
    `snapshot_json` JSON NOT NULL,
    `published_by` INT UNSIGNED NULL DEFAULT NULL,
    `published_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_revisions_page` (`page_id`, `published_at` DESC),
    CONSTRAINT `fk_revisions_page`
        FOREIGN KEY (`page_id`) REFERENCES `cms_pages` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT `fk_revisions_publisher`
        FOREIGN KEY (`published_by`) REFERENCES `admin_users` (`id`)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
