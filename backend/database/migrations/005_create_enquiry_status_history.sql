-- Migration 005: Create enquiry_status_history timeline table
-- Stores BOTH status transitions ('status_change') and internal follow-up notes ('note').
-- Consolidates notes here so no separate duplicate enquiry_notes table is created.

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
