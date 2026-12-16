-- Migration 006: Create admin notifications table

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
