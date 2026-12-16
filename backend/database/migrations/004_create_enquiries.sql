-- Migration 004: Create enquiries table aligned with contact.html / contact.js
-- Note: service_id is nullable so 'general-enquiry' stores NULL cleanly without adding a fake service row.
-- Note: Maintenance Contracts is represented via enquiry_type = 'maintenance_contract'.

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
